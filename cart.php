<?php
// AJAX-endpoint voor de winkelwagen: toevoegen, aantal aanpassen, verwijderen, leegmaken.
require_once __DIR__ . '/config.php';
bb_session_start();

header('Content-Type: application/json; charset=utf-8');

function cart_respond($pdo, $klantId, $extra = []) {
    $items = cart_get_items($pdo, $klantId);
    $out = array_map(function ($item) {
        return [
            'product_id' => (int)$item['product_id'],
            'naam'       => $item['naam'],
            'prijs'      => (float)$item['prijs'],
            'aantal'     => (int)$item['aantal'],
            'voorraad'   => (int)$item['voorraad'],
            'role'       => (string)($item['role'] ?? ''),
            'subtotaal'  => (float)$item['prijs'] * (int)$item['aantal'],
        ];
    }, $items);

    $fromDate = date('Y-m-d');
    $toDate = date('Y-m-d', strtotime('+' . CART_AVAILABILITY_WINDOW_DAYS . ' days'));
    $unavailable = cart_unavailable_dates($pdo, $items, $fromDate, $toDate);

    echo json_encode(array_merge([
        'success'     => true,
        'items'       => $out,
        'count'       => cart_count($items),
        'total'       => cart_total($items),
        'unavailable' => $unavailable,
    ], $extra));
    exit;
}

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Log eerst in om de winkelwagen te gebruiken.']);
    exit;
}
$klantId = (int)$_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Methode niet toegestaan.']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = $_POST;
}

if (!csrf_verify($input['csrf_token'] ?? '')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Ongeldige of verlopen aanvraag. Herlaad de pagina.']);
    exit;
}

try {
    $pdo = get_pdo();
} catch (\PDOException $e) {
    error_log('DB-verbinding mislukt: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'De website is momenteel niet bereikbaar.']);
    exit;
}

// Sessie nog geldig? (account bestaat nog en het wachtwoord is niet gewijzigd)
if (bb_sessie_gebruiker($pdo) === null) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Je sessie is verlopen. Log opnieuw in.']);
    exit;
}

$action = $input['action'] ?? '';

try {

if ($action === 'add' || $action === 'update') {
    $productId = (int)($input['product_id'] ?? 0);
    $aantal = (int)($input['aantal'] ?? 0);

    $nietVerwijderd = bb_niet_verwijderd($pdo, 'products', 'p');
    $stmtStock = $pdo->prepare("
        SELECT p.id, COALESCE(SUM(s.aantal), 0) AS voorraad
        FROM products p
        LEFT JOIN product_stock s ON s.product_id = p.id
        WHERE p.id = ? AND $nietVerwijderd
        GROUP BY p.id
    ");
    $stmtStock->execute([$productId]);
    $product = $stmtStock->fetch();

    if (!$product) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Product niet gevonden.']);
        exit;
    }
    $voorraad = (int)$product['voorraad'];

    if ($action === 'add') {
        $stmtCurrent = $pdo->prepare("SELECT aantal FROM cart_items WHERE klant_id = ? AND product_id = ?");
        $stmtCurrent->execute([$klantId, $productId]);
        $huidig = (int)($stmtCurrent->fetchColumn() ?: 0);
        $nieuwAantal = $huidig + $aantal;
    } else {
        $nieuwAantal = $aantal;
    }

    $nieuwAantal = max(0, min($nieuwAantal, $voorraad));

    if ($nieuwAantal === 0) {
        cart_remove_item($pdo, $klantId, $productId);
    } else {
        $pdo->prepare("
            INSERT INTO cart_items (klant_id, product_id, aantal) VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE aantal = VALUES(aantal)
        ")->execute([$klantId, $productId, $nieuwAantal]);
    }

    cart_respond($pdo, $klantId);
} elseif ($action === 'remove') {
    $productId = (int)($input['product_id'] ?? 0);
    cart_remove_item($pdo, $klantId, $productId);

    cart_respond($pdo, $klantId);
} elseif ($action === 'clear') {
    cart_clear($pdo, $klantId);

    cart_respond($pdo, $klantId);
} elseif ($action === 'list') {
    cart_respond($pdo, $klantId);
} elseif ($action === 'check_discount') {
    // Kortingscode controleren: moet bestaan, actief zijn en vandaag geldig.
    // Rate-limit per account én per IP, zodat codes niet te raden zijn door te proberen.
    if (!bb_rate_limit($pdo, 'kortingscode_' . $klantId, 10, 900) || !bb_rate_limit($pdo, 'kortingscodeip_' . bb_client_ip(), 30, 900)) {
        http_response_code(429);
        echo json_encode(['success' => false, 'error' => 'Te veel pogingen. Probeer het over een kwartier opnieuw.']);
        exit;
    }
    $code = strtoupper(preg_replace('/\s+/', '', (string)($input['code'] ?? '')));
    $codeData = discount_zoek_geldige($pdo, $code);
    if (!$codeData) {
        echo json_encode(['success' => false, 'error' => 'Deze kortingscode bestaat niet of is niet (meer) geldig.']);
        exit;
    }
    echo json_encode([
        'success'  => true,
        'discount' => [
            'code'           => $codeData['code'],
            'korting_type'   => $codeData['korting_type'],
            'korting_waarde' => (float)$codeData['korting_waarde'],
        ],
    ]);
    exit;
} else {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Onbekende actie.']);
}

} catch (\PDOException $e) {
    error_log('Winkelwagen-actie mislukt: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'De winkelwagen is momenteel niet beschikbaar. Probeer het later opnieuw.']);
}
