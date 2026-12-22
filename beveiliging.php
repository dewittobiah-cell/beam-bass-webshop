<?php
// ============================================================================
// TWEESTAPSVERIFICATIE (2FA) instellen voor elke ingelogde gebruiker (optioneel).
// Zelfde werking als admin/beveiliging.php: TOTP-app koppelen via QR-code,
// of uitzetten met wachtwoord + huidige code. Het inloggen zelf (code vragen
// zodra users.totp_secret gevuld is) zit al in includes/auth.php.
// Voor personeel blijft 2FA verplicht: auth_check.php vraagt het opnieuw in te stellen.
// ============================================================================
require_once __DIR__ . '/config.php';
bb_session_start();
header('Cache-Control: private, no-store, max-age=0');
header('X-Robots-Tag: noindex, nofollow');

if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

try {
    $pdo = get_pdo();
} catch (\PDOException $e) {
    error_log('DB-verbinding mislukt: ' . $e->getMessage());
    die("De website is momenteel niet bereikbaar. Probeer het later opnieuw.");
}

if (bb_sessie_gebruiker($pdo) === null) {
    header('Location: index.php');
    exit;
}

$melding = '';
$beschikbaar = bb_2fa_beschikbaar($pdo);
$gebruikerId = (int)$_SESSION['user_id'];

$gebruiker = null;
if ($beschikbaar) {
    $stmt = $pdo->prepare("SELECT email, wachtwoord, totp_secret FROM users WHERE id = ?");
    $stmt->execute([$gebruikerId]);
    $gebruiker = $stmt->fetch();
}
$actief = $gebruiker && (string)$gebruiker['totp_secret'] !== '';

