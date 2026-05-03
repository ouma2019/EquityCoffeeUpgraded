<?php
/**
 * /inc/_messaging.php — channel-agnostic messaging helper.
 *
 * Free-tier deployment (default): driver = 'log'. Outbound messages are stored
 * in ec_messaging_log; nothing is actually sent. Inbound webhook endpoints exist
 * but are inert until you switch to a real provider.
 *
 * Activating a real driver later is one constant change in your secrets file:
 *   define('EC_SMS_DRIVER', 'twilio');
 *   define('EC_SMS_TWILIO_SID', '...');
 *   define('EC_SMS_TWILIO_TOKEN', '...');
 *   define('EC_SMS_FROM', '+14155551212');
 *
 * Supported drivers (skeletons — extend as needed):
 *   'log' (default)        — record only
 *   'twilio'               — Twilio Programmable SMS / WhatsApp
 *   'vonage'               — Vonage SMS API
 *   'africastalking'       — Africa's Talking SMS
 *
 * WhatsApp click-to-chat (the FREE primary channel) does not need any of this —
 * see ec_whatsapp_link() below.
 */

declare(strict_types=1);
require_once __DIR__ . '/config.php';

function ec_msg_pdo(): PDO {
    static $p; if ($p) return $p;
    $p = new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4', DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    return $p;
}

/**
 * Build a wa.me click-to-chat URL with a pre-filled message.
 * Free, works on every device, no provider account needed.
 *
 *   $url = ec_whatsapp_link('+251911223344', "Hi, interested in lot ...", ['lot_id' => 42]);
 */
function ec_whatsapp_link(?string $e164, string $message, array $context = []): ?string {
    if (!$e164) return null;
    $digits = preg_replace('/\D+/', '', $e164);
    if (!$digits) return null;
    $msg = mb_substr(trim($message), 0, 1000);
    $url = 'https://wa.me/' . $digits . '?text=' . rawurlencode($msg);
    if (!empty($context)) {
        // record click separately via /api/whatsapp_click.php — keeps URL short here
    }
    return $url;
}

/**
 * Dispatch a message via the active driver.
 * For the default 'log' driver this is a no-op write to the audit table —
 * useful for QA and to keep your code path identical when you later flip the switch.
 */
function ec_send_message(string $channel, string $to, string $body, array $opts = []): array {
    $driver = $opts['driver']
        ?? (defined('EC_SMS_DRIVER') ? EC_SMS_DRIVER : 'log');

    $log = function (string $status, ?string $providerId = null, ?string $err = null) use ($channel, $to, $body, $driver, $opts): array {
        $stmt = ec_msg_pdo()->prepare("
            INSERT INTO ec_messaging_log
              (direction, channel, driver, to_party, from_party, user_id, company_id,
               context_kind, context_id, body, status, provider_id, error, created_at)
            VALUES ('outbound', :ch, :dr, :to, :from, :u, :c, :ck, :ci, :b, :s, :pid, :err, NOW())
        ");
        $stmt->execute([
            ':ch' => $channel, ':dr' => $driver,
            ':to' => $to, ':from' => $opts['from'] ?? null,
            ':u' => $opts['user_id'] ?? null,
            ':c' => $opts['company_id'] ?? null,
            ':ck' => $opts['context_kind'] ?? null,
            ':ci' => $opts['context_id'] ?? null,
            ':b' => $body,
            ':s' => $status,
            ':pid' => $providerId,
            ':err' => $err,
        ]);
        return ['ok' => $status !== 'failed', 'driver' => $driver, 'status' => $status, 'id' => (int)ec_msg_pdo()->lastInsertId()];
    };

    if ($driver === 'log') return $log('queued');

    if ($driver === 'twilio') {
        $sid   = defined('EC_SMS_TWILIO_SID') ? EC_SMS_TWILIO_SID : (getenv('EC_SMS_TWILIO_SID') ?: '');
        $token = defined('EC_SMS_TWILIO_TOKEN') ? EC_SMS_TWILIO_TOKEN : (getenv('EC_SMS_TWILIO_TOKEN') ?: '');
        $from  = $opts['from'] ?? (defined('EC_SMS_FROM') ? EC_SMS_FROM : (getenv('EC_SMS_FROM') ?: ''));
        if (!$sid || !$token || !$from) return $log('failed', null, 'twilio not configured');

        $endpoint = "https://api.twilio.com/2010-04-01/Accounts/$sid/Messages.json";
        $params = [
            'To'   => ($channel === 'whatsapp' ? 'whatsapp:' : '') . $to,
            'From' => ($channel === 'whatsapp' ? 'whatsapp:' : '') . $from,
            'Body' => $body,
        ];
        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
            CURLOPT_USERPWD => "$sid:$token",
            CURLOPT_POSTFIELDS => http_build_query($params),
            CURLOPT_TIMEOUT => 15,
        ]);
        $res = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code >= 200 && $code < 300) {
            $j = json_decode($res, true);
            return $log('sent', $j['sid'] ?? null);
        }
        return $log('failed', null, "twilio $code: " . substr((string)$res, 0, 500));
    }

    if ($driver === 'africastalking') {
        $user = defined('EC_AT_USER') ? EC_AT_USER : (getenv('EC_AT_USER') ?: '');
        $key  = defined('EC_AT_KEY')  ? EC_AT_KEY  : (getenv('EC_AT_KEY')  ?: '');
        $from = $opts['from'] ?? (defined('EC_SMS_FROM') ? EC_SMS_FROM : '');
        if (!$user || !$key) return $log('failed', null, 'africastalking not configured');
        $ch = curl_init('https://api.africastalking.com/version1/messaging');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['apiKey: '.$key, 'Accept: application/json', 'Content-Type: application/x-www-form-urlencoded'],
            CURLOPT_POSTFIELDS => http_build_query(['username' => $user, 'to' => $to, 'message' => $body, 'from' => $from]),
            CURLOPT_TIMEOUT => 15,
        ]);
        $res = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        return $code >= 200 && $code < 300 ? $log('sent') : $log('failed', null, "AT $code: " . substr((string)$res, 0, 500));
    }

    return $log('failed', null, "Unknown driver: $driver");
}

/**
 * Record an inbound message (used by the webhook endpoints).
 */
function ec_record_inbound(string $channel, string $driver, string $from, ?string $to, string $body, array $opts = []): int {
    $stmt = ec_msg_pdo()->prepare("
        INSERT INTO ec_messaging_log
          (direction, channel, driver, from_party, to_party, body, status, provider_id, created_at)
        VALUES ('inbound', :ch, :dr, :from, :to, :b, 'received', :pid, NOW())
    ");
    $stmt->execute([
        ':ch' => $channel, ':dr' => $driver,
        ':from' => $from, ':to' => $to,
        ':b' => $body,
        ':pid' => $opts['provider_id'] ?? null,
    ]);
    return (int)ec_msg_pdo()->lastInsertId();
}
