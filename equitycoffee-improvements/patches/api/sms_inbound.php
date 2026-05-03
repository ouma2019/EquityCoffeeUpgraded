<?php
/**
 * /api/sms_inbound.php — generic inbound SMS / WhatsApp webhook handler.
 *
 * Default driver = 'log' (free): records inbound payloads but never sends a real reply.
 * If you later flip EC_SMS_DRIVER='twilio' (etc.), the same endpoint validates the
 * provider signature and threads the message into your in-platform inbox.
 *
 * Recognized commands (case-insensitive, English by default; extend in `commands`):
 *   HELP                 → return menu
 *   LOTS [origin]        → list 5 most recent lots (optionally filtered)
 *   PRICE                → today's average $/lb across origins
 *   STOP / UNSUBSCRIBE   → opt out (records)
 *
 * The flow is intentionally minimal — it gives producers a way to interact with
 * Equity Coffee from a feature phone the moment you flip on a real SMS driver.
 */

declare(strict_types=1);
require_once __DIR__ . '/../inc/config.php';
require_once __DIR__ . '/../inc/_messaging.php';

header('Content-Type: text/plain; charset=utf-8');

$driver = defined('EC_SMS_DRIVER') ? EC_SMS_DRIVER : 'log';

// --- 1. Provider-specific signature check (Twilio shown; others noop) ---
if ($driver === 'twilio') {
    $token = defined('EC_SMS_TWILIO_TOKEN') ? EC_SMS_TWILIO_TOKEN : (getenv('EC_SMS_TWILIO_TOKEN') ?: '');
    $sig   = $_SERVER['HTTP_X_TWILIO_SIGNATURE'] ?? '';
    if ($token && $sig) {
        $url = 'https://' . ($_SERVER['HTTP_HOST'] ?? '') . ($_SERVER['REQUEST_URI'] ?? '');
        $params = $_POST;
        ksort($params);
        $base = $url;
        foreach ($params as $k => $v) $base .= $k . $v;
        $expected = base64_encode(hash_hmac('sha1', $base, $token, true));
        if (!hash_equals($expected, $sig)) {
            http_response_code(403); echo "bad signature"; exit;
        }
    }
}

$from = $_POST['From'] ?? $_POST['from'] ?? null;
$to   = $_POST['To']   ?? $_POST['to']   ?? null;
$body = trim((string)($_POST['Body'] ?? $_POST['body'] ?? $_POST['text'] ?? ''));
$pid  = $_POST['MessageSid'] ?? $_POST['messageId'] ?? null;

if (!$from || !$body) { http_response_code(400); echo "missing"; exit; }

// Strip optional whatsapp: prefix
$from = preg_replace('/^whatsapp:/', '', $from);
$to   = $to ? preg_replace('/^whatsapp:/', '', $to) : null;

ec_record_inbound(strpos($_POST['From'] ?? '', 'whatsapp:') === 0 ? 'whatsapp' : 'sms',
                  $driver, $from, $to, $body, ['provider_id' => $pid]);

// --- 2. Command handling ---------------------------------------------------
$pdo = new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4', DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);

$reply = '';
$cmd = strtoupper(trim(preg_split('/\s+/', $body)[0]));
$args = trim(preg_replace('/^\S+\s*/', '', $body));

