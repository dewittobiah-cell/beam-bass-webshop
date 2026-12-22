<?php
// ============================================================================
// HEAD — SEO-meta, Google Fonts (niet-render-blocking), stylesheets,
// structured data (schema.org JSON-LD) en Matomo-analytics.
// Geïncudeerd vanuit index.php; $products en $reviews komen uit die scope.
// ============================================================================
// Vaste basis-URL uit config.php (niet afleiden van de vervalsbare Host-header)
$bbBaseUrl = BB_BASE_URL;

// LocalBusiness-schema voor Beam & Bass (Hasselt / Limburg)
$bbLocalBusiness = [
    '@type' => 'LocalBusiness',
    '@id' => $bbBaseUrl . '#organization',
    'name' => 'Beam & Bass',
    'description' => 'Professioneel licht- en geluidsverhuur in Hasselt en heel Limburg: speakers, DJ-sets, moving heads, rookmachines en complete podiumopstellingen, bij u op locatie geleverd.',
    'url' => $bbBaseUrl,
    'telephone' => '+32469150743',
    'email' => BB_PUBLIEK_EMAIL,
    'address' => [
        '@type' => 'PostalAddress',
        'addressLocality' => 'Hasselt',
        'addressRegion' => 'Limburg',
        'addressCountry' => 'BE',
    ],
    'geo' => [
        '@type' => 'GeoCoordinates',
        'latitude' => 50.9307,
        'longitude' => 5.3328,
    ],
    'areaServed' => [
        ['@type' => 'City', 'name' => 'Hasselt'],
        ['@type' => 'AdministrativeArea', 'name' => 'Limburg'],
        ['@type' => 'AdministrativeArea', 'name' => 'Vlaanderen'],
    ],
    'openingHoursSpecification' => [[
        '@type' => 'OpeningHoursSpecification',
        'dayOfWeek' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'],
        'opens' => '10:00',
        'closes' => '22:00',
    ]],
    'priceRange' => '€€',
    'sameAs' => [
        'https://www.instagram.com/beam_and_bass_official',
        'https://www.youtube.com/@beam_and_bass_official',
    ],
];
// AggregateRating op basis van de goedgekeurde reviews uit de database
if (!empty($reviews)) {
    $bbStars = array_map(fn($r) => (int)$r['sterren'], $reviews);
    $bbLocalBusiness['aggregateRating'] = [
        '@type' => 'AggregateRating',
        'ratingValue' => round(array_sum($bbStars) / count($bbStars), 1),
        'reviewCount' => count($bbStars),
        'bestRating' => 5,
        'worstRating' => 1,
    ];
}
// Product-schema's (naam, beschrijving, prijs in EUR, voorraadstatus) per product
$bbGraph = [$bbLocalBusiness];
foreach ($products as $p) {
    $bbFoto = (string)($p['foto'] ?? '');
    $bbProduct = [
        '@type' => 'Product',
        'name' => $p['naam'],
        'description' => (string)($p['beschrijving'] ?? ''),
        'offers' => [
            '@type' => 'Offer',
            'url' => $bbBaseUrl . 'index.php#huren',
            'price' => number_format((float)$p['prijs'], 2, '.', ''),
            'priceCurrency' => 'EUR',
            'availability' => ((int)($p['aantal_in_stock'] ?? 0) > 0) ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
        ],
    ];
    if ($bbFoto !== '') {
        $bbProduct['image'] = $bbBaseUrl . (strpos($bbFoto, '/') !== false ? $bbFoto : 'image/products/' . $bbFoto);
    }
    $bbGraph[] = $bbProduct;
}
$bbJsonLd = ['@context' => 'https://schema.org', '@graph' => $bbGraph];
?>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php
    // Titel, beschrijving en canonical van de opgevraagde pagina (index.php?pagina=...)
    $bbHeadPagina = $bbPaginas[$bbPagina ?? 'home'] ?? ['titel' => 'Beam & Bass - Licht & geluid verhuur', 'beschrijving' => ''];
    $bbHeadUrl = $bbBaseUrl . (function_exists('bb_pagina_url') ? bb_pagina_url($bbPagina ?? 'home') : 'index.php');
?>
    <title><?php echo htmlspecialchars($bbHeadPagina['titel']); ?></title>
    <meta name="description" content="<?php echo htmlspecialchars($bbHeadPagina['beschrijving']); ?>">
    <meta name="keywords" content="licht verhuur, geluid verhuur, DJ set huren, Beam and Bass, Hasselt, Limburg, partyverhuur">
    <link rel="canonical" href="<?php echo htmlspecialchars($bbHeadUrl); ?>">

    <meta property="og:title" content="<?php echo htmlspecialchars($bbHeadPagina['titel']); ?>">
    <meta property="og:description" content="Huur professioneel licht en geluid voor jouw feest of evenement in Limburg. Bekijk ons aanbod en de live visuele opstelling!">
    <meta property="og:image" content="<?php echo htmlspecialchars($bbBaseUrl . 'image/website-icon.jpg'); ?>">
    <meta property="og:url" content="<?php echo htmlspecialchars($bbHeadUrl); ?>">
    <meta property="og:type" content="website">
    <link rel="icon" type="image/jpeg" href="image/website-icon.jpg">
    <!-- Google Fonts niet-render-blocking laden: preconnect + preload, daarna
         pas toepassen (media="print" -> 'all' via js/visualizer.js), met
         noscript-fallback als volledige stylesheet. -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preload" as="style" href="https://fonts.googleapis.com/css2?family=Archivo:wdth,wght@100..125,600..800&family=Inter:wght@400;500;600;700&display=swap">
    <link rel="stylesheet" id="googleFontsStylesheet" href="https://fonts.googleapis.com/css2?family=Archivo:wdth,wght@100..125,600..800&family=Inter:wght@400;500;600;700&display=swap" media="print">
    <noscript><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Archivo:wdth,wght@100..125,600..800&family=Inter:wght@400;500;600;700&display=swap"></noscript>

    <link rel="stylesheet" href="css/stylesheet.css?v=<?php echo filemtime(__DIR__ . '/../css/stylesheet.css'); ?>">

    <!-- Structured data (schema.org): LocalBusiness + Producten -->
    <!-- JSON_HEX_TAG/AMP: een "</script>" in een productbeschrijving kan zo nooit uit het scriptblok breken -->
    <script type="application/ld+json"><?php echo json_encode($bbJsonLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP); ?></script>

    <?php if (MATOMO_ENABLED && MATOMO_URL !== ''): ?>
    <!-- Matomo analytics, cookieloos (disableCookies) — privacy-vriendelijk.
         URL + site-ID configureerbaar via MATOMO_URL / MATOMO_SITE_ID in config.php. -->
    <script defer src="js/matomo-setup.php"></script>
    <script defer src="<?php echo htmlspecialchars(rtrim(MATOMO_URL, '/') . '/matomo.js'); ?>"></script>
    <?php endif; ?>
</head>
