<?php
// ============================================================================
// Gedeelde bootstrap: sessiebeveiliging + configuratie + DB + CSRF.
// Alle sessies starten via bb_session_start() (gedefinieerd in config.php),
// zodat de beveiligde cookie-instellingen ALTIJD vóór session_start() gezet zijn.
// ============================================================================
require_once __DIR__ . '/../config.php';

bb_session_start();

try {
    $pdo = get_pdo();
} catch (\PDOException $e) {
    error_log('DB-verbinding mislukt: ' . $e->getMessage());
    die("De website is momenteel niet bereikbaar. Probeer het later opnieuw.");
}

// CSRF-token controleren voor elke schrijvende actie (POST)
$csrfValid = true;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfValid = csrf_verify($_POST['csrf_token'] ?? '');
}
