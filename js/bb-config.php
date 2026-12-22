<?php
// ============================================================================
// Configuratie-object voor js/visualizer.js: de broodnodige PHP-variabelen
// (POPULAR_SETS, isLoggedIn, csrfToken, cartUnavailableDates, ...) worden als
// JSON in window.BB_CONFIG gezet — als extern script, zodat de pagina geen
// inline <script> nodig heeft (CSP-vriendelijk).
// index.php plaatst het object in $_SESSION['bb_config'] vóór de output.
// ============================================================================
require_once __DIR__ . '/../config.php';
header('Content-Type: application/javascript; charset=UTF-8');
header('Cache-Control: no-store');

// Ingeladen vanaf een andere website (<script src> op een vreemde pagina)?
// Dan niets uit de sessie prijsgeven (o.a. het CSRF-token).
if (bb_is_cross_site_verzoek()) {
    echo "window.BB_CONFIG = {};\n";
    exit;
}
bb_session_start();

$config = $_SESSION['bb_config'] ?? [
    'csrfToken' => csrf_token(),
    'isLoggedIn' => isset($_SESSION['user_id']),
    'cartUnavailableDates' => [],
    'availabilityWindowDays' => (int)CART_AVAILABILITY_WINDOW_DAYS,
    'popularSets' => [],
    'orderSuccess' => false,
    'orderId' => null,
    'toast' => null,
    'waitlistMessage' => null,
    'newsletterMessage' => null,
];
// Staffel per extra huurdag altijd uit config.php (één bron voor PHP en JS)
$config['staffelExtraDag'] = (float)BB_STAFFEL_EXTRA_DAG;
echo 'window.BB_CONFIG = ' . json_encode($config, JSON_UNESCAPED_UNICODE) . ';' . "\n";
