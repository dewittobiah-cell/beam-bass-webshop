<?php
// Klantfactuur: alleen zichtbaar voor de ingelogde klant die de bestelling zelf plaatste
require_once __DIR__ . '/config.php';
bb_session_start();
// Vertrouwelijk document: niet cachen (gedeelde computers, proxies) en niet indexeren
header('Cache-Control: private, no-store, max-age=0');
header('X-Robots-Tag: noindex, nofollow');

if (!isset($_SESSION['user_id'])) {
    http_response_code(403);
    die("Je moet ingelogd zijn om je factuur te bekijken. <a href='index.php#huren'>Terug naar de shop</a>");
}

$orderId = (int)($_GET['id'] ?? 0);

try {
    $pdo = get_pdo();
} catch (\PDOException $e) {
    die("De website is momenteel niet bereikbaar.");
}

if (bb_sessie_gebruiker($pdo) === null) {
    http_response_code(403);
    die("Je sessie is verlopen. <a href='index.php'>Log opnieuw in</a>");
}

$stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ? AND klant_id = ?");
$stmt->execute([$orderId, (int)$_SESSION['user_id']]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    http_response_code(404);
    die("Factuur niet gevonden. <a href='index.php'>Terug</a>");
}

$stmtItems = $pdo->prepare("
    SELECT oi.aantal, oi.prijs_per_stuk, p.naam
    FROM order_items oi
    JOIN products p ON p.id = oi.product_id
    WHERE oi.order_id = ?
    ORDER BY p.naam ASC
");
$stmtItems->execute([$orderId]);
$items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

$factuurNummer = bb_factuurnummer($order);
$huurDagen = rental_days($order['startdatum'], $order['einddatum'], $order['tijd_van'] ?? null, $order['tijd_tot'] ?? null);
$verwerkt = !empty($order['verwerkt']);
$betaald = !empty($order['betaald']);

function factuur_bedrag(float $prijs): string {
    return number_format($prijs, 2, ',', '.');
}

// Betaalgegevens: alleen tonen als er een IBAN ingesteld is en er nog betaald moet worden
$teBetalen = (float)$order['totaalprijs'];
$toonBetaalblok = BB_IBAN !== '' && !$betaald && empty($order['geannuleerd']) && $teBetalen > 0;
$mededeling = bb_gestructureerde_mededeling((int)$order['id']);
$epcPayload = $toonBetaalblok ? bb_epc_qr_payload($teBetalen, $mededeling) : '';
?>
<!DOCTYPE html>
<html lang="nl-BE">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Factuur <?php echo $factuurNummer; ?> - Beam &amp; Bass</title>
    <link rel="stylesheet" href="css/factuur.css?v=<?php echo filemtime(__DIR__ . '/css/factuur.css'); ?>">
</head>
<body>
<div class="factuur">
    <div class="top">
        <div>
            <h1>Beam &amp; Bass</h1>
            <div class="top-ondertitel">Licht &amp; Geluid verhuur — Hasselt</div>
            <div class="top-ondertitel"><?php echo htmlspecialchars(BB_ADRES); ?><br>Ondernemingsnummer <?php echo htmlspecialchars(BB_ONDERNEMINGSNUMMER); ?><br>Btw <?php echo htmlspecialchars(BB_BTW_NUMMER); ?></div>
        </div>
        <div class="rechts">
            <strong class="factuur-nr">Factuur <?php echo $factuurNummer; ?></strong><br>
            Factuurdatum: <?php echo date('d-m-Y', bb_factuur_ts($order)); ?><br>
            <?php if (!empty($order['geannuleerd'])): ?>
            <span class="badge wacht">Geannuleerd</span>
            <?php else: ?>
            <span class="badge <?php echo $verwerkt ? 'ok' : 'wacht'; ?>"><?php echo $verwerkt ? 'Verwerkt' : 'Te verwerken'; ?></span>
            <span class="badge <?php echo $betaald ? 'ok' : 'wacht'; ?>"><?php echo $betaald ? 'Betaald' : 'Niet betaald'; ?></span>
            <?php endif; ?>
        </div>
    </div>

    <div class="meta">
        <strong>Opdrachtgever:</strong> <?php echo htmlspecialchars($_SESSION['user_naam'] ?? 'Klant'); ?><br>
        <strong>Evenementlocatie:</strong> <?php echo htmlspecialchars($order['locatienaam'] ?? ''); ?>,
        <?php echo htmlspecialchars($order['locatieadres'] ?? ''); ?><br>
        <strong>Huurperiode:</strong>
        <?php echo date('d-m-Y', strtotime($order['startdatum'])); ?> tot
        <?php echo date('d-m-Y', strtotime($order['einddatum'])); ?>
        (<?php echo $huurDagen; ?> huurdag<?php echo $huurDagen === 1 ? '' : 'en'; ?>)<br>
        <strong>Huurtijd:</strong> van <?php echo htmlspecialchars($order['tijd_van'] ?? ''); ?> tot <?php echo htmlspecialchars($order['tijd_tot'] ?? ''); ?><br>
        <?php if (!empty($order['opmerkingen'])): ?>
            <strong>Opmerkingen:</strong> <?php echo nl2br(htmlspecialchars($order['opmerkingen'])); ?><br>
        <?php endif; ?>
    </div>

    <table>
        <thead>
            <tr>
                <th>Artikel</th>
                <th class="num">Aantal</th>
                <th class="num">Prijs/stuk</th>
                <th class="num">Subtotaal (dagtarief)</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($items as $item): ?>
                <tr>
                    <td><?php echo htmlspecialchars($item['naam']); ?></td>
                    <td class="num"><?php echo (int)$item['aantal']; ?></td>
                    <td class="num">€<?php echo factuur_bedrag((float)$item['prijs_per_stuk']); ?></td>
                    <td class="num">€<?php echo factuur_bedrag((float)$item['prijs_per_stuk'] * (int)$item['aantal']); ?></td>
                </tr>
            <?php endforeach; ?>
            <?php foreach (bb_factuur_regels($order, $items) as [$tekst, $bedrag]): ?>
            <tr>
                <td colspan="3" class="num zonder-rand"><?php echo htmlspecialchars($tekst); ?></td>
                <td class="num zonder-rand">€<?php echo factuur_bedrag($bedrag); ?></td>
            </tr>
            <?php endforeach; ?>
            <tr>
                <td colspan="3" class="totaal">Totaal te betalen (incl. btw):</td>
                <td class="totaal num">€<?php echo factuur_bedrag((float)$order['totaalprijs']); ?></td>
            </tr>
        </tbody>
    </table>

    <?php if ($toonBetaalblok): ?>
    <div class="betaal">
        <div>
            <h2>Betalen</h2>
            <dl>
                <dt>Bedrag</dt><dd>€<?php echo factuur_bedrag($teBetalen); ?></dd>
                <dt>Rekening</dt><dd><?php echo htmlspecialchars(BB_IBAN); ?></dd>
                <?php if (BB_BIC !== ''): ?><dt>BIC</dt><dd><?php echo htmlspecialchars(BB_BIC); ?></dd><?php endif; ?>
                <dt>Op naam van</dt><dd><?php echo htmlspecialchars(BB_REKENINGHOUDER); ?></dd>
                <dt>Mededeling</dt><dd><?php echo htmlspecialchars($mededeling); ?></dd>
            </dl>
            <p class="betaal-qr-uitleg">Te betalen vóór de start van de huurperiode. Scan de QR-code met je bankapp, dan staat alles al ingevuld.</p>
        </div>
        <?php if ($epcPayload !== ''): ?>
        <div id="betaalQr" class="betaal-qr" data-epc="<?php echo htmlspecialchars($epcPayload); ?>" role="img" aria-label="QR-code om te betalen met je bankapp"></div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="note">
        Dit document is een vertrouwelijke factuur, alleen bestemd voor de opdrachtgever van bestelling #<?php echo (int)$order['id']; ?>.
        Vragen over deze factuur? Mail <?php echo htmlspecialchars(BB_PUBLIEK_EMAIL); ?> of stuur een WhatsApp-bericht.
    </div>

    <a class="terug" href="index.php#huren">&larr; Terug naar de shop</a>
</div>
<?php if ($epcPayload !== ''): ?>
<script src="js/vendor/qrcode-generator-1.4.4.min.js" defer></script>
<script src="js/factuur-qr.js?v=<?php echo filemtime(__DIR__ . '/js/factuur-qr.js'); ?>" defer></script>
<?php endif; ?>
</body>
</html>