switch ($cmd) {
    case 'HELP':
    case 'MENU':
    case 'INFO':
        $reply = "Equity Coffee SMS\nCommands:\n"
               . "LOTS [origin]   – latest verified lots\n"
               . "PRICE           – today's average $/lb by origin\n"
               . "RFQ <text>      – submit a buyer request\n"
               . "PROFILE         – your supplier profile status\n"
               . "STOP            – opt out";
        break;

    case 'LOTS':
        $w = "status IN ('published','active','live')";
        $params = [];
        if ($args) { $w .= " AND origin_country LIKE :oc"; $params[':oc'] = $args . '%'; }
        $stmt = $pdo->prepare("SELECT id, title, origin_country, cupping_score, price_per_lb, currency
                               FROM ec_lots WHERE $w ORDER BY created_at DESC LIMIT 5");
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
        if (!$rows) { $reply = "No lots match. Try LOTS Ethiopia or HELP."; break; }
        $reply = "Latest lots:\n";
        foreach ($rows as $r) {
            $reply .= "#{$r['id']} {$r['origin_country']}"
                   .  ($r['cupping_score'] ? " {$r['cupping_score']}" : '')
                   .  ($r['price_per_lb'] ? " {$r['currency']} ".number_format((float)$r['price_per_lb'],2)."/lb" : '')
                   .  "\n  ".mb_strimwidth((string)$r['title'], 0, 90, '…')."\n";
        }
        $reply .= "View: equitycoffee.coffee/lot/<id>";
        break;

    case 'PRICE':
        $rows = $pdo->query("SELECT origin_country AS o, ROUND(AVG(price_per_lb),2) AS p
                             FROM ec_lots
                             WHERE status IN ('published','active','live') AND price_per_lb IS NOT NULL
                               AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                             GROUP BY origin_country ORDER BY p DESC LIMIT 8")->fetchAll();
        if (!$rows) { $reply = "No price data yet."; break; }
        $reply = "30-day avg \$/lb:\n";
        foreach ($rows as $r) $reply .= " {$r['o']}: \${$r['p']}\n";
        $reply .= "Source: equitycoffee.coffee/coffee-pulse";
        break;

    case 'RFQ':
        if (mb_strlen($args) < 8) { $reply = "Send: RFQ <what you want>"; break; }
        $pdo->prepare("INSERT INTO ec_marketplace_leads (title, description, status, source, created_at)
                       VALUES (:t, :d, 'open', 'sms', NOW())")
            ->execute([':t' => mb_strimwidth($args, 0, 80), ':d' => $args]);
        $reply = "RFQ received. Suppliers will be notified. Track at equitycoffee.coffee/rfqs/" . $pdo->lastInsertId();
        break;

    case 'PROFILE':
        $stmt = $pdo->prepare("SELECT id, name, slug, COALESCE(verification_status,'none') v
                               FROM ec_companies WHERE whatsapp_e164=:p OR phone=:p LIMIT 1");
        $stmt->execute([':p' => $from]);
        $c = $stmt->fetch();
        $reply = $c
            ? "{$c['name']} (verified: {$c['v']})\nequitycoffee.coffee/supplier/{$c['slug']}"
            : "No profile linked to this number. Sign up: equitycoffee.coffee/get-started";
        break;

    case 'STOP':
    case 'UNSUBSCRIBE':
    case 'OPTOUT':
        try {
            $pdo->exec("CREATE TABLE IF NOT EXISTS ec_messaging_optout (
                phone VARCHAR(20) PRIMARY KEY, opted_out_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB");
            $pdo->prepare("REPLACE INTO ec_messaging_optout (phone) VALUES (:p)")->execute([':p' => $from]);
        } catch (Throwable $e) {}
        $reply = "You're opted out. Reply START to opt back in.";
        break;

    default:
        $reply = "Unknown command. Reply HELP for menu.";
}

// --- 3. Response (provider-specific) -------------------------------------
if ($driver === 'twilio') {
    header('Content-Type: text/xml; charset=utf-8');
    echo '<?xml version="1.0" encoding="UTF-8"?>' .
         '<Response><Message>' . htmlspecialchars($reply, ENT_XML1) . '</Message></Response>';
} else {
    // log driver — record what we WOULD have replied
    ec_send_message(strpos($_POST['From'] ?? '', 'whatsapp:') === 0 ? 'whatsapp' : 'sms', $from, $reply, [
        'driver' => 'log', 'context_kind' => 'sms_inbound_reply',
    ]);
    echo "ok";
}
