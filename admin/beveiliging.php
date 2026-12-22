<?php
// ============================================================================
// TWEESTAPSVERIFICATIE (2FA) instellen voor admin/medewerker.
// Werkt met elke TOTP-app (Google/Microsoft Authenticator, Aegis, 1Password, ...).
// Zolang personeel geen 2FA heeft, stuurt auth_check.php elke beheerpagina
// door naar deze pagina (BB_2FA_VERPLICHT_PERSONEEL in includes/beveiliging.php).
// Telefoon kwijt? Zie het noodgeval-SQL onderaan sql/beveiliging_migratie.sql.
// ============================================================================
require_once __DIR__ . '/auth_check.php';

try {
    $pdo = get_pdo();
} catch (\PDOException $e) {
    error_log('DB-verbinding mislukt: ' . $e->getMessage());
    die("De website is momenteel niet bereikbaar. Probeer het later opnieuw.");
}

$melding = '';
$meldingSoort = 'ok';
$beschikbaar = bb_2fa_beschikbaar($pdo);
$gebruikerId = (int)$_SESSION['user_id'];

$stmt = $pdo->prepare("SELECT email, wachtwoord, totp_secret FROM users WHERE id = ?");
$gebruiker = null;
if ($beschikbaar) {
    $stmt->execute([$gebruikerId]);
    $gebruiker = $stmt->fetch();
}
$actief = $gebruiker && (string)$gebruiker['totp_secret'] !== '';

if ($beschikbaar && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $code = is_string($_POST['totp_code'] ?? null) ? $_POST['totp_code'] : '';
    if (!csrf_verify($_POST['csrf_token'] ?? '')) {
        $melding = 'Ongeldige of verlopen aanvraag. Herlaad de pagina en probeer opnieuw.';
        $meldingSoort = 'fout';
    } elseif (!bb_rate_limit($pdo, '2fa_instellen_' . $gebruikerId, 10, 900)) {
        $melding = 'Te veel pogingen. Probeer het over een kwartier opnieuw.';
        $meldingSoort = 'fout';
    } elseif (isset($_POST['activeer_2fa']) && !$actief) {
        // Nieuwe app koppelen: de code moet kloppen met het geheim uit de sessie
        $geheim = (string)($_SESSION['bb_2fa_nieuw_geheim'] ?? '');
        $stap = bb_totp_controleer($geheim, $code);
        if ($geheim !== '' && $stap !== null) {
            $pdo->prepare("UPDATE users SET totp_secret = ?, totp_laatste_stap = ? WHERE id = ?")
                ->execute([$geheim, $stap, $gebruikerId]);
            unset($_SESSION['bb_2fa_nieuw_geheim']);
            session_regenerate_id(true);
            $_SESSION['bb_dashboard_ontgrendeld'] = $gebruikerId; // net een geldige code ingevuld
            header('Location: dashboard.php');
            exit;
        }
        $melding = 'De code klopt niet. Controleer of de tijd op je telefoon juist staat en probeer de volgende code.';
        $meldingSoort = 'fout';
    } elseif (isset($_POST['reset_2fa']) && $actief) {
        // Opnieuw instellen (bv. nieuwe telefoon): wachtwoord + huidige code vereist
        $wachtwoordOk = password_verify(is_string($_POST['wachtwoord'] ?? null) ? $_POST['wachtwoord'] : '', (string)$gebruiker['wachtwoord']);
        if ($wachtwoordOk && bb_totp_controleer((string)$gebruiker['totp_secret'], $code) !== null) {
            $pdo->prepare("UPDATE users SET totp_secret = NULL, totp_laatste_stap = NULL WHERE id = ?")->execute([$gebruikerId]);
            unset($_SESSION['bb_2fa_nieuw_geheim']);
            header('Location: beveiliging.php');
            exit;
        }
        $melding = 'Wachtwoord of code onjuist.';
        $meldingSoort = 'fout';
    }
}

