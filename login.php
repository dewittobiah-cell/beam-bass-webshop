<?php
// Inloggen/registreren loopt volledig via de overlay op index.php (includes/auth.php).
// Deze pagina blijft alleen bestaan als redirect voor oude links en bookmarks.
require_once __DIR__ . '/config.php';
bb_session_start();
header('Location: index.php#huren');
exit;
