<?php
// Toegangscontrole voor de admin-map:
// - 'admin'      -> volledige toegang (producten, pakketten, klanten + alles van medewerker)
// - 'medewerker' -> beperkte toegang (bestellingen, blokkeringen, foto's, reviews)
// - 'klant' of niet ingelogd -> geen toegang, terug naar de website
require_once __DIR__ . '/../config.php';

// Beheerpagina's nooit in zoekmachines en nooit in een gedeelde cache
// (vervangt de Disallow-regel in robots.txt, die de admin-map juist verraadde)
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: private, no-store, max-age=0');

bb_session_start();

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['user_rol'] ?? '', ['admin', 'medewerker'], true)) {
    // Geen personeel? Terug naar de website
    header("Location: ../index.php");
    exit;
}

// De rol altijd opnieuw uit de database halen: een verlopen sessiewaarde
// (bv. na een rolwijziging van admin naar klant) mag geen toegang geven.
// bb_sessie_gebruiker() logt ook uit als het wachtwoord intussen gewijzigd is.
try {
    $bbAdminPdo = get_pdo();
    $bbAdminGebruiker = bb_sessie_gebruiker($bbAdminPdo);

    if ($bbAdminGebruiker === null || !in_array($bbAdminGebruiker['rol'], ['admin', 'medewerker'], true)) {
        // Account bestaat niet (meer), is geen personeel of de sessie is ongeldig
        bb_sessie_beeindigen();
        header("Location: ../index.php");
        exit;
    }
    $_SESSION['user_rol'] = $bbAdminGebruiker['rol'];

    // Tweestapsverificatie verplicht voor personeel (zodra de kolommen bestaan):
    // zonder 2FA alleen toegang tot de pagina om het in te stellen.
    $bbAdmin2faActief = false;
    if (bb_2fa_beschikbaar($bbAdminPdo)) {
        $st2fa = $bbAdminPdo->prepare("SELECT totp_secret FROM users WHERE id = ?");
        $st2fa->execute([(int)$bbAdminGebruiker['id']]);
        $bbAdmin2faActief = (string)$st2fa->fetchColumn() !== '';
        if (BB_2FA_VERPLICHT_PERSONEEL && !$bbAdmin2faActief && basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'beveiliging.php') {
            header("Location: beveiliging.php");
            exit;
        }
    }

    // Dashboard ontgrendelen: één keer per sessie opnieuw een 2FA-code vragen,
    // ook al ben je al ingelogd (geldt tot uitloggen). Zie admin/ontgrendel.php.
    $bbScript = basename($_SERVER['SCRIPT_NAME'] ?? '');
    if ($bbAdmin2faActief
        && ($_SESSION['bb_dashboard_ontgrendeld'] ?? 0) !== (int)$bbAdminGebruiker['id']
        && !in_array($bbScript, ['beveiliging.php', 'ontgrendel.php'], true)) {
        $bbTerug = basename($_SERVER['REQUEST_URI'] ?? '');
        header('Location: ontgrendel.php' . (preg_match('/^[a-z_]+\.php(\?[\w=&%.-]*)?$/i', $bbTerug) ? '?terug=' . rawurlencode($bbTerug) : ''));
        exit;
    }
    unset($bbAdminPdo);
} catch (\PDOException $e) {
    error_log('Rolcontrole admin-map mislukt: ' . $e->getMessage());
    header("Location: ../index.php");
    exit;
}

// Volledige rechten (producten, pakketten, klanten) uitsluitend voor de rol 'admin'
define('IS_FULL_ADMIN', ($_SESSION['user_rol'] === 'admin'));

// Secties in dashboard.php die een medewerker mag gebruiken
define('MEDEWERKER_SECTIES', 'overzicht,bestellingen,wachtlijst,blokkeringen,fotos,reviews,faq');

function admin_mag_sectie($section) {
    if (IS_FULL_ADMIN) {
        return true;
    }
    return in_array($section, explode(',', MEDEWERKER_SECTIES), true);
}
