<?php
// ============================================================================
// Dynamische sitemap — wordt via .htaccess als /sitemap.xml geserveerd.
// Elke sectie van index.php heeft een eigen adres (index.php?pagina=...),
// met eigen titel en canonical (zie $bbPaginas in index.php).
// ============================================================================
require_once __DIR__ . '/config.php';

// Vaste basis-URL uit config.php (niet afleiden van de vervalsbare Host-header)
$base = BB_BASE_URL;

$pages = [
    ['loc' => $base . 'index.php',                    'changefreq' => 'weekly',  'priority' => '1.0'],
    ['loc' => $base . 'index.php?pagina=huren',       'changefreq' => 'weekly',  'priority' => '0.9'],
    ['loc' => $base . 'index.php?pagina=assortiment', 'changefreq' => 'weekly',  'priority' => '0.8'],
    ['loc' => $base . 'index.php?pagina=over-ons',    'changefreq' => 'monthly', 'priority' => '0.5'],
    ['loc' => $base . 'index.php?pagina=contact',     'changefreq' => 'monthly', 'priority' => '0.5'],
    ['loc' => $base . 'voorwaarden.php',              'changefreq' => 'monthly', 'priority' => '0.4'],
];

header('Content-Type: application/xml; charset=UTF-8');
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
<?php foreach ($pages as $page): ?>
    <url>
        <loc><?php echo htmlspecialchars($page['loc'], ENT_XML1, 'UTF-8'); ?></loc>
        <changefreq><?php echo $page['changefreq']; ?></changefreq>
        <priority><?php echo $page['priority']; ?></priority>
    </url>
<?php endforeach; ?>
</urlset>