// Nog geen 2FA: een (voorlopig) geheim in de sessie klaarzetten voor de QR-code
$geheimNieuw = '';
$otpUri = '';
if ($beschikbaar && !$actief && $gebruiker) {
    if (empty($_SESSION['bb_2fa_nieuw_geheim'])) {
        $_SESSION['bb_2fa_nieuw_geheim'] = bb_totp_nieuw_geheim();
    }
    $geheimNieuw = (string)$_SESSION['bb_2fa_nieuw_geheim'];
    $otpUri = bb_totp_uri((string)$gebruiker['email'], $geheimNieuw);
}
?>
<!DOCTYPE html>
<html lang="nl-BE">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tweestapsverificatie - Beam &amp; Bass</title>
    <link rel="icon" type="image/jpeg" href="../image/website-icon.jpg">
    <link rel="stylesheet" href="admin.css?v=<?php echo filemtime(__DIR__ . '/admin.css'); ?>">
</head>
<body>
<div class="container beveiliging-pagina">
    <p><a href="dashboard.php">&larr; Terug naar het dashboard</a></p>
    <h1>Tweestapsverificatie (2FA)</h1>

    <?php if ($melding !== ''): ?>
        <p class="msg <?php echo $meldingSoort === 'ok' ? 'msg-ok' : 'msg-fout'; ?>"><?php echo htmlspecialchars($melding); ?></p>
    <?php endif; ?>

    <?php if (!$beschikbaar): ?>
        <p class="msg msg-waarschuwing">Voer eerst <strong>sql/beveiliging_migratie.sql</strong> uit (als root). Daarna kan je hier 2FA instellen.</p>

    <?php elseif ($actief): ?>
        <p class="msg msg-ok">Tweestapsverificatie staat <strong>aan</strong> voor <?php echo htmlspecialchars((string)$gebruiker['email']); ?>.</p>
        <div class="form-section">
            <h3>Nieuwe telefoon of app?</h3>
            <p class="muted">Bevestig met je wachtwoord en een code uit je huidige app. Daarna koppel je meteen je nieuwe app.</p>
            <form method="POST" action="beveiliging.php">
                <?php echo csrf_field(); ?>
                <input type="password" name="wachtwoord" placeholder="Wachtwoord" autocomplete="current-password" required>
                <input type="text" name="totp_code" inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7" autocomplete="one-time-code" placeholder="Code (6 cijfers)" required>
                <button type="submit" name="reset_2fa" class="btn-delete" data-bb-action="confirm" data-bb-msg="2FA opnieuw instellen? Je huidige app werkt daarna niet meer.">Opnieuw instellen</button>
            </form>
        </div>

    <?php else: ?>
        <?php if (BB_2FA_VERPLICHT_PERSONEEL): ?>
            <p class="msg msg-waarschuwing">Voor beheerders is tweestapsverificatie verplicht. Stel het nu in om verder te gaan.</p>
        <?php endif; ?>
        <div class="form-section">
            <h3>1. Scan de QR-code</h3>
            <p class="muted">Open je authenticator-app (bv. Google Authenticator, Microsoft Authenticator of Aegis) en scan deze code.</p>
            <div id="totpQr" class="beveiliging-qr" data-otpauth="<?php echo htmlspecialchars($otpUri); ?>" role="img" aria-label="QR-code voor je authenticator-app"></div>
            <p class="muted">Lukt scannen niet? Voer dan deze sleutel manueel in:</p>
            <p class="totp-geheim"><?php echo htmlspecialchars(trim(chunk_split($geheimNieuw, 4, ' '))); ?></p>

            <h3>2. Vul de code uit de app in</h3>
            <form method="POST" action="beveiliging.php">
                <?php echo csrf_field(); ?>
                <input type="text" name="totp_code" inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7" autocomplete="one-time-code" placeholder="123456" required autofocus>
                <button type="submit" name="activeer_2fa" class="btn-add">Activeren</button>
            </form>
        </div>
    <?php endif; ?>
</div>
<?php if ($otpUri !== ''): ?>
<script src="../js/vendor/qrcode-generator-1.4.4.min.js" defer></script>
<script src="../js/totp-qr.js?v=<?php echo filemtime(__DIR__ . '/../js/totp-qr.js'); ?>" defer></script>
<?php endif; ?>
<script src="../js/bb-events.js?v=<?php echo filemtime(__DIR__ . '/../js/bb-events.js'); ?>" defer></script>
</body>
</html>
