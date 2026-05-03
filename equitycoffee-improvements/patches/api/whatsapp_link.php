<?php
/**
 * /api/whatsapp_link.php — emits a wa.me click-to-chat URL with pre-filled
 * lot/offer/supplier context. Logs the click for analytics.
 *
 *   GET /api/whatsapp_link.php?kind=lot&id=42
 *   GET /api/whatsapp_link.php?kind=supplier&slug=bonita-coffee-co
 *
 * Response: { ok:true, url:'https://wa.me/...?text=...', recipient:{...} }
 */

declare(strict_types=1);
require_once __DIR__ . '/../inc/config.php';
require_once __DIR__ . '/../inc/_messaging.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('Access-Control-Allow-Origin: *');

$pdo = new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4', DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);

$kind = $_GET['kind'] ?? '';
$id   = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$slug = $_GET['slug'] ?? '';

$company = null; $context = []; $msg = '';

try {
    if ($kind === 'lot' && $id) {
        $row = $pdo->prepare("SELECT l.id, l.title, l.origin_country, l.cupping_score, l.process,
                                     c.id AS company_id, c.name AS company_name, c.whatsapp_e164, c.preferred_channel
                              FROM ec_lots l
                              LEFT JOIN ec_companies c ON c.id = l.supplier_id
                              WHERE l.id = :id LIMIT 1");
        $row->execute([':id' => $id]);
        $r = $row->fetch();
        if (!$r || empty($r['whatsapp_e164'])) throw new RuntimeException('No WhatsApp configured for this lot.');
        $company = ['id' => (int)$r['company_id'], 'name' => $r['company_name']];
        $context = ['kind' => 'lot', 'id' => $id];
        $msg = "Hi {$r['company_name']}, I saw your lot \"{$r['title']}\" "
             . "from {$r['origin_country']}"
             . ($r['cupping_score'] ? " (score {$r['cupping_score']})" : '')
             . " on Equity Coffee. Could you share availability and a sample? — sent via https://equitycoffee.coffee/lot/{$id}";
        $phone = $r['whatsapp_e164'];
    }
    elseif ($kind === 'supplier' && $slug) {
        $row = $pdo->prepare("SELECT id, name, country, whatsapp_e164 FROM ec_companies WHERE slug = :s LIMIT 1");
        $row->execute([':s' => $slug]);
        $r = $row->fetch();
        if (!$r || empty($r['whatsapp_e164'])) throw new RuntimeException('No WhatsApp configured for this supplier.');
        $company = ['id' => (int)$r['id'], 'name' => $r['name']];
        $context = ['kind' => 'supplier', 'id' => (int)$r['id']];
        $msg = "Hi {$r['name']}, I found your storefront on Equity Coffee. "
             . "Could you share what coffees you have available right now? — sent via https://equitycoffee.coffee/supplier/{$slug}";
        $phone = $r['whatsapp_e164'];
    }
    else {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'Provide kind=lot&id=… or kind=supplier&slug=…']); exit;
    }

    $url = ec_whatsapp_link($phone, $msg, $context);
    if (!$url) throw new RuntimeException('Could not build WhatsApp URL.');

    // Log click (best-effort)
    try {
        $ip   = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '';
        $salt = defined('EC_HASH_SALT') ? EC_HASH_SALT : 'ec-default-salt';
        $pdo->prepare("INSERT INTO ec_whatsapp_clicks
            (target_kind, target_id, company_id, referrer, user_agent, ip_hash, created_at)
            VALUES (:tk, :ti, :ci, :ref, :ua, :iph, NOW())")
            ->execute([
                ':tk' => $context['kind'], ':ti' => $context['id'],
                ':ci' => $company['id'] ?? null,
                ':ref' => substr($_SERVER['HTTP_REFERER'] ?? '', 0, 255) ?: null,
                ':ua'  => substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255) ?: null,
                ':iph' => $ip ? hash('sha256', $ip . '|' . $salt) : null,
            ]);
    } catch (Throwable $e) { /* table optional */ }

    echo json_encode([
        'ok' => true,
        'url' => $url,
        'recipient' => $company,
        'context' => $context,
    ]);
} catch (Throwable $e) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'message' => $e->getMessage()]);
}
