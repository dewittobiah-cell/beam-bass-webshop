<?php
require_once 'auth_check.php';
require_once __DIR__ . '/../config.php';

try {
    $pdo = get_pdo();
} catch (\PDOException $e) {
    error_log('DB-verbinding mislukt: ' . $e->getMessage());
    die("De website is momenteel niet bereikbaar. Probeer het later opnieuw.");
}

$orderId = (int)($_GET['id'] ?? 0);

if ($orderId <= 0) { die("Geen bestelnummer opgegeven."); }

// 1. Haal order info op (incl. klantnaam via de gekoppelde gebruiker)
$stmt = $pdo->prepare("
    SELECT o.*, u.naam AS klant_naam
    FROM orders o
    LEFT JOIN users u ON o.klant_id = u.id
    WHERE o.id = ?
");
$stmt->execute([$orderId]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$order) { die("Bestelling niet gevonden."); }

// 2. Haal bijbehorende producten op met hun namen uit de products tabel
$stmtItems = $pdo->prepare("
    SELECT oi.*, p.naam 
    FROM order_items oi 
    JOIN products p ON oi.product_id = p.id 
    WHERE oi.order_id = ?
");
$stmtItems->execute([$orderId]);
$items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

// 3. Markeer als gefactureerd (enkel op expliciete bevestiging, niet bij elke pagina-load)
// Bij het markeren wordt ook de factuurdatum vastgelegd (kolom factuur_datum),
// zodat de datum op de factuur niet meer verandert bij elke weergave.
$heeftFactuurDatum = bb_kolom_bestaat($pdo, 'orders', 'factuur_datum');
if (isset($_POST['markeer_gefactureerd']) && csrf_verify($_POST['csrf_token'] ?? '')) {
    if ($heeftFactuurDatum) {
        $pdo->prepare("UPDATE orders SET gefactureerd = 1, factuur_datum = COALESCE(factuur_datum, CURDATE()) WHERE id = ?")->execute([$orderId]);
        $order['factuur_datum'] = $order['factuur_datum'] ?? date('Y-m-d');
    } else {
        $pdo->prepare("UPDATE orders SET gefactureerd = 1 WHERE id = ?")->execute([$orderId]);
    }
    $order['gefactureerd'] = 1;
}

// Vaste factuurdatum: de vastgelegde factuurdatum, anders de besteldatum
// (nooit meer date() van vandaag). Het jaartal in het factuurnummer volgt die datum.
$factuurTs = bb_factuur_ts($order);
$factuurNummer = bb_factuurnummer($order);
?>

<!DOCTYPE html>
<html lang="nl-BE">
<head>
    <meta charset="UTF-8">
    <title>Factuur <?= htmlspecialchars($factuurNummer) ?></title>
    <link rel="stylesheet" href="factuur.css?v=<?php echo filemtime(__DIR__ . '/factuur.css'); ?>">
</head>
<body>
    <div class="no-print">
        <button type="button" data-bb-action="print">Factuur afdrukken / opslaan als PDF</button>
        <?php if ((int)$order['gefactureerd'] === 1): ?>
            <span class="status-gefactureerd">✓ Gefactureerd</span>
        <?php else: ?>
            <form method="POST" class="inline-form">
                <?php echo csrf_field(); ?>
                <button type="submit" name="markeer_gefactureerd">Markeer als gefactureerd</button>
            </form>
        <?php endif; ?>
        <?php if (!empty($order['geannuleerd'])): ?>
            <p class="waarschuwing-geannuleerd">Let op: deze bestelling is geannuleerd.</p>
        <?php endif; ?>
        <hr>
    </div>

    <div class="invoice-box">
        <div class="header">
            <div>
                <h2>Beam & Bass</h2>
                <p>Uw Licht & Geluid partner</p>
                <p><?= htmlspecialchars(BB_ADRES) ?><br>Ondernemingsnummer <?= htmlspecialchars(BB_ONDERNEMINGSNUMMER) ?><br>Btw <?= htmlspecialchars(BB_BTW_NUMMER) ?></p>
            </div>
            <div class="rechts">
                <h1>FACTUUR</h1>
                <p>Factuurnummer: <?= htmlspecialchars($factuurNummer) ?></p>
                <p>Factuurdatum: <?= date('d-m-Y', $factuurTs) ?></p>
            </div>
        </div>

        <div class="klant-info">
            <strong>Factuur voor:</strong><br>
            <?= htmlspecialchars($order['klant_naam'] ?? 'Onbekende klant') ?><br>
            Locatie: <?= htmlspecialchars($order['locatienaam']) ?>, <?= htmlspecialchars($order['locatieadres']) ?>
        </div>

        <table>
            <thead>
                <tr>
                    <th>Omschrijving</th>
                    <th>Aantal</th>
                    <th>Prijs p.s.</th>
                    <th>Subtotaal</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $item): ?>
                <tr>
                    <td><?= htmlspecialchars($item['naam']) ?></td>
                    <td><?= (int)$item['aantal'] ?></td>
                    <td>€<?= number_format((float)$item['prijs_per_stuk'], 2, ',', '.') ?></td>
                    <td>€<?= number_format((int)$item['aantal'] * (float)$item['prijs_per_stuk'], 2, ',', '.') ?></td>
                </tr>
                <?php endforeach; ?>
                <?php foreach (bb_factuur_regels($order, $items) as [$tekst, $bedrag]): ?>
                <tr>
                    <td colspan="3"><?= htmlspecialchars($tekst) ?></td>
                    <td>€<?= number_format($bedrag, 2, ',', '.') ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <p class="total">Totaal te betalen (incl. btw): €<?= number_format((float)$order['totaalprijs'], 2, ',', '.') ?></p>
        
        <div class="footer-note">
            <p>Huurperiode: <?= htmlspecialchars((string)$order['startdatum']) ?> tot <?= htmlspecialchars((string)$order['einddatum']) ?></p>
            <p>Bedankt voor uw vertrouwen in Beam & Bass!</p>
        </div>
    </div>
<script src="../js/bb-events.js" defer></script>
</body>
</html>