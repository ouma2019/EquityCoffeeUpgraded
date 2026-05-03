<?php
/**
 * /api/sitemap.php — Equity Coffee dynamic sitemap index + segment renderer.
 *
 * Routing (handled by /.htaccess):
 *   /sitemap.xml             → /api/sitemap.php          (index)
 * Or call directly:
 *   /api/sitemap.php          (index)
 *   /api/sitemap.php?seg=lots&page=1
 *   /api/sitemap.php?seg=offers&page=1
 *   /api/sitemap.php?seg=suppliers&page=1
 *   /api/sitemap.php?seg=resources
 *   /api/sitemap.php?seg=static
 *
 * Per-segment cap: 50,000 URLs per Google guidelines.
 *
 * NOTE: Adjust the SQL column names to match your actual schema if different.
 */

declare(strict_types=1);
require_once __DIR__ . '/../inc/config.php';

header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: public, max-age=3600');

const SITE = 'https://equitycoffee.coffee';
const PAGE_SIZE = 5000;

function pdo(): PDO {
    static $p;
    if ($p) return $p;
    $p = new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
    );
    return $p;
}

function xml_open(string $root): void {
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    echo '<' . $root . ' xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
}
function xml_close(string $root): void { echo '</' . $root . '>'; }
function url_xml(string $loc, ?string $lastmod = null, string $changefreq = 'weekly', string $priority = '0.6'): void {
    echo '  <url>';
    echo '<loc>' . htmlspecialchars($loc, ENT_XML1) . '</loc>';
    if ($lastmod) echo '<lastmod>' . htmlspecialchars($lastmod, ENT_XML1) . '</lastmod>';
    echo '<changefreq>' . $changefreq . '</changefreq>';
    echo '<priority>' . $priority . '</priority>';
    echo '</url>' . "\n";
}

$seg  = $_GET['seg']  ?? '';
$page = max(1, (int)($_GET['page'] ?? 1));

try {

    if ($seg === '') {
        // Sitemap index
        xml_open('sitemapindex');
        $segs = ['static', 'lots', 'offers', 'suppliers', 'resources'];
        foreach ($segs as $s) {
            // For lots/offers/suppliers we expose a single seg URL; bots will follow ?page=N
            echo '  <sitemap><loc>' . SITE . '/api/sitemap.php?seg=' . $s . '</loc><lastmod>' . date('c') . '</lastmod></sitemap>' . "\n";
        }
        xml_close('sitemapindex');
        exit;
    }

    if ($seg === 'static') {
        $pages = [
            ['/', 'daily', '1.0'],
            ['/marketplace.html', 'daily', '0.95'],
            ['/marketplace-lots.html', 'daily', '0.95'],
            ['/about.html', 'monthly', '0.5'],
            ['/contact.html', 'monthly', '0.5'],
            ['/partners.html', 'weekly', '0.7'],
            ['/infrastructure.html', 'monthly', '0.6'],
            ['/coffee-intelligence.html', 'weekly', '0.7'],
            ['/impact.html', 'monthly', '0.5'],
            ['/get-started.html', 'weekly', '0.7'],
            ['/login.html', 'yearly', '0.3'],
            ['/donate.html', 'monthly', '0.4'],
            ['/events.html', 'weekly', '0.6'],
            ['/education.html', 'monthly', '0.5'],
            ['/terms.html', 'yearly', '0.2'],
        ];
        xml_open('urlset');
        foreach ($pages as $p) url_xml(SITE . $p[0], date('c'), $p[1], $p[2]);
        xml_close('urlset');
        exit;
    }

    $offset = ($page - 1) * PAGE_SIZE;

    if ($seg === 'lots') {
        $stmt = pdo()->prepare("
            SELECT id, COALESCE(slug, '') AS slug, COALESCE(updated_at, created_at) AS lm
            FROM ec_lots
            WHERE COALESCE(status,'published') IN ('published','active','live')
            ORDER BY id
            LIMIT :lim OFFSET :off
        ");
        $stmt->bindValue(':lim', PAGE_SIZE, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();
        xml_open('urlset');
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $slug = $row['slug'] ?: 'lot';
            $loc  = SITE . '/lot/' . rawurlencode($slug) . '-' . (int)$row['id'];
            url_xml($loc, $row['lm'] ? date('c', strtotime($row['lm'])) : null, 'daily', '0.85');
        }
        xml_close('urlset');
        exit;
    }

    if ($seg === 'offers') {
        $stmt = pdo()->prepare("
            SELECT id, COALESCE(slug,'') AS slug, COALESCE(updated_at, created_at) AS lm
            FROM ec_offers
            WHERE COALESCE(status,'published') IN ('published','open','active','live')
            ORDER BY id
            LIMIT :lim OFFSET :off
        ");
        $stmt->bindValue(':lim', PAGE_SIZE, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();
        xml_open('urlset');
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $slug = $row['slug'] ?: 'offer';
            $loc  = SITE . '/offer/' . rawurlencode($slug) . '-' . (int)$row['id'];
            url_xml($loc, $row['lm'] ? date('c', strtotime($row['lm'])) : null, 'daily', '0.8');
        }
        xml_close('urlset');
        exit;
    }

    if ($seg === 'suppliers') {
        $stmt = pdo()->prepare("
            SELECT id, COALESCE(slug,'') AS slug, COALESCE(updated_at, created_at) AS lm
            FROM ec_companies
            WHERE COALESCE(public_profile, 1) = 1
              AND COALESCE(slug,'') <> ''
            ORDER BY id
            LIMIT :lim OFFSET :off
        ");
        $stmt->bindValue(':lim', PAGE_SIZE, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();
        xml_open('urlset');
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $loc  = SITE . '/supplier/' . rawurlencode($row['slug']);
            url_xml($loc, $row['lm'] ? date('c', strtotime($row['lm'])) : null, 'weekly', '0.7');
        }
        xml_close('urlset');
        exit;
    }

    if ($seg === 'resources') {
        $stmt = pdo()->query("
            SELECT slug, COALESCE(updated_at, published_at, created_at) AS lm
            FROM ec_blog_posts
            WHERE COALESCE(status,'published') = 'published'
              AND COALESCE(slug,'') <> ''
            ORDER BY id DESC
            LIMIT 5000
        ");
        xml_open('urlset');
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $loc  = SITE . '/resources/' . rawurlencode($row['slug']);
            url_xml($loc, $row['lm'] ? date('c', strtotime($row['lm'])) : null, 'monthly', '0.6');
        }
        xml_close('urlset');
        exit;
    }

    http_response_code(404);
    xml_open('urlset'); xml_close('urlset');

} catch (Throwable $e) {
    http_response_code(500);
    error_log('[sitemap] ' . $e->getMessage());
    xml_open('urlset'); xml_close('urlset');
}