if ($beschikbaar && $gebruiker && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $code = is_string($_POST['totp_code'] ?? null) ? $_POST['totp_code'] : '';
    if (!csrf_verify($_POST['csrf_token'] ?? '')) {
        $melding = 'Ongeldige of verlopen aanvraag. Herlaad de pagina en probeer opnieuw.';
    } elseif (!bb_rate_limit($pdo, '2fa_instellen_' . $gebruikerId, 10, 900)) {
        $melding = 'Te veel pogingen. Probeer het over een kwartier opnieuw.';
    } elseif (isset($_POST['activeer_2fa']) && !$actief) {
        // Nieuwe app koppelen: de code moet kloppen met het geheim uit de sessie
        $geheim = (string)($_SESSION['bb_2fa_nieuw_geheim'] ?? '');
        $stap = bb_totp_controleer($geheim, $code);
        if ($geheim !== '' && $stap !== null) {
            $pdo->prepare("UPDATE users SET totp_secret = ?, totp_laatste_stap = ? WHERE id = ?")
                ->execute([$geheim, $stap, $gebruikerId]);
            unset($_SESSION['bb_2fa_nieuw_geheim']);
            session_regenerate_id(true);
            $_SESSION['bb_toast_flash'] = ['type' => 'success', 'message' => 'Tweestapsverificatie staat aan.'];
            header('Location: index.php');
            exit;
        }
        $melding = 'De code klopt niet. Controleer of de tijd op je telefoon juist staat en probeer de volgende code.';
    } elseif (isset($_POST['uitzetten_2fa']) && $actief) {
        // Uitzetten (of nieuwe telefoon): wachtwoord + huidige code vereist
        $wachtwoordOk = password_verify(is_string($_POST['wachtwoord'] ?? null) ? $_POST['wachtwoord'] : '',(string)$gebruiker['wachtwoord']);
        if ($wachtwoordOk && bb_totp_controleer((string)$gebruiker['totp_secret'], $code) !== null) {
            $pdo->prepare("UPDATE users SET totp_secret = NULL, totp_laatste_stap = NULL WHERE id = ?")->execute([$gebruikerId]);
            unset($_SESSION['bb_2fa_nieuw_geheim']);
            $_SESSION['bb_toast_flash'] = ['type' => 'success', 'message' => 'Tweestapsverificatie staat uit.'];
            header('Location: index.php');
            exit;
        }
        $melding = 'Wachtwoord of code onjuist.';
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
    <meta name="robots" content="noindex, nofollow">
    <title>Tweestapsverificatie - Beam &amp; Bass</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Archivo:wdth,wght@100..125,600..800&family=Inter:wght@400;500;600;700&display=swap">
    <link rel="stylesheet" href="css/stylesheet.css?v=<?php echo filemtime(__DIR__ . '/css/stylesheet.css'); ?>">
    <link rel="icon" type="image/jpeg" href="image/website-icon.jpg">
</head>
<body>
    <header>
        <nav class="navbar">
            <div class="nav-left">
                <a href="index.php" class="menu-link">&larr; Terug naar de website</a>
            </div>
        </nav>
    </header>

    <section class="active beveiliging-pagina">
        <h1>Tweestapsverificatie</h1>
        <p>Met tweestapsverificatie (2FA) vraagt de website bij het inloggen naast je wachtwoord ook een code uit een app op je telefoon. Zo kan niemand inloggen met alleen je wachtwoord.</p>

        <?php if ($melding !== ''): ?>
            <p class="beveiliging-fout" role="alert"><?php echo htmlspecialchars($melding); ?></p>
        <?php endif; ?>

        <?php if (!$beschikbaar): ?>
            <p>Tweestapsverificatie is momenteel niet beschikbaar. Probeer het later opnieuw.</p>

        <?php elseif ($actief): ?>
            <p class="beveiliging-status">Tweestapsverificatie staat <strong>aan</strong> voor <?php echo htmlspecialchars((string)$gebruiker['email']); ?>.</p>
            <h2>Uitzetten of nieuwe telefoon</h2>
            <p>Bevestig met je wachtwoord en een code uit je app. Op een nieuwe telefoon zet je het daarna meteen weer aan.</p>
            <form method="POST" action="beveiliging.php" class="beveiliging-form">
                <?php echo csrf_field(); ?>
                <input type="password" name="wachtwoord" placeholder="Wachtwoord" autocomplete="current-password" required aria-label="Wachtwoord">
                <input type="text" name="totp_code" inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7" autocomplete="one-time-code" placeholder="Code (6 cijfers)" required aria-label="Code uit je app">
                <button type="submit" name="uitzetten_2fa" class="btn-danger">Tweestapsverificatie uitzetten</button>
            </form>

        <?php else: ?>
            <h2>1. Scan de QR-code</h2>
            <p>Open een authenticator-app (bv. Google Authenticator, Microsoft Authenticator of Aegis) en scan deze code.</p>
            <div id="totpQr" class="beveiliging-qr" data-otpauth="<?php echo htmlspecialchars($otpUri); ?>" role="img" aria-label="QR-code voor je authenticator-app"></div>
            <p>Lukt scannen niet? Voer dan deze sleutel manueel in:</p>
            <p class="totp-geheim"><?php echo htmlspecialchars(trim(chunk_split($geheimNieuw, 4, ' '))); ?></p>

            <h2>2. Vul de code uit de app in</h2>
            <form method="POST" action="beveiliging.php" class="beveiliging-form">
                <?php echo csrf_field(); ?>
                <input type="text" name="totp_code" inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7" autocomplete="one-time-code" placeholder="123456" required autofocus aria-label="Code uit je app">
                <button type="submit" name="activeer_2fa">Activeren</button>
            </form>
        <?php endif; ?>
    </section>
<?php if ($otpUri !== ''): ?>
<script src="js/vendor/qrcode-generator-1.4.4.min.js" defer></script>
<script src="js/totp-qr.js?v=<?php echo filemtime(__DIR__ . '/js/totp-qr.js'); ?>" defer></script>
<?php endif; ?>
</body>
</html>
