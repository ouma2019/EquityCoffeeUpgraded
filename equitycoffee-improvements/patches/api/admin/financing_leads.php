<?php
/**
 * /api/admin/financing_leads.php — list + update financing leads (admin only).
 *
 *  GET  ?status=new|reviewing|...  → list
 *  POST { lead_id, action: 'set_status'|'add_note'|'send_intro', value? } → update
 */
declare(strict_types=1);
require_once __DIR__ . '/../../inc/config.php';
require_once __DIR__ . '/../../inc/auth.php';
require_once __DIR__ . '/../_security.php';
require_once __DIR__ . '/../../inc/_mail_queue.php';

security_init();
csrf_require();

if (function_exists('requireRole')) requireRole('admin');
elseif (($_SESSION['role'] ?? '') !== 'admin') { http_response_code(403); exit; }

header('Content-Type: application/json; charset=utf-8');
$pdo = new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4', DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $status = $_GET['status'] ?? 'new';
    $stmt = $pdo->prepare("SELECT * FROM ec_financing_leads WHERE status = :s ORDER BY created_at DESC LIMIT 200");
    $stmt->execute([':s' => $status]);
    echo json_encode(['ok' => true, 'data' => $stmt->fetchAll()]);
    exit;
}

$body = json_decode(file_get_contents('php://input') ?: '{}', true);
$leadId = (int)($body['lead_id'] ?? 0);
$action = (string)($body['action'] ?? '');
if (!$leadId) { http_response_code(422); echo json_encode(['ok' => false, 'message' => 'lead_id required']); exit; }

$stmt = $pdo->prepare("SELECT * FROM ec_financing_leads WHERE id=:id");
$stmt->execute([':id' => $leadId]);
$lead = $stmt->fetch();
if (!$lead) { http_response_code(404); echo json_encode(['ok' => false]); exit; }

$actor = $_SESSION['user_id'] ?? null;

switch ($action) {
    case 'set_status':
        $val = $body['value'] ?? '';
        if (!in_array($val, ['new','reviewing','partner_intro','partner_engaged','funded','rejected','withdrawn'], true)) {
            http_response_code(422); echo json_encode(['ok' => false, 'message' => 'invalid status']); exit;
        }
        $pdo->prepare("UPDATE ec_financing_leads SET status=:s WHERE id=:id")->execute([':s' => $val, ':id' => $leadId]);
        $pdo->prepare("INSERT INTO ec_financing_events (lead_id, actor_id, kind, payload, created_at)
                       VALUES (:id, :a, 'status_change', :p, NOW())")
            ->execute([':id' => $leadId, ':a' => $actor, ':p' => json_encode(['from' => $lead['status'], 'to' => $val])]);
        break;

    case 'add_note':
        $note = trim((string)($body['value'] ?? ''));
        if (mb_strlen($note) < 1) { http_response_code(422); echo json_encode(['ok' => false]); exit; }
        $pdo->prepare("INSERT INTO ec_financing_events (lead_id, actor_id, kind, payload, created_at)
                       VALUES (:id, :a, 'note', :p, NOW())")
            ->execute([':id' => $leadId, ':a' => $actor, ':p' => json_encode(['note' => $note])]);
        break;

    case 'send_intro':
        $partnerCode = $body['value'] ?? $lead['referral_partner'];
        if (!$partnerCode) { http_response_code(422); echo json_encode(['ok' => false, 'message' => 'no partner']); exit; }
        $p = $pdo->prepare("SELECT * FROM ec_financing_partners WHERE code=:c");
        $p->execute([':c' => $partnerCode]);
        $partner = $p->fetch();
        if (!$partner) { http_response_code(404); echo json_encode(['ok' => false, 'message' => 'partner not found']); exit; }

        $tpl = $partner['intro_template'] ?: "Introducing {{lead_name}} ({{country}}) — {{type}} financing request for \${{amount}}.\n\n{{purpose}}\n\nApplicant contact: {{lead_email}}";
        $msg = strtr($tpl, [
            '{{lead_name}}' => $lead['contact_name'],
            '{{lead_email}}'=> $lead['contact_email'],
            '{{country}}'   => $lead['country'],
            '{{type}}'      => $lead['request_type'],
            '{{amount}}'    => number_format((float)$lead['amount_usd'], 0),
            '{{purpose}}'   => $lead['purpose'] ?? '',
        ]);

        ec_mail_enqueue($partner['contact_email'],
            "Equity Coffee intro · {$lead['contact_name']} · {$lead['country']} · \$" . number_format((float)$lead['amount_usd'], 0),
            nl2br(htmlspecialchars($msg)), 'financing_intro');

        ec_mail_enqueue($lead['contact_email'],
            "We've introduced you to {$partner['name']} (EC-FIN-{$leadId})",
            "<p>Hi " . htmlspecialchars($lead['contact_name']) . ",</p>"
          . "<p>We've shared your application with <b>" . htmlspecialchars($partner['name']) . "</b>. "
          . "They will reach out directly within 2 business days.</p>"
          . "<p>— Equity Coffee Producer Finance Team</p>",
            'financing_applicant');

        $pdo->prepare("UPDATE ec_financing_leads SET status='partner_intro', referral_partner=:c WHERE id=:id")
            ->execute([':c' => $partnerCode, ':id' => $leadId]);
        $pdo->prepare("INSERT INTO ec_financing_events (lead_id, actor_id, kind, payload, created_at)
                       VALUES (:id, :a, 'intro_sent', :p, NOW())")
            ->execute([':id' => $leadId, ':a' => $actor, ':p' => json_encode(['partner' => $partnerCode])]);
        break;

    default:
        http_response_code(400); echo json_encode(['ok' => false, 'message' => 'unknown action']); exit;
}

echo json_encode(['ok' => true]);
