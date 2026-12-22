<?php
// Uitloggen: ALLEEN via POST met een geldig CSRF-token. Logout via een gewone
// GET-link zou via bv. <img src="https://site/logout.php"> op een externe
// pagina afgedwongen kunnen worden (logout-CSRF).
require_once __DIR__ . '/config.php';
bb_session_start();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_verify($_POST['csrf_token'] ?? '')) {
    header('Location: index.php');
    exit;
}

// 1. Maak alle sessievariabelen leeg
$_SESSION = array();

// 2. Verloop de sessie-cookie in de browser (zelfde cookie-parameters als bij het aanmaken)
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
}

// 3. Vernietig de sessie zelf op de server
session_destroy();

// 4. Stuur de gebruiker terug naar de homepagina
header('Location: index.php');
exit;
?>
