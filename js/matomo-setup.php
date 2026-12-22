<?php
// ============================================================================
// Matomo-setup (cookieloos / privacy-vriendelijk). Wordt als extern script
// vóór matomo.js geladen (zie includes/head.php), zodat de CSP geen inline
// scripts hoeft toe te staan. URL + site-ID via config.php (MATOMO_URL /
// MATOMO_SITE_ID / MATOMO_ENABLED).
// ============================================================================
require_once __DIR__ . '/../config.php';
header('Content-Type: application/javascript; charset=UTF-8');
header('Cache-Control: public, max-age=3600');

if (!MATOMO_ENABLED || MATOMO_URL === '') {
    echo "// Matomo is uitgeschakeld (MATOMO_ENABLED=false)\n";
    exit;
}
$bbTrackerUrl = rtrim(MATOMO_URL, '/') . '/matomo.php';
$bbSiteId = (int)MATOMO_SITE_ID;
?>
var _paq = window._paq = window._paq || [];
_paq.push(['disableCookies']); // cookieloos: geen tracking-cookies
_paq.push(['setTrackerUrl', '<?php echo $bbTrackerUrl; ?>']);
_paq.push(['setSiteId', '<?php echo $bbSiteId; ?>']);
_paq.push(['enableLinkTracking']);
_paq.push(['trackPageView']);
