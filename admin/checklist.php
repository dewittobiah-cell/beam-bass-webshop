<?php
// Paklijst/checklist per bestelling, om af te drukken of op gsm/tablet af te vinken.
// - checklist.php?id=12 -> checklist van één bestelling
// - checklist.php       -> alle lopende en komende bestellingen (één per blad)
// Enkel lezen: de vinkjes worden niet opgeslagen.
require_once 'auth_check.php';
require_once __DIR__ . '/../config.php';

$orderId = (int)($_GET['id'] ?? 0);
$items = [];

try {
    $pdo = get_pdo();

    $selectSql = "
        SELECT o.*, u.naam AS klant_naam, u.telefoon AS klant_telefoon
        FROM orders o
        LEFT JOIN users u ON u.id = o.klant_id
    ";
    if ($orderId > 0) {
        $stmt = $pdo->prepare($selectSql . " WHERE o.id = ?");
        $stmt->execute([$orderId]);
    } else {
        $stmt = $pdo->query($selectSql . " WHERE o.einddatum >= CURDATE() AND " . bb_order_actief($pdo, 'o')
            . " ORDER BY o.startdatum ASC, o.tijd_van ASC, o.id ASC");
    }
    $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!empty($orders)) {
        $ids = array_map(fn($o) => (int)$o['id'], $orders);
        $inSql = implode(',', array_fill(0, count($ids), '?'));
        // LEFT JOIN: een artikel mag nooit stil van de paklijst verdwijnen
        $stmtItems = $pdo->prepare("
            SELECT oi.order_id, oi.product_id, oi.aantal, p.naam
            FROM order_items oi
            LEFT JOIN products p ON p.id = oi.product_id
            WHERE oi.order_id IN ($inSql)
            ORDER BY p.naam ASC
        ");
        $stmtItems->execute($ids);
        foreach ($stmtItems->fetchAll(PDO::FETCH_ASSOC) as $rij) {
            $items[(int)$rij['order_id']][] = $rij;
        }
    }
} catch (\PDOException $e) {
    error_log('Checklist ophalen mislukt: ' . $e->getMessage());
    http_response_code(500);
    die("De checklist kan momenteel niet geladen worden. Probeer het later opnieuw.");
}

if ($orderId > 0 && empty($orders)) {
    http_response_code(404);
    die("Bestelling niet gevonden.");
}

$titel = $orderId > 0 ? 'Checklist bestelling #' . $orderId : 'Checklists komende bestellingen';
$controles = [
    'Vóór vertrek' => ['Alle toestellen getest', 'Kabels en toebehoren ingepakt', 'Adres en uur bevestigd met de klant'],
    'Na afloop'    => ['Alles geteld en terug ingeladen', 'Gecontroleerd op schade'],
];
?>
<!DOCTYPE html>
<html lang="nl-BE">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($titel) ?></title>
    <link rel="stylesheet" href="checklist.css?v=<?= filemtime(__DIR__ . '/checklist.css') ?>">
</head>
<body>
    <div class="no-print werkbalk">
        <a href="dashboard.php?section=bestellingen">&larr; Terug naar bestellingen</a>
        <button type="button" data-bb-action="print">Afdrukken / opslaan als PDF</button>
        <small>Vinkjes worden niet opgeslagen: ze verdwijnen als je de pagina herlaadt.</small>
    </div>

    <?php if (empty($orders)): ?>
        <p>Er zijn geen lopende of komende bestellingen.</p>
    <?php endif; ?>

    <?php foreach ($orders as $order): ?>
    <?php
    $oid = (int)$order['id'];
    $regels = $items[$oid] ?? [];
    $telefoon = (string)($order['klant_telefoon'] ?? '');
    $opmerkingen = trim((string)($order['opmerkingen'] ?? ''));
    ?>
    <article class="checklist">
        <h1>Checklist bestelling #<?= $oid ?></h1>
        <?php if (!empty($order['geannuleerd'])): ?>
            <p class="waarschuwing">Let op: deze bestelling is geannuleerd.</p>
        <?php endif; ?>

        <p>
            <strong>Klant:</strong> <?= htmlspecialchars($order['klant_naam'] ?? 'Onbekende klant') ?>
            <?php if ($telefoon !== ''): ?>
                &middot; <a href="tel:<?= htmlspecialchars(preg_replace('/[^0-9+]/', '', $telefoon)) ?>"><?= htmlspecialchars($telefoon) ?></a>
            <?php endif; ?><br>
            <strong>Locatie:</strong> <?= htmlspecialchars((string)$order['locatienaam']) ?>, <?= htmlspecialchars((string)$order['locatieadres']) ?><br>
            <strong>Van:</strong> <?= date('d-m-Y', strtotime($order['startdatum'])) ?> <?= htmlspecialchars(substr((string)($order['tijd_van'] ?? ''), 0, 5)) ?><br>
            <strong>Tot:</strong> <?= date('d-m-Y', strtotime($order['einddatum'])) ?> <?= htmlspecialchars(substr((string)($order['tijd_tot'] ?? ''), 0, 5)) ?><br>
            <strong>Betaald:</strong> <?= !empty($order['betaald']) ? 'Ja' : 'Nee' ?>
        </p>

        <table>
            <thead>
                <tr>
                    <th>Aantal</th>
                    <th>Artikel</th>
                    <th class="vink">Ingepakt</th>
                    <th class="vink">Geleverd</th>
                    <th class="vink">Terug</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($regels)): ?>
                    <tr><td colspan="5">Geen artikelen gevonden voor deze bestelling.</td></tr>
                <?php endif; ?>
                <?php foreach ($regels as $regel): ?>
                <?php $naam = $regel['naam'] ?? 'Onbekend product #' . (int)$regel['product_id']; ?>
                <tr>
                    <td><strong><?= (int)$regel['aantal'] ?>&times;</strong></td>
                    <td><?= htmlspecialchars($naam) ?></td>
                    <?php foreach (['ingepakt', 'geleverd', 'terug'] as $stap): ?>
                        <td class="vink"><input type="checkbox" autocomplete="off" aria-label="<?= htmlspecialchars($naam . ' ' . $stap) ?>"></td>
                    <?php endforeach; ?>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="controles">
            <?php foreach ($controles as $kop => $punten): ?>
            <div>
                <h2><?= htmlspecialchars($kop) ?></h2>
                <?php foreach ($punten as $punt): ?>
                    <label><input type="checkbox" autocomplete="off"> <?= htmlspecialchars($punt) ?></label>
                <?php endforeach; ?>
            </div>
            <?php endforeach; ?>
        </div>

        <?php if ($opmerkingen !== ''): ?>
            <h2>Opmerkingen van de klant</h2>
            <p><?= nl2br(htmlspecialchars($opmerkingen)) ?></p>
        <?php endif; ?>
    </article>
    <?php endforeach; ?>
<script src="../js/bb-events.js?v=<?= filemtime(__DIR__ . '/../js/bb-events.js') ?>" defer></script>
</body>
</html>
