<?php
/**
 * /partials/seo_head.php — single shared <head> partial.
 * Include from any PHP-rendered page:
 *
 *   $SEO = [
 *     'title'       => 'Yirgacheffe G1 Natural · 86 score · Verified Lot · Equity Coffee',
 *     'description' => 'Buy 60kg GrainPro of Yirgacheffe G1 natural processed at $5.40/lb FOB Djibouti…',
 *     'canonical'   => '/lot/yirgacheffe-g1-2026-q1-42',
 *     'og_image'    => 'https://equitycoffee.coffee/og/lot/42.jpg',
 *     'jsonld'      => json_encode([...Product schema...]),
 *     'lang'        => 'en',
 *     'noindex'     => false,
 *   ];
 *   include __DIR__ . '/partials/seo_head.php';
 *
 * For HTML-only pages, copy the rendered output once and replace the inline <head>.
 */

$SEO = $SEO ?? [];
$title       = htmlspecialchars($SEO['title']       ?? 'Equity Coffee — Buy & Sell Verified Specialty Coffee Globally', ENT_QUOTES);
$description = htmlspecialchars($SEO['description'] ?? 'The trade layer for specialty coffee. Discover verified lots, RFQs, EUDR-ready documentation, and fair-trade direct sourcing across 30+ origins.', ENT_QUOTES);
$path        = $SEO['canonical'] ?? ($_SERVER['REQUEST_URI'] ?? '/');
$canonical   = 'https://equitycoffee.coffee' . preg_replace('/\?.*$/', '', $path);
$ogImage     = htmlspecialchars($SEO['og_image']    ?? 'https://equitycoffee.coffee/images/og-equitycoffee.png', ENT_QUOTES);
$lang        = htmlspecialchars($SEO['lang']        ?? 'en', ENT_QUOTES);
$noindex     = !empty($SEO['noindex']);
$jsonld      = $SEO['jsonld'] ?? null;
?>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= $title ?></title>
<meta name="description" content="<?= $description ?>">
<?php if ($noindex): ?><meta name="robots" content="noindex,nofollow"><?php endif; ?>
<link rel="canonical" href="<?= htmlspecialchars($canonical, ENT_QUOTES) ?>">
<link rel="alternate" hreflang="en" href="<?= htmlspecialchars($canonical, ENT_QUOTES) ?>">
<link rel="alternate" hreflang="ar" href="<?= htmlspecialchars(preg_replace('#^https://equitycoffee\.coffee#', 'https://equitycoffee.coffee/ar', $canonical), ENT_QUOTES) ?>">
<link rel="alternate" hreflang="x-default" href="<?= htmlspecialchars($canonical, ENT_QUOTES) ?>">

<!-- Open Graph -->
<meta property="og:locale" content="<?= $lang === 'ar' ? 'ar_AR' : 'en_US' ?>">
<meta property="og:type" content="website">
<meta property="og:site_name" content="Equity Coffee">
<meta property="og:title" content="<?= $title ?>">
<meta property="og:description" content="<?= $description ?>">
<meta property="og:image" content="<?= $ogImage ?>">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:url" content="<?= htmlspecialchars($canonical, ENT_QUOTES) ?>">

<!-- Twitter / X -->
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="<?= $title ?>">
<meta name="twitter:description" content="<?= $description ?>">
<meta name="twitter:image" content="<?= $ogImage ?>">

<!-- Theme -->
<meta name="theme-color" content="#3E2723" media="(prefers-color-scheme: light)">
<meta name="theme-color" content="#1A1410" media="(prefers-color-scheme: dark)">

<!-- Icons -->
<link rel="icon" href="/favicon.ico">
<link rel="apple-touch-icon" href="/images/icons/apple-touch-icon.png">

<!-- PWA -->
<link rel="manifest" href="/manifest.webmanifest">

<!-- Fonts (self-hosted recommended; fallback to Google) -->
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@500;600;700&family=Manrope:wght@400;500;600;700&display=swap" rel="stylesheet">

<!-- Critical CSS -->
<link rel="stylesheet" href="/css/ec-design-system.css">
<link rel="stylesheet" href="/css/ec-improvements.css">

<!-- Icons (defer-loaded by ec-perf.js — keep CDN as fallback for now) -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" media="print" onload="this.media='all'">
<noscript><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css"></noscript>

<!-- App scripts -->
<script src="/js/common-auth.js" defer></script>
<script src="/js/common-api.js" defer></script>
<script src="/js/i18n.js" defer></script>
<script src="/js/ec-pwa.js" defer></script>
<script src="/js/ec-analytics.js" defer></script>

<!-- Org JSON-LD (always present) -->
<script type="application/ld+json">
{
  "@context": "https://schema.org",
  "@type": "Organization",
  "name": "Equity Coffee",
  "alternateName": "Equity Coffee — The Trade Layer for Coffee",
  "url": "https://equitycoffee.coffee",
  "logo": "https://equitycoffee.coffee/images/logo.png",
  "sameAs": [
    "https://www.linkedin.com/company/equitycoffee",
    "https://twitter.com/equitycoffee"
  ]
}
</script>

<?php if ($jsonld): ?>
<!-- Page-specific JSON-LD -->
<script type="application/ld+json">
<?= $jsonld ?>
</script>
<?php endif; ?>
