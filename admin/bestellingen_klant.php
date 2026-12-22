<?php
require_once 'auth_check.php';
require_once __DIR__ . '/../config.php';

// Klantenpersonalia met bestelgeschiedenis: uitsluitend een volledige admin mag hier in kijken
if (!IS_FULL_ADMIN) {
    die("Geen toegang: deze pagina is voorbehouden aan admins.");
}

try {
    $pdo = get_pdo();
} catch (\PDOException $e) {
    error_log('DB-verbinding mislukt: ' . $e->getMessage());
    die("De website is momenteel niet bereikbaar. Probeer het later opnieuw.");
}

$klantId = (int)($_GET['id'] ?? 0);
if (!$klantId) { die("Geen klantnummer opgegeven."); }

$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? AND rol = 'klant'");
$stmt->execute([$klantId]);
$klant = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$klant) { die("Klant niet gevonden."); }

$stmt = $pdo->prepare("SELECT * FROM orders WHERE klant_id = ? ORDER BY created_at DESC");
$stmt->execute([$klantId]);
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="nl-BE">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bestellingen van <?= htmlspecialchars($klant['naam']) ?></title>
    <link rel="stylesheet" href="admin.css">
</head>
<body>
<div class="container">
    <p><a href="dashboard.php">&larr; Terug naar dashboard</a></p>
    <h1>Bestellingen van <?= htmlspecialchars($klant['naam']) ?></h1>
    <p><?= htmlspecialchars($klant['email']) ?><?php if (!empty($klant['telefoon'])): ?> &middot; <?= htmlspecialchars($klant['telefoon']) ?><?php endif; ?></p>

    <table class="listtable">
        <thead>
            <tr>
                <th>ID</th>
                <th>Locatie</th>
                <th>Periode</th>
                <th>Totaal</th>
                <th>Besteld op</th>
                <th>Status</th>
                <th>Actie</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($orders)): ?>
            <tr><td colspan="7">Deze klant heeft nog geen bestellingen geplaatst.</td></tr>
            <?php endif; ?>
            <?php foreach ($orders as $order): ?>
            <tr>
                <td>#<?= (int)$order['id'] ?></td>
                <td><?= htmlspecialchars($order['locatienaam']) ?></td>
                <td><?= htmlspecialchars($order['startdatum']) ?> tot <?= htmlspecialchars($order['einddatum']) ?></td>
                <td>€<?= number_format((float)$order['totaalprijs'], 2, ',', '.') ?></td>
                <td><?= date('d-m-Y', strtotime($order['created_at'])) ?></td>
                <td>
                    <?php if (!empty($order['geannuleerd'])): ?>
                        <span class="status-geannuleerd">Geannuleerd</span>
                    <?php else: ?>
                        <?= !empty($order['verwerkt']) ? 'Verwerkt' : 'Te verwerken' ?> &middot;
                        <?= !empty($order['betaald']) ? 'Betaald' : 'Niet betaald' ?> &middot;
                        <?= !empty($order['gefactureerd']) ? 'Gefactureerd' : 'Nog niet gefactureerd' ?>
                    <?php endif; ?>
                </td>
                <td><a href="factuur.php?id=<?= (int)$order['id'] ?>" target="_blank" class="btn">Factuur</a></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
</body>
</html>
