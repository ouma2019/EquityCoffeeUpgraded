<?php
/**
 * /inc/_mail_queue.php — enqueue helper for the transactional email queue.
 * The cron worker (cron/mail_worker.php) sends queued items via Zoho SMTP
 * with a Resend HTTP-API fallback if Zoho fails.
 */
declare(strict_types=1);

require_once __DIR__ . '/config.php';

function ec_mail_pdo(): PDO {
    static $p; if ($p) return $p;
    $p = new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4', DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]);
    return $p;
}

function ec_mail_enqueue(string $to, string $subject, string $html, ?string $template = null, ?string $text = null): int {
    $stmt = ec_mail_pdo()->prepare("
        INSERT INTO ec_mail_queue (to_email, subject, body_html, body_text, template, status, next_try_at, created_at)
        VALUES (:to, :s, :h, :t, :tpl, 'pending', NOW(), NOW())
    ");
    $stmt->execute([
        ':to' => $to, ':s' => $subject, ':h' => $html,
        ':t' => $text ?: strip_tags($html),
        ':tpl' => $template,
    ]);
    return (int)ec_mail_pdo()->lastInsertId();
}
