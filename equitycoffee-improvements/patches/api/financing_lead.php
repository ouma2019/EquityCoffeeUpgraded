<?php
/**
 * /api/financing_lead.php — capture producer financing referral request.
 *
 * Public POST endpoint (CSRF + rate-limit + same-origin).
 * Persists to ec_financing_leads, fires webhook 'financing.lead.created',
 * and emails admin notification (queued — no external API needed).
 */

declare(strict_types=1);
require_once __DIR__ . '/../inc/config.php';
require_once __DIR__ . '/_security.php';
require_once __DIR__ . '/../inc/_mail_queue.php';

security_init();
require_same_origin();
csrf_require();
rate_limit('financing-lead', 5, 600);

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405); header('Content-Type: application/json');
    echo json_encode(['ok' => false, 'message' => 'POST only']); exit;
}

$body = json_decode(file_get_contents('php://input') ?: '{}', true) ?: $_POST;

$name    = trim((string)($body['contact_name'] ?? ''));
$email   = filter_var($body['contact_email'] ?? '', FILTER_VALIDATE_EMAIL);
$phone   = trim((string)($body['contact_phone'] ?? ''));
$country = strtoupper(trim((string)($body['country'] ?? '')));
$type    = (string)($body['request_type'] ?? '');
$amount  = (float)($body['amount_usd'] ?? 0);
$purpose = trim((string)($body['purpose'] ?? ''));
$consent = !empty($body['consent_share']);
$members = isset($body['members_count']) ? (int)$body['members_count'] : null;
$coop    = trim((string)($body['cooperative'] ?? ''));

$errs = [];
if (mb_strlen($name) < 2) $errs[] = 'contact_name required';
if (!$email)              $errs[] = 'valid contact_email required';
if (!preg_match('/^[A-Z]{2}$/', $country)) $errs[] = 'country must be ISO-2 (e.g. ET, KE, CO)';
if (!in_array($type, ['working_capital','pre_harvest','post_harvest','equipment','other'], true))
    $errs[] = 'request_type invalid';
if ($amount < 1000 || $amount > 5_000_000) $errs[] = 'amount_usd must be between 1,000 and 5,000,000';
if (!$consent) $errs[] = 'consent_share required (we share with vetted partners)';
if ($errs) {
    http_response_code(422); header('Content-Type: application/json');
    echo json_encode(['ok' => false, 'errors' => $errs]); exit;
}

$pdo = new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4', DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

$pdo->prepare("INSERT INTO ec_financing_leads
    (user_id, company_id, contact_name, contact_email, contact_phone,
     country, cooperative, members_count, request_type, amount_usd,
     purpose, consent_share, status, created_at)
    VALUES (:u, :c, :n, :e, :p, :co, :coop, :m, :rt, :a, :pp, 1, 'new', NOW())")
    ->execute([
        ':u' => $_SESSION['user_id'] ?? null,
        ':c' => $_SESSION['company_id'] ?? null,
        ':n' => $name, ':e' => $email, ':p' => $phone ?: null,
        ':co' => $country, ':coop' => $coop ?: null, ':m' => $members,
        ':rt' => $type, ':a' => $amount, ':pp' => $purpose ?: null,
    ]);
$leadId = (int)$pdo->lastInsertId();

$pdo->prepare("INSERT INTO ec_financing_events (lead_id, kind, payload, created_at)
               VALUES (:id, 'created', :p, NOW())")
    ->execute([':id' => $leadId, ':p' => json_encode(['amount' => $amount, 'country' => $country, 'type' => $type])]);

// Suggest a partner (greedy match; admin can override later)
$partner = null;
try {
    $stmt = $pdo->prepare("
        SELECT * FROM ec_financing_partners
        WHERE is_active = 1
          AND (countries IS NULL OR FIND_IN_SET(:c, REPLACE(countries,' ','')) > 0)
          AND (min_amount_usd IS NULL OR :a >= min_amount_usd)
          AND (max_amount_usd IS NULL OR :a <= max_amount_usd)
        ORDER BY referral_fee_pct DESC LIMIT 1");
    $stmt->execute([':c' => $country, ':a' => $amount]);
    $partner = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($partner) {
        $pdo->prepare("UPDATE ec_financing_leads SET referral_partner=:p WHERE id=:id")
            ->execute([':p' => $partner['code'], ':id' => $leadId]);
    }
} catch (Throwable $e) {}

// Fire webhook (free — uses ec_webhooks already in place)
try {
    require_once __DIR__ . '/_webhook_dispatch.php';
    ec_webhook_fire('financing.lead.created', [
        'lead_id' => $leadId, 'country' => $country, 'amount_usd' => $amount,
        'request_type' => $type, 'partner' => $partner['code'] ?? null,
    ]);
} catch (Throwable $e) {}

// Admin email (queue)
$adminTo = defined('FINANCING_ADMIN_EMAIL') ? FINANCING_ADMIN_EMAIL : 'finance@equitycoffee.coffee';
$adminHtml = "<h2>New financing lead #$leadId</h2>"
           . "<p><b>".htmlspecialchars($name)."</b> (".htmlspecialchars($email).") · ".htmlspecialchars($country)."</p>"
           . "<ul>"
           . "<li>Type: ".htmlspecialchars($type)."</li>"
           . "<li>Amount: \$" . number_format($amount, 2) . "</li>"
           . "<li>Cooperative: " . htmlspecialchars($coop ?: '—') . "</li>"
           . "<li>Members: " . ($members ?: '—') . "</li>"
           . "<li>Partner suggested: " . htmlspecialchars($partner['name'] ?? 'none') . "</li>"
           . "</ul>"
           . "<p><i>" . nl2br(htmlspecialchars($purpose)) . "</i></p>"
           . "<p>Manage: https://equitycoffee.coffee/admin/financing-leads.html#$leadId</p>";
try { ec_mail_enqueue($adminTo, "Financing lead #$leadId · $country · \$" . number_format($amount), $adminHtml, 'financing_admin'); } catch (Throwable $e) {}

// Confirmation email to applicant
$applicantHtml = "<p>Hi ".htmlspecialchars($name).",</p>"
               . "<p>Thanks for your producer-financing request through Equity Coffee. We've matched it with a "
               . "partner in our network and will be in touch within 2 business days.</p>"
               . "<p>Reference: <b>EC-FIN-$leadId</b></p>"
               . "<p>— Equity Coffee Producer Finance Team</p>";
try { ec_mail_enqueue($email, "Equity Coffee · financing request received (EC-FIN-$leadId)", $applicantHtml, 'financing_applicant'); } catch (Throwable $e) {}

header('Content-Type: application/json');
echo json_encode([
    'ok' => true,
    'lead_id' => $leadId,
    'reference' => "EC-FIN-$leadId",
    'partner' => $partner ? ['name' => $partner['name'], 'code' => $partner['code']] : null,
    'next_step' => 'Our team will email you within 2 business days. No funds move until you approve a partner introduction.',
]);
