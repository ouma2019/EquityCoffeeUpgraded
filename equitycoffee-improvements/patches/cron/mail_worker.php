<?php
/**
 * /cron/mail_worker.php — sends pending emails from ec_mail_queue.
 * Tries Zoho SMTP first; on failure falls back to Resend HTTP API
 * (configure RESEND_API_KEY in your secrets file).
 *
 * Uses raw fsockopen SMTP — no PHPMailer dependency to avoid composer
 * on cPanel shared hosting. For TLS, use the Zoho TLS port and SSL stream.
 */
declare(strict_types=1);
require_once __DIR__ . '/../inc/config.php';

const ZOHO_HOST = 'smtp.zoho.com';
const ZOHO_PORT = 465;
const FROM_EMAIL = 'noreply@equitycoffee.coffee';
const FROM_NAME  = 'Equity Coffee';

$pdo = new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4', DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);

$rows = $pdo->query("
    SELECT * FROM ec_mail_queue
    WHERE status='pending' AND (next_try_at IS NULL OR next_try_at <= NOW())
    ORDER BY id ASC LIMIT 50
")->fetchAll();

foreach ($rows as $r) {
    $pdo->prepare("UPDATE ec_mail_queue SET status='sending' WHERE id=:id")->execute([':id' => $r['id']]);
    $sent = false; $err = null;

    // 1. Zoho SMTP
    try {
        $sent = send_via_zoho($r['to_email'], $r['subject'], $r['body_html'], $r['body_text']);
    } catch (Throwable $e) { $err = 'zoho: ' . $e->getMessage(); }

    // 2. Resend fallback
    if (!$sent) {
        try { $sent = send_via_resend($r['to_email'], $r['subject'], $r['body_html'], $r['body_text']); }
        catch (Throwable $e) { $err = ($err ? $err . ' | ' : '') . 'resend: ' . $e->getMessage(); }
    }

    if ($sent) {
        $pdo->prepare("UPDATE ec_mail_queue SET status='sent', sent_at=NOW() WHERE id=:id")->execute([':id' => $r['id']]);
    } else {
        $attempts = (int)$r['attempts'] + 1;
        $next = $attempts < 6 ? date('Y-m-d H:i:s', time() + (60 * pow(3, $attempts))) : null;
        $pdo->prepare("UPDATE ec_mail_queue
                       SET status=:st, attempts=:a, error=:e, next_try_at=:n
                       WHERE id=:id")
            ->execute([
                ':st' => $next ? 'pending' : 'failed',
                ':a' => $attempts, ':e' => $err, ':n' => $next, ':id' => $r['id'],
            ]);
    }
}
echo "processed " . count($rows) . "\n";

// ---------- transports ----------
function send_via_resend(string $to, string $subject, string $html, ?string $text): bool {
    $key = defined('RESEND_API_KEY') ? RESEND_API_KEY : (getenv('RESEND_API_KEY') ?: '');
    if (!$key) return false;
    $ch = curl_init('https://api.resend.com/emails');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $key, 'Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode([
            'from' => FROM_NAME . ' <' . FROM_EMAIL . '>',
            'to' => [$to], 'subject' => $subject,
            'html' => $html, 'text' => $text ?: strip_tags($html),
        ]),
        CURLOPT_TIMEOUT => 15,
    ]);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return $code >= 200 && $code < 300;
}

function send_via_zoho(string $to, string $subject, string $html, ?string $text): bool {
    $user = defined('ZOHO_SMTP_USER') ? ZOHO_SMTP_USER : (getenv('ZOHO_SMTP_USER') ?: FROM_EMAIL);
    $pass = defined('ZOHO_SMTP_PASS') ? ZOHO_SMTP_PASS : (getenv('ZOHO_SMTP_PASS') ?: '');
    if (!$pass) return false;

    $sock = @stream_socket_client('ssl://' . ZOHO_HOST . ':' . ZOHO_PORT, $errno, $errstr, 10);
    if (!$sock) throw new RuntimeException("smtp connect: $errstr");

    $expect = function (int ...$codes) use ($sock) {
        $line = '';
        while (($l = fgets($sock, 515)) !== false) {
            $line .= $l;
            if (preg_match('/^\d{3} /', $l)) break;
        }
        $code = (int)substr(trim($line), 0, 3);
        if (!in_array($code, $codes, true)) throw new RuntimeException("smtp got $code: $line");
        return $line;
    };
    $say = function (string $cmd) use ($sock) { fwrite($sock, $cmd . "\r\n"); };

    $expect(220);
    $say('EHLO equitycoffee.coffee'); $expect(250);
    $say('AUTH LOGIN'); $expect(334);
    $say(base64_encode($user)); $expect(334);
    $say(base64_encode($pass)); $expect(235);
    $say('MAIL FROM:<' . FROM_EMAIL . '>'); $expect(250);
    $say('RCPT TO:<' . $to . '>'); $expect(250, 251);
    $say('DATA'); $expect(354);

    $boundary = 'ec_' . bin2hex(random_bytes(8));
    $msg = '';
    $msg .= "From: " . FROM_NAME . " <" . FROM_EMAIL . ">\r\n";
    $msg .= "To: <$to>\r\n";
    $msg .= "Subject: " . mb_encode_mimeheader($subject) . "\r\n";
    $msg .= "MIME-Version: 1.0\r\n";
    $msg .= "Content-Type: multipart/alternative; boundary=\"$boundary\"\r\n\r\n";
    $msg .= "--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n";
    $msg .= ($text ?: strip_tags($html)) . "\r\n";
    $msg .= "--$boundary\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n";
    $msg .= $html . "\r\n";
    $msg .= "--$boundary--\r\n.\r\n";
    fwrite($sock, $msg);
    $expect(250);
    $say('QUIT');
    fclose($sock);
    return true;
}
