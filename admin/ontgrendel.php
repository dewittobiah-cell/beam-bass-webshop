<?php
// ============================================================================
// DASHBOARD ONTGRENDELEN met een 2FA-code, ook als je al ingelogd bent.
// auth_check.php stuurt personeel hierheen zolang de sessie nog niet
// ontgrendeld is ($_SESSION['bb_dashboard_ontgrendeld'] = user-id).
// Na de juiste code blijft het dashboard open tot je uitlogt.
// ============================================================================
require_once __DIR__ . '/auth_check.php';

$gebruikerId = (int)$_SESSION['user_id'];

// Terug naar de pagina die je wilde openen (alleen een bestand in deze map)
$terug = is_string($_GET['terug'] ?? null) ? $_GET['terug'] : '';
if (!preg_match('/^[a-z_]+\.php(\?[\w=&%.-]*)?$/i', $terug) || strpos($terug, 'ontgrendel.php') === 0) {
    $terug = 'dashboard.php';
}

// Geen 2FA (kolommen ontbreken) of al ontgrendeld: niets te doen
if (!$bbAdmin2faActief || ($_SESSION['bb_dashboard_ontgrendeld'] ?? 0) === $gebruikerId) {
    header('Location: ' . $terug);
    exit;
}

try {
    $pdo = get_pdo();
} catch (\PDOException $e) {
    error_log('DB-verbinding mislukt: ' . $e->getMessage());
    die("De website is momenteel niet bereikbaar. Probeer het later opnieuw.");
}

$melding = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $code = is_string($_POST['totp_code'] ?? null) ? $_POST['totp_code'] : '';
    if (!csrf_verify($_POST['csrf_token'] ?? '')) {
        $melding = 'Ongeldige of verlopen aanvraag. Herlaad de pagina en probeer opnieuw.';
    } elseif (!bb_rate_limit($pdo, '2fa_' . $gebruikerId, 5, 900)) {
        $melding = 'Te veel foute codes. Probeer het over een kwartier opnieuw.';
    } else {
        $stmt = $pdo->prepare("SELECT totp_secret, totp_laatste_stap FROM users WHERE id = ?");
        $stmt->execute([$gebruikerId]);
        $rij = $stmt->fetch();
        $laatste = ($rij && $rij['totp_laatste_stap'] !== null) ? (int)$rij['totp_laatste_stap'] : null;
        $stap = $rij ? bb_totp_controleer((string)$rij['totp_secret'], $code, $laatste) : null;
        if ($stap !== null) {
            // Code maar één keer bruikbaar (zelfde aanpak als bij het inloggen)
            $upd = $pdo->prepare("UPDATE users SET totp_laatste_stap = ? WHERE id = ? AND (totp_laatste_stap IS NULL OR totp_laatste_stap < ?)");
            $upd->execute([$stap, $gebruikerId, $stap]);
            if ($upd->rowCount() > 0) {
                bb_rate_limit_reset($pdo, '2fa_' . $gebruikerId);
                session_regenerate_id(true);
                $_SESSION['bb_dashboard_ontgrendeld'] = $gebruikerId;
                header('Location: ' . $terug);
                exit;
            }
        }
        $melding = 'Onjuiste of al gebruikte code. Wacht op de volgende code in je app en probeer opnieuw.';
    }
}
?>
<!DOCTYPE html>
<html lang="nl-BE">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard ontgrendelen - Beam &amp; Bass</title>
    <link rel="icon" type="image/jpeg" href="../image/website-icon.jpg">
    <link rel="stylesheet" href="admin.css?v=<?php echo filemtime(__DIR__ . '/admin.css'); ?>">
</head>
<body>
<div class="container beveiliging-pagina">
    <p><a href="../index.php">&larr; Terug naar de website</a></p>
    <h1>Dashboard ontgrendelen</h1>

    <?php if ($melding !== ''): ?>
        <p class="msg msg-fout"><?php echo htmlspecialchars($melding); ?></p>
    <?php endif; ?>

    <div class="form-section">
        <p class="muted">Vul de code uit je authenticator-app in. Daarna blijft het dashboard open tot je uitlogt.</p>
        <form method="POST" action="ontgrendel.php?terug=<?php echo rawurlencode($terug); ?>">
            <?php echo csrf_field(); ?>
            <input type="text" name="totp_code" inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7" autocomplete="one-time-code" placeholder="123456" required autofocus aria-label="Code uit je app">
            <button type="submit" class="btn-add">Ontgrendelen</button>
        </form>
        <p class="muted">Telefoon kwijt? Vraag een beheerder om je 2FA te resetten.</p>
    </div>
</div>
</body>
</html>
