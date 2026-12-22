<?php
// ============================================================================
// BEHEERDASHBOARD — logica (POST-acties + data ophalen). De HTML van elke
// sectie staat in admin/sections/*.php en wordt onderaan ge-include.
//
// ROLLEN (gecontroleerd in auth_check.php):
//   'admin'      -> volledige rechten (ook producten, pakketten, klanten, kortingscodes, nieuwsbrief)
//   'medewerker' -> overzicht, bestellingen, wachtlijst, blokkeringen, foto's, reviews
//
// GEEN DELETE: de databasegebruiker heeft geen DELETE-rechten. "Verwijderen"
// zet overal een vlag (kolom verwijderd / aantal = 0 / anonimiseren).
// Zie sql/soft_delete_annulatie_migratie.sql.
// ============================================================================
require_once __DIR__ . '/auth_check.php';
define('BB_DASHBOARD', true);

$adminRol = $_SESSION['user_rol'];
$isVolledigeAdmin = ($adminRol === 'admin');

try {
    $pdo = get_pdo();
} catch (\PDOException $e) {
    error_log('DB-verbinding mislukt: ' . $e->getMessage());
    die("De website is momenteel niet bereikbaar. Probeer het later opnieuw.");
}

// Kleine helpers voor meldingen (altijd ge-escapet)
function admin_ok($tekst) { return "<p class='msg msg-ok'>" . htmlspecialchars($tekst) . "</p>"; }
function admin_fout($tekst) { return "<p class='msg msg-fout'>" . htmlspecialchars($tekst) . "</p>"; }
function admin_let_op($tekst) { return "<p class='msg msg-waarschuwing'>" . htmlspecialchars($tekst) . "</p>"; }

// Redirect naar dezelfde sectie (PRG: herladen verstuurt het formulier niet opnieuw)
function admin_redirect($section, array $extra = []) {
    $params = array_merge(['section' => $section], $extra);
    header('Location: dashboard.php?' . http_build_query($params) . '#' . $section);
    exit;
}

// Melding uit de URL (na een redirect) — alleen vaste codes, nooit vrije tekst
$flashTeksten = [
    'product_verwijderd'   => ['ok', 'Product verwijderd. Het staat niet meer in de shop, maar oude bestellingen en facturen blijven intact.'],
    'product_hersteld'     => ['ok', 'Product teruggezet in de shop.'],
    'migratie_nodig'       => ['fout', 'Deze actie vraagt een database-aanpassing: voer eerst sql/soft_delete_annulatie_migratie.sql uit.'],
    'order_geannuleerd'    => ['ok', 'Bestelling geannuleerd, zonder mail naar de klant. De producten zijn weer vrij in die periode.'],
    'order_geannuleerd_mail' => ['ok', 'Bestelling geannuleerd. De klant kreeg een mail en de producten zijn weer vrij in die periode.'],
    'order_hersteld'       => ['ok', 'Annulatie ongedaan gemaakt.'],
    'order_status'         => ['ok', 'Status bijgewerkt.'],
    'wachtlijst_verstuurd' => ['ok', 'Wachtlijst verwittigd.'],
    'wachtlijst_afgehandeld' => ['ok', 'Inschrijving als afgehandeld gemarkeerd.'],
    'pakket_verwijderd'    => ['ok', 'Pakket verwijderd.'],
    'korting_toegevoegd'   => ['ok', 'Kortingscode toegevoegd.'],
    'korting_verwijderd'   => ['ok', 'Kortingscode verwijderd.'],
    'korting_bestaat'      => ['fout', 'Deze kortingscode bestaat al.'],
    'korting_ongeldig'     => ['fout', 'Controleer de kortingscode: code (max. 50 tekens), korting groter dan 0 (max. 100%) en een geldige periode.'],
    'korting_db'           => ['fout', 'Kortingscode opslaan mislukt. Voer eerst het SQL-migratiescript uit (tabel discount_codes).'],
    'nieuwsbrief_verstuurd' => ['ok', 'Nieuwsbrief verstuurd.'],
    'review_verwijderd'    => ['ok', 'Review verwijderd.'],
    'faq_opgeslagen'       => ['ok', 'FAQ-vraag opgeslagen.'],
    'faq_verwijderd'       => ['ok', 'FAQ-vraag verwijderd.'],
    'faq_leeg'             => ['fout', 'De vraag mag niet leeg zijn.'],
];
$flash = '';
$flashCode = (string)($_GET['melding'] ?? '');
if (isset($flashTeksten[$flashCode])) {
    [$flashSoort, $flashTekst] = $flashTeksten[$flashCode];
    $flash = $flashSoort === 'ok' ? admin_ok($flashTekst) : admin_fout($flashTekst);
}
// Extra info bij een melding (bv. aantal verstuurde mails) — enkel een getal
$flashAantal = isset($_GET['aantal']) ? (int)$_GET['aantal'] : null;
if ($flashCode === 'wachtlijst_verstuurd' && $flashAantal !== null) {
    $flash = admin_ok("Wachtlijst verwittigd: $flashAantal mail(s) verstuurd.");
}

if ($flashCode === 'nieuwsbrief_verstuurd' && $flashAantal !== null) {
    $flashMislukt = (int)($_GET['mislukt'] ?? 0);
    $flash = admin_ok("Nieuwsbrief verzonden naar $flashAantal inschrijver(s)" . ($flashMislukt > 0 ? " ($flashMislukt mislukt)" : '') . '.');
}

$message = "";
$csrfValid = true;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfValid = csrf_verify($_POST['csrf_token'] ?? '');
    if (!$csrfValid) {
        $message = admin_fout('Ongeldige of verlopen aanvraag. Herlaad de pagina en probeer opnieuw.');
    }
}

$heeftProductVerwijderd = bb_kolom_bestaat($pdo, 'products', 'verwijderd');
$heeftGeannuleerd = bb_kolom_bestaat($pdo, 'orders', 'geannuleerd');

// ============================================================================
// PRODUCTFOTO'S
// ============================================================================
// Slaat een geüploade productfoto op (verkleind tot max. 1200 px + .webp-kopie)
// en geeft de bestandsnaam terug (of null bij geen/ongeldige upload)
function admin_handle_product_foto_upload($fileInput, &$errMsg) {
    $errMsg = '';
    if (!is_array($fileInput) || ($fileInput['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null; // geen nieuwe foto gekozen
    }
    if ($fileInput['error'] !== UPLOAD_ERR_OK) {
        $errMsg = "Productfoto uploaden mislukt (foutcode " . $fileInput['error'] . "). ";
        return null;
    }
    $uploadDir = __DIR__ . '/../image/products/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0775, true);
    }
    $ext = strtolower(pathinfo($fileInput['name'], PATHINFO_EXTENSION));
    $allow = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    if (!in_array($ext, $allow, true)) {
        $errMsg = "Productfoto: alleen JPG, JPEG, PNG, GIF of WEBP toegestaan. ";
        return null;
    }
    // Ook echt afbeeldingsdata (MIME) en maximale grootte checken
    $maxBytes = 8 * 1024 * 1024;
    $imgInfo = @getimagesize($fileInput['tmp_name']);
    $allowMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    if ($imgInfo === false || !in_array($imgInfo['mime'], $allowMimes, true) || $fileInput['size'] <= 0 || $fileInput['size'] > $maxBytes) {
        $errMsg = "Productfoto: alleen geldige afbeeldingen t/m 8 MB. ";
        return null;
    }
    $safeBase = preg_replace('/[^A-Za-z0-9_-]/', '_', pathinfo($fileInput['name'], PATHINFO_FILENAME));
    $fileName = time() . '_' . ($safeBase !== '' ? $safeBase : 'product') . '.' . $ext;
    if (!move_uploaded_file($fileInput['tmp_name'], $uploadDir . $fileName)) {
        $errMsg = "Kon de productfoto niet opslaan in image/products. ";
        return null;
    }
    // Grote foto's verkleinen en een lichte .webp-variant aanmaken
    bb_verklein_afbeelding($uploadDir . $fileName, 1200);
    bb_convert_to_webp($uploadDir . $fileName);
    return $fileName;
}

// Oude productfoto (en .webp-kopie) opruimen als geen ander product ze nog gebruikt
function admin_ruim_oude_foto_op(PDO $pdo, $oudeFoto, int $productId) {
    $oudeFoto = basename((string)$oudeFoto);
    if ($oudeFoto === '' || $oudeFoto === '.' || $oudeFoto === '..') {
        return;
    }
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM products WHERE foto = ? AND id <> ?");
    $stmt->execute([$oudeFoto, $productId]);
    if ((int)$stmt->fetchColumn() > 0) {
        return;
    }
    $map = __DIR__ . '/../image/products/';
    foreach ([$oudeFoto, bb_webp_sibling_pad($oudeFoto)] as $bestand) {
        if ($bestand !== null && is_file($map . $bestand)) {
            @unlink($map . $bestand);
        }
    }
}

// Productcategorieën (id => naam)
$productTypes = $pdo->query("SELECT id, type_naam FROM product_types ORDER BY type_volgorde, type_naam")->fetchAll(PDO::FETCH_KEY_PAIR);

// Valideert de productvelden uit het formulier; geeft [data, foutmelding] terug
function admin_valideer_product(array $post, array $types) {
    $naam = bb_kort_in($post['naam'] ?? '', 150);
    $prijsRaw = str_replace(',', '.', trim((string)($post['prijs'] ?? '')));
    $stockRaw = trim((string)($post['stock'] ?? ''));
    $rol = (string)($post['visual_role'] ?? '');
    if ($naam === '') {
        return [null, 'Vul een productnaam in.'];
    }
    if (!is_numeric($prijsRaw) || (float)$prijsRaw < 0 || (float)$prijsRaw > 100000) {
        return [null, 'Vul een geldige prijs in (0 of meer).'];
    }
    if ($stockRaw === '' || !preg_match('/^\d+$/', $stockRaw) || (int)$stockRaw > 100000) {
        return [null, 'Vul een geldige voorraad in (een geheel getal, 0 of meer).'];
    }
    $typeId = (int)($post['type_id'] ?? 0);
    if (!isset($types[$typeId])) {
        return [null, 'Kies een categorie.'];
    }
    if ($rol !== '' && !array_key_exists($rol, BB_VISUAL_ROLES)) {
        return [null, 'Ongeldige visualisatierol.'];
    }
    return [[
        'type_id'      => $typeId,
        'naam'         => $naam,
        'beschrijving' => bb_kort_in($post['beschrijving'] ?? '', 5000),
        'prijs'        => round((float)$prijsRaw, 2),
        'stock'        => (int)$stockRaw,
        'visual_role'  => $rol !== '' ? $rol : null,
        'weergeven'    => isset($post['weergeven']) ? 1 : 0,
    ], ''];
}

// Huidige voorraad van een product (som van alle voorraadmutaties)
function admin_voorraad(PDO $pdo, int $productId) {
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(aantal), 0) FROM product_stock WHERE product_id = ?");
    $stmt->execute([$productId]);
    return (int)$stmt->fetchColumn();
}

// 1. PRODUCT TOEVOEGEN (enkel admin)
if ($isVolledigeAdmin && isset($_POST['add_product']) && $csrfValid) {
    [$prod, $fout] = admin_valideer_product($_POST, $productTypes);
    if ($prod === null) {
        $message = admin_fout($fout);
    } else {
        $fotoErr = '';
        $fotoFileName = admin_handle_product_foto_upload($_FILES['product_foto'] ?? null, $fotoErr);
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("INSERT INTO products (type_id, naam, prijs, beschrijving, visual_role, foto, favoriet, weergeven) VALUES (?, ?, ?, ?, ?, ?, 0, ?)");
            $stmt->execute([$prod['type_id'], $prod['naam'], $prod['prijs'], $prod['beschrijving'], $prod['visual_role'], $fotoFileName ?? '', $prod['weergeven']]);
            $newProductId = (int)$pdo->lastInsertId();
            if ($prod['stock'] > 0) {
                $pdo->prepare("INSERT INTO product_stock (product_id, aantal, reden) VALUES (?, ?, 'aankoop')")
                    ->execute([$newProductId, $prod['stock']]);
            }
            $pdo->commit();
            $message = admin_ok('Product toegevoegd!') . ($fotoErr !== '' ? admin_fout($fotoErr) : '');
        } catch (\PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Product toevoegen mislukt: ' . $e->getMessage());
            $message = admin_fout('Product toevoegen mislukt (databasefout, zie de serverlog).');
        }
    }
}

// 2. PRODUCT VERWIJDEREN (enkel admin) — soft-delete: oude facturen en
// bestellingen blijven hun productregels houden.
if ($isVolledigeAdmin && isset($_POST['delete_product']) && $csrfValid) {
    if (!$heeftProductVerwijderd) {
        admin_redirect('products', ['melding' => 'migratie_nodig']);
    }
    $pdo->prepare("UPDATE products SET verwijderd = 1 WHERE id = ?")->execute([(int)$_POST['delete_product']]);
    admin_redirect('products', ['melding' => 'product_verwijderd']);
}
if ($isVolledigeAdmin && isset($_POST['restore_product']) && $csrfValid && $heeftProductVerwijderd) {
    $pdo->prepare("UPDATE products SET verwijderd = 0 WHERE id = ?")->execute([(int)$_POST['restore_product']]);
    admin_redirect('products', ['melding' => 'product_hersteld']);
}

// 3. PRODUCT UPDATEN (naam/beschrijving/prijs/rol/foto + voorraad corrigeren) (enkel admin)
if ($isVolledigeAdmin && isset($_POST['update_product']) && $csrfValid) {
    $productId = (int)($_POST['id'] ?? 0);
    [$prod, $fout] = admin_valideer_product($_POST, $productTypes);
    if ($productId <= 0 || $prod === null) {
        $message = admin_fout($fout !== '' ? $fout : 'Onbekend product.');
    } else {
        $fotoErr = '';
        $fotoFileName = admin_handle_product_foto_upload($_FILES['product_foto'] ?? null, $fotoErr);
        try {
            $stmtOud = $pdo->prepare("SELECT foto FROM products WHERE id = ?");
            $stmtOud->execute([$productId]);
            $oudeFoto = (string)$stmtOud->fetchColumn();

            $pdo->beginTransaction();
            if ($fotoFileName !== null) {
                $pdo->prepare("UPDATE products SET type_id = ?, naam = ?, beschrijving = ?, prijs = ?, visual_role = ?, foto = ?, weergeven = ? WHERE id = ?")
                    ->execute([$prod['type_id'], $prod['naam'], $prod['beschrijving'], $prod['prijs'], $prod['visual_role'], $fotoFileName, $prod['weergeven'], $productId]);
            } else {
                $pdo->prepare("UPDATE products SET type_id = ?, naam = ?, beschrijving = ?, prijs = ?, visual_role = ?, weergeven = ? WHERE id = ?")
                    ->execute([$prod['type_id'], $prod['naam'], $prod['beschrijving'], $prod['prijs'], $prod['visual_role'], $prod['weergeven'], $productId]);
            }
            $currentStock = admin_voorraad($pdo, $productId);
            $delta = $prod['stock'] - $currentStock;
            if ($delta !== 0) {
                $pdo->prepare("INSERT INTO product_stock (product_id, aantal, reden) VALUES (?, ?, 'correctie')")
                    ->execute([$productId, $delta]);
            }
            $pdo->commit();

            if ($fotoFileName !== null && $oudeFoto !== '' && $oudeFoto !== $fotoFileName) {
                admin_ruim_oude_foto_op($pdo, $oudeFoto, $productId);
            }
            $message = admin_ok("Product #$productId bijgewerkt!") . ($fotoErr !== '' ? admin_fout($fotoErr) : '');

            // Terug op voorraad? Dan de wachtlijst verwittigen
            if ($currentStock <= 0 && $prod['stock'] > 0) {
                $aantalMails = bb_waitlist_verwittig($pdo, $productId);
                if ($aantalMails > 0) {
                    $message .= admin_ok("$aantalMails klant(en) op de wachtlijst kregen een mail dat dit product terug beschikbaar is.");
                }
            }
        } catch (\PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Product bijwerken mislukt: ' . $e->getMessage());
            $message = admin_fout('Product bijwerken mislukt (databasefout, zie de serverlog).');
        }
    }
}

// ============================================================================
// 4. BESTELLINGEN (admin én medewerker)
// ============================================================================
// Haalt één bestelling op met de gegevens van de klant
function admin_order_met_klant(PDO $pdo, int $orderId) {
    $stmt = $pdo->prepare("SELECT o.*, u.naam AS klant_naam, u.email AS klant_email FROM orders o LEFT JOIN users u ON u.id = o.klant_id WHERE o.id = ?");
    $stmt->execute([$orderId]);
    return $stmt->fetch() ?: null;
}

// Mail naar de klant bij een statuswijziging (verwerkt / betaald / geannuleerd)
// Geeft terug of de mail verstuurd is
function admin_mail_status(array $order, string $soort): bool {
    $email = (string)($order['klant_email'] ?? '');
    if ($email === '' || substr($email, -strlen('@verwijderd.invalid')) === '@verwijderd.invalid') {
        return false;
    }
    $nr = (int)$order['id'];
    $periode = date('d-m-Y', strtotime($order['startdatum'])) . ' tot ' . date('d-m-Y', strtotime($order['einddatum']));
    $teksten = [
        'verwerkt'    => ["Je bestelling #$nr is bevestigd", "Goed nieuws: we hebben je bestelling #$nr verwerkt en ingepland voor $periode.\nWe nemen contact met je op om de levering en opbouw af te spreken."],
        'betaald'     => ["Betaling ontvangen voor bestelling #$nr", "We hebben je betaling voor bestelling #$nr goed ontvangen. Bedankt!\nHuurperiode: $periode."],
        'geannuleerd' => ["Je bestelling #$nr is geannuleerd", "Je bestelling #$nr voor de periode $periode werd geannuleerd.\nHeb je hier vragen over? Antwoord gerust op deze mail of contacteer ons via " . BB_PUBLIEK_EMAIL . "."],
    ];
    if (!isset($teksten[$soort])) {
        return false;
    }
    [$onderwerp, $kern] = $teksten[$soort];
    $body = "Beste " . ($order['klant_naam'] ?? 'klant') . ",\n\n" . $kern . "\n\nJe bestellingen bekijk je altijd via " . BB_BASE_URL . "index.php (Profiel > Mijn reservaties).\n\nMet vriendelijke groet,\nBeam & Bass";
    if (!bb_mail($email, $onderwerp . ' - Beam & Bass', $body, BB_PUBLIEK_EMAIL)) {
        error_log("Statusmail ($soort) mislukt voor bestelling #$nr");
        return false;
    }
    return true;
}

// 4a. "Verwerkt" / "Betaald" aan- of uitvinken (+ mail naar de klant bij aanvinken)
if (isset($_POST['update_order_status']) && $csrfValid) {
    $orderId = (int)($_POST['order_id'] ?? 0);
    $verwerkt = isset($_POST['verwerkt']) ? 1 : 0;
    $betaald = isset($_POST['betaald']) ? 1 : 0;
    $oud = admin_order_met_klant($pdo, $orderId);
    if ($oud) {
        $pdo->prepare("UPDATE orders SET verwerkt = ?, betaald = ? WHERE id = ?")
            ->execute([$verwerkt, $betaald, $orderId]);
        if (!(int)$oud['verwerkt'] && $verwerkt) {
            admin_mail_status($oud, 'verwerkt');
        }
        if (!(int)$oud['betaald'] && $betaald) {
            admin_mail_status($oud, 'betaald');
        }
    }
    $terug = array_intersect_key($_GET, array_flip(['f_naam', 'f_datum', 'f_huur', 'f_verwerkt', 'f_betaald', 'f_status', 'f_sort', 'per_page', 'page']));
    admin_redirect('bestellingen', $terug + ['melding' => 'order_status']);
}

// 4b. Bestelling annuleren / annulatie ongedaan maken
if ((isset($_POST['cancel_order']) || isset($_POST['herstel_order'])) && $csrfValid) {
    if (!$heeftGeannuleerd) {
        admin_redirect('bestellingen', ['melding' => 'migratie_nodig']);
    }
    $orderId = (int)($_POST['cancel_order'] ?? $_POST['herstel_order']);
    $annuleren = isset($_POST['cancel_order']);
    $gemaild = false;
    $oud = admin_order_met_klant($pdo, $orderId);
    if ($oud) {
        $pdo->prepare("UPDATE orders SET geannuleerd = ? WHERE id = ?")->execute([$annuleren ? 1 : 0, $orderId]);
        if ($annuleren && !(int)$oud['geannuleerd'] && isset($_POST['mail_klant'])) {
            $gemaild = admin_mail_status($oud, 'geannuleerd');
        }
    }
    admin_redirect('bestellingen', ['melding' => $annuleren ? ($gemaild ? 'order_geannuleerd_mail' : 'order_geannuleerd') : 'order_hersteld', 'f_status' => $annuleren ? 'geannuleerd' : 'open']);
}

// ============================================================================
// 5. BLOKKERINGEN: artikel manueel niet huurbaar maken (admin én medewerker)
// (wordt afgedwongen in cart_unavailable_dates() in config.php)
// ============================================================================
$blockMessage = "";
if (isset($_POST['add_block']) && $csrfValid) {
    $blockProductId = (int)($_POST['product_id'] ?? 0);
    $blockStart = $_POST['startdatum'] ?? '';
    $blockEnd = $_POST['einddatum'] ?? '';
    $blockReden = bb_kort_in($_POST['reden'] ?? '', 255);
    $startObj = DateTime::createFromFormat('!Y-m-d', $blockStart);
    $endObj = DateTime::createFromFormat('!Y-m-d', $blockEnd);

    $stmtExists = $pdo->prepare("SELECT naam FROM products WHERE id = ?");
    $stmtExists->execute([$blockProductId]);
    $blockProductNaam = $stmtExists->fetchColumn();

    if ($blockProductNaam === false) {
        $blockMessage = admin_fout('Kies een geldig artikel.');
    } elseif (!$startObj || !$endObj || $startObj->format('Y-m-d') !== $blockStart || $endObj->format('Y-m-d') !== $blockEnd) {
        $blockMessage = admin_fout('Vul een geldige start- en einddatum in.');
    } elseif ($blockStart > $blockEnd) {
        $blockMessage = admin_fout('De einddatum moet op of na de startdatum liggen.');
    } else {
        $pdo->prepare("INSERT INTO product_blocks (product_id, startdatum, einddatum, reden) VALUES (?, ?, ?, ?)")
            ->execute([$blockProductId, $blockStart, $blockEnd, $blockReden !== '' ? $blockReden : null]);

        $blockMessage = admin_ok("Blokkering toegevoegd: $blockProductNaam van " . $startObj->format('d-m-Y') . " tot en met " . $endObj->format('d-m-Y') . ".");

        // Een blokkering annuleert geen bestaande bestellingen: waarschuw als die er zijn
        $stmtOverlap = $pdo->prepare("
            SELECT DISTINCT o.id
            FROM orders o
            JOIN order_items oi ON oi.order_id = o.id
            WHERE oi.product_id = ? AND o.einddatum >= ? AND o.startdatum <= ? AND " . bb_order_actief($pdo, 'o') . "
            ORDER BY o.id
        ");
        $stmtOverlap->execute([$blockProductId, $blockStart, $blockEnd]);
        $overlapIds = $stmtOverlap->fetchAll(PDO::FETCH_COLUMN);
        if (!empty($overlapIds)) {
            $blockMessage .= admin_let_op('Let op: deze bestellingen bevatten dit artikel in (een deel van) die periode en worden niet automatisch geannuleerd: #'
                . implode(', #', array_map('intval', $overlapIds)) . '.');
        }
    }
}

if (isset($_POST['delete_block']) && $csrfValid) {
    $blockId = (int)$_POST['delete_block'];
    if (bb_kolom_bestaat($pdo, 'product_blocks', 'verwijderd')) {
        $pdo->prepare("UPDATE product_blocks SET verwijderd = 1 WHERE id = ?")->execute([$blockId]);
    } else {
        // Zonder kolom verwijderd: de periode onmogelijk maken (einde vóór begin),
        // dan valt de blokkering buiten elke beschikbaarheidscontrole.
        $pdo->prepare("UPDATE product_blocks SET einddatum = DATE_SUB(startdatum, INTERVAL 1 DAY) WHERE id = ?")->execute([$blockId]);
    }
    $blockMessage = admin_ok('Blokkering verwijderd.');
}

// ============================================================================
// 6. REVIEWS BEHEREN (admin én medewerker)
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['review_action']) && $csrfValid) {
    $revId = (int)($_POST['review_id'] ?? 0);
    if ($_POST['review_action'] === 'approve' && $revId > 0) {
        $pdo->prepare("UPDATE reviews SET goedgekeurd = 1 WHERE id = ?")->execute([$revId]);
        admin_redirect('reviews');
    } elseif ($_POST['review_action'] === 'delete' && $revId > 0) {
        if (bb_kolom_bestaat($pdo, 'reviews', 'verwijderd')) {
            $pdo->prepare("UPDATE reviews SET verwijderd = 1, goedgekeurd = 0 WHERE id = ?")->execute([$revId]);
        } else {
            $pdo->prepare("UPDATE reviews SET goedgekeurd = 0 WHERE id = ?")->execute([$revId]);
        }
        admin_redirect('reviews', ['melding' => 'review_verwijderd']);
    }
    admin_redirect('reviews');
}
$allReviews = $pdo->query("SELECT * FROM reviews WHERE " . bb_niet_verwijderd($pdo, 'reviews') . " ORDER BY goedgekeurd ASC, created_at DESC")->fetchAll();

// ============================================================================
// 6a. FAQ: VRAGEN VAN BEZOEKERS BEANTWOORDEN (admin én medewerker)
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['faq_action']) && $csrfValid) {
    $faqId = (int)($_POST['faq_id'] ?? 0);
    if ($_POST['faq_action'] === 'opslaan' && $faqId > 0) {
        $faqVraag = bb_kort_in($_POST['faq_vraag'] ?? '', 500);
        $faqAntwoord = bb_kort_in($_POST['faq_antwoord'] ?? '', 3000);
        if ($faqVraag === '') {
            admin_redirect('faq', ['melding' => 'faq_leeg']);
        }
        // Zonder antwoord kan een vraag nooit op de website staan
        $faqZichtbaar = ($faqAntwoord !== '' && ($_POST['faq_zichtbaar'] ?? '0') === '1') ? 1 : 0;
        $pdo->prepare("UPDATE faq_vragen SET vraag = ?, antwoord = ?, zichtbaar = ?,
                beantwoord_op = IF(? = '', NULL, COALESCE(beantwoord_op, NOW())) WHERE id = ?")
            ->execute([$faqVraag, $faqAntwoord !== '' ? $faqAntwoord : null, $faqZichtbaar, $faqAntwoord, $faqId]);
        admin_redirect('faq', ['melding' => 'faq_opgeslagen']);
    } elseif ($_POST['faq_action'] === 'delete' && $faqId > 0) {
        $pdo->prepare("UPDATE faq_vragen SET verwijderd = 1, zichtbaar = 0 WHERE id = ?")->execute([$faqId]);
        admin_redirect('faq', ['melding' => 'faq_verwijderd']);
    }
    admin_redirect('faq');
}
$allFaqVragen = null; // null = tabel bestaat nog niet
try {
    $allFaqVragen = $pdo->query("SELECT * FROM faq_vragen WHERE verwijderd = 0 ORDER BY (antwoord IS NULL OR antwoord = '') DESC, aangemaakt_op DESC")->fetchAll();
} catch (\PDOException $e) {
    error_log('FAQ-vragen ophalen mislukt: ' . $e->getMessage());
}
$faqOnbeantwoord = 0;
foreach ($allFaqVragen ?? [] as $faqRij) {
    if ((string)$faqRij['antwoord'] === '') $faqOnbeantwoord++;
}

// ============================================================================
// 6b. NIEUWSBRIEF BEHEREN (enkel volledige admin)
// ============================================================================
$nieuwsbriefMessage = "";
$nieuwsbriefVerzonden = 0;
$nieuwsbriefFout = 0;

if ($isVolledigeAdmin && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_newsletter']) && $csrfValid) {
    $nlOnderwerp = bb_kort_in($_POST['nl_onderwerp'] ?? '', 200);
    $nlBericht = trim($_POST['nl_bericht'] ?? '');
    if ($nlOnderwerp === '' || $nlBericht === '') {
        $nieuwsbriefMessage = admin_fout('Vul zowel een onderwerp als een bericht in.');
    } else {
        try {
            // Alleen bevestigde (double opt-in) en actieve inschrijvers; elke mail
            // krijgt een persoonlijke uitschrijflink (GDPR) + List-Unsubscribe-header
            $nlOptin = bb_kolom_bestaat($pdo, 'newsletter_subscribers', 'bevestigd') && bb_kolom_bestaat($pdo, 'newsletter_subscribers', 'token');
            $stmtSubs = $pdo->query("SELECT id, email" . ($nlOptin ? ", token" : "") . " FROM newsletter_subscribers WHERE actief = 1"
                . ($nlOptin ? " AND bevestigd = 1" : "") . " AND " . bb_niet_verwijderd($pdo, 'newsletter_subscribers'));
            $subscribers = $stmtSubs->fetchAll();
            $totaal = count($subscribers);
            $stmtToken = $pdo->prepare("UPDATE newsletter_subscribers SET token = ? WHERE id = ? AND token IS NULL");
            if ($totaal === 0) {
                $nieuwsbriefMessage = admin_let_op('Er zijn geen actieve inschrijvers om naar te versturen.');
            } else {
                foreach ($subscribers as $sub) {
                    $subEmail = $sub['email'];
                    $extraHeaders = [];
                    $uitschrijfTekst = "";
                    if ($nlOptin) {
                        $subToken = (string)($sub['token'] ?? '');
                        if ($subToken === '') {
                            // Oudere inschrijvers hebben nog geen token: nu aanmaken
                            $subToken = bb_token();
                            $stmtToken->execute([$subToken, (int)$sub['id']]);
                        }
                        $uitschrijfLink = BB_BASE_URL . 'index.php?nieuwsbrief=uit&t=' . $subToken;
                        $uitschrijfTekst = "\n\n--\nGeen nieuwsbrief meer ontvangen? Schrijf je uit: " . $uitschrijfLink;
                        $extraHeaders['List-Unsubscribe'] = '<' . $uitschrijfLink . '>';
                    }
                    $body = "Beste inschrijver,\n\n" . $nlBericht . "\n\nMet vriendelijke groet,\nBeam & Bass\n" . BB_BASE_URL . $uitschrijfTekst;
                    if (bb_mail($subEmail, $nlOnderwerp, $body, null, $extraHeaders)) {
                        $nieuwsbriefVerzonden++;
                    } else {
                        $nieuwsbriefFout++;
                        error_log('Nieuwsbrief mislukt voor ' . $subEmail);
                    }
                }
                admin_redirect('nieuwsbrief', ['melding' => 'nieuwsbrief_verstuurd', 'aantal' => $nieuwsbriefVerzonden, 'mislukt' => $nieuwsbriefFout]);
            }
        } catch (\PDOException $e) {
            error_log('Nieuwsbrief versturen mislukt: ' . $e->getMessage());
            $nieuwsbriefMessage = admin_fout('De tabel newsletter_subscribers bestaat nog niet. Voer eerst het SQL-migratiescript uit.');
        }
    }
}

if ($isVolledigeAdmin && isset($_POST['toggle_subscriber']) && $csrfValid) {
    try {
        $pdo->prepare("UPDATE newsletter_subscribers SET actief = 1 - actief WHERE id = ?")->execute([(int)$_POST['toggle_subscriber']]);
    } catch (\PDOException $e) {
        error_log('Abonnee schakelen mislukt: ' . $e->getMessage());
    }
    admin_redirect('nieuwsbrief');
}

// Inschrijver verwijderen: e-mailadres anonimiseren en uitschrijven (geen DELETE-rechten)
if ($isVolledigeAdmin && isset($_POST['delete_subscriber']) && $csrfValid) {
    $subId = (int)$_POST['delete_subscriber'];
    try {
        $extra = bb_kolom_bestaat($pdo, 'newsletter_subscribers', 'verwijderd') ? ', verwijderd = 1' : '';
        $pdo->prepare("UPDATE newsletter_subscribers SET actief = 0, email = ? $extra WHERE id = ?")
            ->execute(['verwijderd-' . $subId . '@verwijderd.invalid', $subId]);
    } catch (\PDOException $e) {
        error_log('Abonnee verwijderen mislukt: ' . $e->getMessage());
    }
    admin_redirect('nieuwsbrief');
}

$subscribers = [];
$subscribersFout = '';
$totalActief = 0;
try {
    $subFilter = bb_niet_verwijderd($pdo, 'newsletter_subscribers');
    $subscribers = $pdo->query("SELECT * FROM newsletter_subscribers WHERE $subFilter AND email NOT LIKE '%@verwijderd.invalid' ORDER BY aangemeld_op DESC")->fetchAll();
    $nlBevestigdKolom = bb_kolom_bestaat($pdo, 'newsletter_subscribers', 'bevestigd');
    $totalActief = (int)$pdo->query("SELECT COUNT(*) FROM newsletter_subscribers WHERE actief = 1"
        . ($nlBevestigdKolom ? " AND bevestigd = 1" : "") . " AND $subFilter")->fetchColumn();
} catch (\PDOException $e) {
    $subscribersFout = 'De tabel newsletter_subscribers bestaat nog niet. Voer eerst sql/waitlist_nieuwsbrief_migratie.sql uit.';
}

// ============================================================================
// 7. PAKKETTEN BEHEREN (de "Populaire sets" op index.php) — enkel admin
// ============================================================================
$pakketMessage = "";
$pakketStatus = $_GET['pakket_status'] ?? '';
if ($pakketStatus === 'opgeslagen') {
    $pakketMessage = admin_ok('Pakket opgeslagen!');
} elseif ($pakketStatus === 'items_bewaard') {
    $pakketMessage = admin_let_op('Pakket opgeslagen, maar de productregels ontbraken in je verzending — de bestaande inhoud bleef staan. Herlaad de pagina (Ctrl+F5) en open Bewerken opnieuw.');
}

// Vertaalt de dynamische productregels uit het formulier naar een geldige lijst (product_id => aantal)
function admin_parse_package_items(PDO $pdo, &$errorMsg) {
    $errorMsg = '';
    $items = [];
    $productIds = $_POST['item_product_id'] ?? [];
    $aantallen = $_POST['item_aantal'] ?? [];
    $stmtCheck = $pdo->prepare("SELECT COUNT(*) FROM products WHERE id = ? AND " . bb_niet_verwijderd($pdo, 'products'));
    foreach ((array)$productIds as $idx => $rawId) {
        $pid = (int)$rawId;
        $aantal = (int)($aantallen[$idx] ?? 0);
        if ($pid <= 0) {
            continue; // lege regel overslaan
        }
        $stmtCheck->execute([$pid]);
        if (!(int)$stmtCheck->fetchColumn()) {
            $errorMsg = "Een van de gekozen producten bestaat niet (meer).";
            return null;
        }
        if ($aantal < 1) {
            $errorMsg = "Het aantal moet minstens 1 zijn voor elk product in het pakket.";
            return null;
        }
        $items[$pid] = ($items[$pid] ?? 0) + $aantal;
    }
    return $items;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['add_package']) || isset($_POST['update_package'])) && !$isVolledigeAdmin) {
    $pakketMessage = admin_fout('Alleen een admin mag pakketten aanmaken of aanpassen.');
} elseif (isset($_POST['add_package']) || isset($_POST['update_package'])) {
    if (!$csrfValid) {
        $pakketMessage = admin_fout('Ongeldige of verlopen aanvraag. Herlaad de pagina en probeer opnieuw.');
    } else {
        $pakketNaam = bb_kort_in($_POST['pakket_naam'] ?? '', 150);
        $pakketIcoon = bb_kort_in($_POST['pakket_icoon'] ?? '', 20);
        if ($pakketIcoon === '') {
            $pakketIcoon = '🎉';
        }
        $pakketBeschrijving = bb_kort_in($_POST['pakket_beschrijving'] ?? '', 1000);
        $pakketVolgorde = (int)($_POST['pakket_volgorde'] ?? 0);
        $pakketActief = (($_POST['pakket_actief'] ?? '0') === '1') ? 1 : 0;

        // Leeg veld = NULL -> dagprijs wordt automatisch de som van de producten
        $rawVastePrijs = trim($_POST['pakket_vaste_prijs'] ?? '');
        $pakketVastePrijs = null;
        if ($rawVastePrijs !== '') {
            $pakketVastePrijs = round((float)str_replace(',', '.', $rawVastePrijs), 2);
        }

        // Bij een update zonder productregels in de POST (bv. JavaScript geblokkeerd):
        // bestaande koppelingen behouden in plaats van stil weg te wissen
        $pakketItemsBewaren = isset($_POST['update_package']) && !array_key_exists('item_product_id', $_POST);

        $pakketItemsError = '';
        $pakketItems = $pakketItemsBewaren ? null : admin_parse_package_items($pdo, $pakketItemsError);

        if ($pakketNaam === '') {
            $pakketMessage = admin_fout('Vul een naam in voor het pakket.');
        } elseif (!$pakketItemsBewaren && $pakketItems === null) {
            $pakketMessage = admin_fout($pakketItemsError);
        } elseif (!is_null($pakketVastePrijs) && $pakketVastePrijs < 0) {
            $pakketMessage = admin_fout('De afwijkende dagprijs mag niet negatief zijn.');
        } else {
            try {
                $pdo->beginTransaction();

                if (isset($_POST['update_package'])) {
                    $pakketId = (int)($_POST['pakket_id'] ?? 0);
                    $pdo->prepare("UPDATE packages SET naam = ?, icoon = ?, beschrijving = ?, vaste_prijs = ?, volgorde = ?, actief = ? WHERE id = ?")
                        ->execute([$pakketNaam, $pakketIcoon, $pakketBeschrijving, $pakketVastePrijs, $pakketVolgorde, $pakketActief, $pakketId]);
                } else {
                    $pdo->prepare("INSERT INTO packages (naam, icoon, beschrijving, vaste_prijs, volgorde, actief) VALUES (?, ?, ?, ?, ?, ?)")
                        ->execute([$pakketNaam, $pakketIcoon, $pakketBeschrijving, $pakketVastePrijs, $pakketVolgorde, $pakketActief]);
                    $pakketId = (int)$pdo->lastInsertId();
                }

                // Aantal personen (leeg = niet tonen); kolom bestaat pas na sql/faq_en_pakketpersonen_migratie.sql
                if (bb_kolom_bestaat($pdo, 'packages', 'max_personen')) {
                    $pakketPersonen = (int)($_POST['pakket_max_personen'] ?? 0);
                    $pdo->prepare("UPDATE packages SET max_personen = ? WHERE id = ?")
                        ->execute([($pakketPersonen > 0 && $pakketPersonen <= 10000) ? $pakketPersonen : null, $pakketId]);
                }

                if ($pakketItems !== null) {
                    // Synchroniseren zonder DELETE: bestaande regels bijwerken, nieuwe
                    // toevoegen en verdwenen producten op aantal = 0 zetten (een regel
                    // met aantal 0 telt nergens mee en wordt hergebruikt bij opnieuw toevoegen).
                    $stmtItem = $pdo->prepare("INSERT INTO package_items (package_id, product_id, aantal) VALUES (?, ?, ?)");
                    $stmtBestaand = $pdo->prepare("SELECT product_id FROM package_items WHERE package_id = ?");
                    $stmtBestaand->execute([$pakketId]);
                    $bestaandeProductIds = array_map('intval', $stmtBestaand->fetchAll(PDO::FETCH_COLUMN));

                    $stmtAantal = $pdo->prepare("UPDATE package_items SET aantal = ? WHERE package_id = ? AND product_id = ?");
                    foreach ($pakketItems as $pakketProductId => $pakketAantal) {
                        if (in_array((int)$pakketProductId, $bestaandeProductIds, true)) {
                            $stmtAantal->execute([$pakketAantal, $pakketId, $pakketProductId]);
                        } else {
                            $stmtItem->execute([$pakketId, $pakketProductId, $pakketAantal]);
                        }
                    }
                    foreach (array_diff($bestaandeProductIds, array_map('intval', array_keys($pakketItems))) as $verwijderProductId) {
                        $stmtAantal->execute([0, $pakketId, $verwijderProductId]);
                    }
                }

                $pdo->commit();
                admin_redirect('pakketten', ['pakket_status' => $pakketItemsBewaren ? 'items_bewaard' : 'opgeslagen']);
            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Pakket opslaan mislukt: ' . $e->getMessage());
                $pakketMessage = admin_fout('Pakket opslaan mislukt (databasefout, zie de serverlog).');
            }
        }
    }
}

// Pakket verwijderen: verbergen + als verwijderd markeren (geen DELETE)
if ($isVolledigeAdmin && isset($_POST['delete_package']) && $csrfValid) {
    $extra = bb_kolom_bestaat($pdo, 'packages', 'verwijderd') ? ', verwijderd = 1' : '';
    $pdo->prepare("UPDATE packages SET actief = 0 $extra WHERE id = ?")->execute([(int)$_POST['delete_package']]);
    admin_redirect('pakketten', ['melding' => 'pakket_verwijderd']);
}

if ($isVolledigeAdmin && isset($_POST['toggle_package']) && $csrfValid) {
    $pdo->prepare("UPDATE packages SET actief = 1 - actief WHERE id = ?")->execute([(int)$_POST['toggle_package']]);
    admin_redirect('pakketten');
}

// ============================================================================
// KORTINGSCODES: aanmaken, aan/uit zetten en verwijderen (enkel volledige admin)
// ============================================================================
if ($isVolledigeAdmin && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_discount']) && $csrfValid) {
    $code = strtoupper(preg_replace('/\s+/', '', (string)($_POST['korting_code'] ?? '')));
    $kortingType = ($_POST['korting_type'] ?? '') === 'bedrag' ? 'bedrag' : 'percentage';
    $kortingWaarde = (float)str_replace(',', '.', (string)($_POST['korting_waarde'] ?? 0));
    $geldigVan = (string)($_POST['geldig_van'] ?? '');
    $geldigTot = (string)($_POST['geldig_tot'] ?? '');
    $directActief = isset($_POST['korting_actief']) ? 1 : 0;

    if ($code === '' || strlen($code) > 50 || $kortingWaarde <= 0 || ($kortingType === 'percentage' && $kortingWaarde > 100)
        || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $geldigVan) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $geldigTot) || $geldigVan > $geldigTot) {
        admin_redirect('kortingscodes', ['melding' => 'korting_ongeldig']);
    }

    try {
        $pdo->prepare("INSERT INTO discount_codes (code, korting_type, korting_waarde, geldig_van, geldig_tot, actief) VALUES (?, ?, ?, ?, ?, ?)")
            ->execute([$code, $kortingType, $kortingWaarde, $geldigVan, $geldigTot, $directActief]);
        admin_redirect('kortingscodes', ['melding' => 'korting_toegevoegd']);
    } catch (\PDOException $e) {
        if ($e->getCode() === '23000') {
            // Bestaat de code als verwijderde code? Dan die rij opnieuw gebruiken.
            if (bb_kolom_bestaat($pdo, 'discount_codes', 'verwijderd')) {
                $stmtHer = $pdo->prepare("UPDATE discount_codes SET korting_type = ?, korting_waarde = ?, geldig_van = ?, geldig_tot = ?, actief = ?, verwijderd = 0 WHERE code = ? AND verwijderd = 1");
                $stmtHer->execute([$kortingType, $kortingWaarde, $geldigVan, $geldigTot, $directActief, $code]);
                if ($stmtHer->rowCount() > 0) {
                    admin_redirect('kortingscodes', ['melding' => 'korting_toegevoegd']);
                }
            }
            admin_redirect('kortingscodes', ['melding' => 'korting_bestaat']);
        }
        error_log('Kortingscode toevoegen mislukt: ' . $e->getMessage());
        admin_redirect('kortingscodes', ['melding' => 'korting_db']);
    }
}

if ($isVolledigeAdmin && isset($_POST['toggle_discount']) && $csrfValid) {
    try {
        $pdo->prepare("UPDATE discount_codes SET actief = 1 - actief WHERE id = ?")->execute([(int)$_POST['toggle_discount']]);
    } catch (\PDOException $e) {
        error_log('Kortingscode aan/uit zetten mislukt: ' . $e->getMessage());
    }
    admin_redirect('kortingscodes');
}

// Kortingscode verwijderen: uitschakelen + als verwijderd markeren (geen DELETE)
if ($isVolledigeAdmin && isset($_POST['delete_discount']) && $csrfValid) {
    try {
        $extra = bb_kolom_bestaat($pdo, 'discount_codes', 'verwijderd') ? ', verwijderd = 1' : '';
        $pdo->prepare("UPDATE discount_codes SET actief = 0 $extra WHERE id = ?")->execute([(int)$_POST['delete_discount']]);
    } catch (\PDOException $e) {
        error_log('Kortingscode verwijderen mislukt: ' . $e->getMessage());
    }
    admin_redirect('kortingscodes', ['melding' => 'korting_verwijderd']);
}

$kortingscodes = [];
$kortingscodesFout = '';
try {
    $kortingscodes = $pdo->query("SELECT * FROM discount_codes WHERE " . bb_niet_verwijderd($pdo, 'discount_codes') . " ORDER BY created_at DESC, id DESC")->fetchAll();
} catch (\PDOException $e) {
    $kortingscodesFout = 'De tabel discount_codes bestaat nog niet. Voer eerst het SQL-migratiescript uit.';
}

// ============================================================================
// WACHTLIJST (admin én medewerker)
// ============================================================================
$heeftWachtlijstGemeld = bb_kolom_bestaat($pdo, 'stock_waitlist', 'notified');
if (isset($_POST['waitlist_notify']) && $csrfValid) {
    $aantalMails = bb_waitlist_verwittig($pdo, (int)$_POST['waitlist_notify']);
    admin_redirect('wachtlijst', ['melding' => 'wachtlijst_verstuurd', 'aantal' => $aantalMails]);
}
if (isset($_POST['waitlist_done']) && $csrfValid && $heeftWachtlijstGemeld) {
    $pdo->prepare("UPDATE stock_waitlist SET notified = 1 WHERE id = ? AND notified = 0")->execute([(int)$_POST['waitlist_done']]);
    admin_redirect('wachtlijst', ['melding' => 'wachtlijst_afgehandeld']);
}
$wachtlijst = [];
$wachtlijstFout = '';
try {
    $gemeldKolom = $heeftWachtlijstGemeld ? 'w.notified' : '0 AS notified';
    // Double opt-in: onbevestigde inschrijvingen tonen, maar niet meetellen/mailen
    $bevestigdKolom = bb_kolom_bestaat($pdo, 'stock_waitlist', 'bevestigd') ? 'w.bevestigd' : '1 AS bevestigd';
    $wachtlijst = $pdo->query("
        SELECT w.id, w.product_id, w.email, w.aangemaakt_op, $gemeldKolom, $bevestigdKolom, p.naam AS product_naam,
               (SELECT COALESCE(SUM(s.aantal), 0) FROM product_stock s WHERE s.product_id = w.product_id) AS voorraad
        FROM stock_waitlist w
        JOIN products p ON p.id = w.product_id
        ORDER BY " . ($heeftWachtlijstGemeld ? 'w.notified ASC, ' : '') . "p.naam ASC, w.aangemaakt_op ASC
    ")->fetchAll();
} catch (\PDOException $e) {
    error_log('Wachtlijst ophalen mislukt: ' . $e->getMessage());
    $wachtlijstFout = 'De wachtlijst kon niet geladen worden. Voer sql/waitlist_nieuwsbrief_migratie.sql en sql/soft_delete_annulatie_migratie.sql uit.';
}
$wachtlijstWachtend = count(array_filter($wachtlijst, fn($w) => empty($w['notified']) && !empty($w['bevestigd'])));

// ============================================================================
// PAKKETTEN ophalen voor de sectie (overzicht + productkeuzelijst)
// ============================================================================
$productFilterP = bb_niet_verwijderd($pdo, 'products', 'p');
$pakketProducten = [];
$pakketten = [];
$pakketItemsPerPakket = [];
try {
    $pakketProducten = array_map(fn($r) => ['id' => (int)$r['id'], 'naam' => $r['naam'], 'prijs' => (float)$r['prijs'], 'voorraad' => (int)$r['voorraad']], $pdo->query("
        SELECT p.id, p.naam, p.prijs, COALESCE(SUM(s.aantal), 0) AS voorraad
        FROM products p
        LEFT JOIN product_stock s ON s.product_id = p.id
        WHERE $productFilterP
        GROUP BY p.id, p.naam, p.prijs
        ORDER BY p.naam ASC
    ")->fetchAll());
    $pakketten = $pdo->query("SELECT * FROM packages WHERE " . bb_niet_verwijderd($pdo, 'packages') . " ORDER BY volgorde ASC, id ASC")->fetchAll();
    foreach ($pdo->query("
        SELECT pi.package_id, pi.product_id, pi.aantal, p.naam AS product_naam, p.prijs AS product_prijs
        FROM package_items pi
        JOIN products p ON p.id = pi.product_id
        WHERE pi.aantal > 0 AND $productFilterP
        ORDER BY pi.id ASC
    ")->fetchAll() as $pakketItemRow) {
        $pakketItemsPerPakket[(int)$pakketItemRow['package_id']][] = $pakketItemRow;
    }
} catch (\PDOException $e) {
    error_log('Pakketten ophalen mislukt: ' . $e->getMessage());
}

// Edit-modus: gekozen pakket vooraf invullen in het formulier
$editPakket = null;
$editPakketRegels = [];
$editPakketId = (int)($_GET['edit_package'] ?? 0);
if ($editPakketId > 0 && $isVolledigeAdmin) {
    try {
        $stmtEditPakket = $pdo->prepare("SELECT * FROM packages WHERE id = ?");
        $stmtEditPakket->execute([$editPakketId]);
        $editPakket = $stmtEditPakket->fetch();
        if ($editPakket) {
            foreach (($pakketItemsPerPakket[$editPakketId] ?? []) as $editRegel) {
                $editPakketRegels[] = ['product_id' => (int)$editRegel['product_id'], 'aantal' => (int)$editRegel['aantal']];
            }
        }
    } catch (\PDOException $e) {
        error_log('Pakket voor bewerken ophalen mislukt: ' . $e->getMessage());
    }
}

// Data voor het externe script js/admin-dashboard.php (geen inline <script> nodig)
$_SESSION['bb_admin_config'] = [
    'isVolledigeAdmin' => $isVolledigeAdmin,
    'pakketProducten' => $pakketProducten,
    'editPakketRegels' => $editPakketRegels,
];

// Bouwt een paginalink met behoud van de huidige filters van de betrokken sectie
function admin_page_url($section, $extraParams, $page, $pageParam = 'page') {
    $params = array_merge($extraParams, [$pageParam => $page, 'section' => $section]);
    return 'dashboard.php?' . http_build_query($params) . '#' . $section;
}

// Beperkte reeks paginanummers (met "..." bij veel pagina's)
function admin_page_range($current, $total, $window = 2) {
    $pages = [];
    for ($p = 1; $p <= $total; $p++) {
        if ($p === 1 || $p === $total || ($p >= $current - $window && $p <= $current + $window)) {
            $pages[] = $p;
        } elseif (end($pages) !== '...') {
            $pages[] = '...';
        }
    }
    return $pages;
}

// Dropdown met productcategorieën
function admin_type_opties(array $types, int $huidig = 0) {
    $html = '<option value="">Kies een categorie</option>';
    foreach ($types as $id => $naam) {
        $html .= '<option value="' . (int)$id . '"' . ($huidig === (int)$id ? ' selected' : '') . '>' . htmlspecialchars($naam) . '</option>';
    }
    return $html;
}

// Dropdown met visualisatierollen (één bron: BB_VISUAL_ROLES in config.php)
function admin_rol_opties($huidig, $legeLabel = 'Geen visualisatie') {
    $html = '<option value=""' . (empty($huidig) ? ' selected' : '') . '>' . htmlspecialchars($legeLabel) . '</option>';
    foreach (BB_VISUAL_ROLES as $waarde => $label) {
        $html .= '<option value="' . htmlspecialchars($waarde) . '"' . ($huidig === $waarde ? ' selected' : '') . '>' . htmlspecialchars($label) . '</option>';
    }
    return $html;
}

// ============================================================================
// PRODUCTEN ophalen - met zoek/filter en paginering
// ============================================================================
$filterProdNaam = trim($_GET['p_naam'] ?? '');
$rawProdVoorraad = $_GET['p_voorraad'] ?? '';
$filterProdVoorraad = in_array($rawProdVoorraad, ['op_voorraad', 'uitverkocht'], true) ? $rawProdVoorraad : '';
$filterProdVerwijderd = ($heeftProductVerwijderd && ($_GET['p_toon'] ?? '') === 'verwijderd');
$rawProdPerPage = $_GET['p_per_page'] ?? '25';
$perPageProd = in_array($rawProdPerPage, ['25', '50', '100', 'alle'], true) ? $rawProdPerPage : '25';
$pageProd = max(1, (int)($_GET['p_page'] ?? 1));

$prodWhere = [$heeftProductVerwijderd ? ('p.verwijderd = ' . ($filterProdVerwijderd ? '1' : '0')) : '1=1'];
$prodParams = [];
if ($filterProdNaam !== '') {
    $prodWhere[] = 'p.naam LIKE ?';
    $prodParams[] = '%' . $filterProdNaam . '%';
}
$prodWhereSql = 'WHERE ' . implode(' AND ', $prodWhere);
$prodHavingSql = '';
if ($filterProdVoorraad === 'op_voorraad') {
    $prodHavingSql = 'HAVING aantal_in_stock > 0';
} elseif ($filterProdVoorraad === 'uitverkocht') {
    $prodHavingSql = 'HAVING aantal_in_stock <= 0';
}

$countStmt = $pdo->prepare("
    SELECT COUNT(*) FROM (
        SELECT p.id, COALESCE(SUM(s.aantal), 0) AS aantal_in_stock
        FROM products p
        LEFT JOIN product_stock s ON p.id = s.product_id
        $prodWhereSql
        GROUP BY p.id
        $prodHavingSql
    ) sub
");
$countStmt->execute($prodParams);
$totalProducts = (int)$countStmt->fetchColumn();

$totalPagesProd = 1;
$limitSqlProd = '';
if ($perPageProd !== 'alle') {
    $perPageProdInt = (int)$perPageProd;
    $totalPagesProd = max(1, (int)ceil($totalProducts / $perPageProdInt));
    $pageProd = min($pageProd, $totalPagesProd);
    $offsetProd = ($pageProd - 1) * $perPageProdInt;
    $limitSqlProd = "LIMIT $perPageProdInt OFFSET $offsetProd";
} else {
    $pageProd = 1;
}

$stmt = $pdo->prepare("
    SELECT p.*, COALESCE(SUM(s.aantal), 0) AS aantal_in_stock
    FROM products p
    LEFT JOIN product_stock s ON p.id = s.product_id
    $prodWhereSql
    GROUP BY p.id
    $prodHavingSql
    ORDER BY p.id DESC
    $limitSqlProd
");
$stmt->execute($prodParams);
$products = $stmt->fetchAll();

// ============================================================================
// BESTELLINGEN ophalen - met zoek/filter, status (open/archief) en paginering
// ============================================================================
$filterNaam = trim($_GET['f_naam'] ?? '');
$filterDatum = trim($_GET['f_datum'] ?? '');
$filterHuur = trim($_GET['f_huur'] ?? '');
$rawVerwerkt = $_GET['f_verwerkt'] ?? '';
$filterVerwerkt = in_array($rawVerwerkt, ['0', '1'], true) ? $rawVerwerkt : '';
$rawBetaald = $_GET['f_betaald'] ?? '';
$filterBetaald = in_array($rawBetaald, ['0', '1'], true) ? $rawBetaald : '';
$rawStatus = $_GET['f_status'] ?? 'open';
$filterStatus = in_array($rawStatus, ['open', 'gefactureerd', 'geannuleerd', 'alle'], true) ? $rawStatus : 'open';
$filterSort = ($_GET['f_sort'] ?? 'huur') === 'besteld' ? 'besteld' : 'huur';
$rawPerPage = $_GET['per_page'] ?? '25';
$perPage = in_array($rawPerPage, ['25', '50', '100', 'alle'], true) ? $rawPerPage : '25';
$page = max(1, (int)($_GET['page'] ?? 1));

$whereClauses = [];
$queryParams = [];
$nietGeannuleerd = $heeftGeannuleerd ? 'o.geannuleerd = 0' : '1=1';
if ($filterStatus === 'open') {
    $whereClauses[] = 'o.gefactureerd = 0';
    $whereClauses[] = $nietGeannuleerd;
} elseif ($filterStatus === 'gefactureerd') {
    $whereClauses[] = 'o.gefactureerd = 1';
    $whereClauses[] = $nietGeannuleerd;
} elseif ($filterStatus === 'geannuleerd') {
    $whereClauses[] = $heeftGeannuleerd ? 'o.geannuleerd = 1' : '1=0';
}
if ($filterNaam !== '') {
    $whereClauses[] = "u.naam LIKE ?";
    $queryParams[] = '%' . $filterNaam . '%';
}
if ($filterDatum !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filterDatum)) {
    $whereClauses[] = "DATE(o.created_at) = ?";
    $queryParams[] = $filterDatum;
}
if ($filterHuur !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filterHuur)) {
    $whereClauses[] = "o.startdatum <= ? AND o.einddatum >= ?";
    $queryParams[] = $filterHuur;
    $queryParams[] = $filterHuur;
}
if ($filterVerwerkt !== '') {
    $whereClauses[] = "o.verwerkt = ?";
    $queryParams[] = (int)$filterVerwerkt;
}
if ($filterBetaald !== '') {
    $whereClauses[] = "o.betaald = ?";
    $queryParams[] = (int)$filterBetaald;
}
$whereSql = empty($whereClauses) ? '1=1' : implode(' AND ', $whereClauses);
$orderBySql = $filterSort === 'huur' ? 'o.startdatum ASC, o.tijd_van ASC, o.id ASC' : 'o.created_at DESC';

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM orders o LEFT JOIN users u ON o.klant_id = u.id WHERE $whereSql");
$countStmt->execute($queryParams);
$totalOrders = (int)$countStmt->fetchColumn();

$totalPages = 1;
$limitSql = "";
if ($perPage !== 'alle') {
    $perPageInt = (int)$perPage;
    $totalPages = max(1, (int)ceil($totalOrders / $perPageInt));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPageInt;
    $limitSql = "LIMIT $perPageInt OFFSET $offset";
} else {
    $page = 1;
}

$stmt = $pdo->prepare("
    SELECT o.*, u.naam AS klant_naam, u.email AS klant_email, u.telefoon AS klant_telefoon
    FROM orders o
    LEFT JOIN users u ON o.klant_id = u.id
    WHERE $whereSql
    ORDER BY $orderBySql
    $limitSql
");
$stmt->execute($queryParams);
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Artikelen per bestelling (detailweergave + Google Agenda-beschrijving)
$orderItemsAdmin = [];
$bestellingIds = array_map(fn($o) => (int)$o['id'], $orders);
if (!empty($bestellingIds)) {
    $inSqlOrders = implode(',', array_fill(0, count($bestellingIds), '?'));
    try {
        $stmtItemsAdmin = $pdo->prepare("
            SELECT oi.order_id, oi.product_id, oi.aantal, oi.prijs_per_stuk, p.naam
            FROM order_items oi
            JOIN products p ON p.id = oi.product_id
            WHERE oi.order_id IN ($inSqlOrders)
            ORDER BY p.naam ASC
        ");
        $stmtItemsAdmin->execute($bestellingIds);
        foreach ($stmtItemsAdmin->fetchAll() as $row) {
            $orderItemsAdmin[(int)$row['order_id']][] = $row;
        }
    } catch (\PDOException $e) {
        error_log('Orderitems ophalen mislukt: ' . $e->getMessage());
    }
}

// ============================================================================
// OVERZICHT (startpagina van het dashboard)
// ============================================================================
$overzicht = ['omzet_maand' => 0.0, 'omzet_jaar' => 0.0, 'te_verwerken' => 0, 'onbetaald' => 0, 'te_factureren' => 0];
$komendeVerhuringen = [];
try {
    $act = bb_order_actief($pdo, 'o');
    $overzicht['omzet_maand'] = (float)$pdo->query("SELECT COALESCE(SUM(totaalprijs), 0) FROM orders o WHERE $act AND o.startdatum >= DATE_FORMAT(CURDATE(), '%Y-%m-01') AND o.startdatum < DATE_FORMAT(CURDATE() + INTERVAL 1 MONTH, '%Y-%m-01')")->fetchColumn();
    $overzicht['omzet_jaar'] = (float)$pdo->query("SELECT COALESCE(SUM(totaalprijs), 0) FROM orders o WHERE $act AND YEAR(o.startdatum) = YEAR(CURDATE())")->fetchColumn();
    $overzicht['te_verwerken'] = (int)$pdo->query("SELECT COUNT(*) FROM orders o WHERE $act AND o.verwerkt = 0 AND o.einddatum >= CURDATE()")->fetchColumn();
    $overzicht['onbetaald'] = (int)$pdo->query("SELECT COUNT(*) FROM orders o WHERE $act AND o.betaald = 0")->fetchColumn();
    $overzicht['te_factureren'] = (int)$pdo->query("SELECT COUNT(*) FROM orders o WHERE $act AND o.gefactureerd = 0 AND o.einddatum < CURDATE()")->fetchColumn();
    $komendeVerhuringen = $pdo->query("
        SELECT o.id, o.startdatum, o.einddatum, o.tijd_van, o.tijd_tot, o.locatienaam, o.locatieadres, o.verwerkt, o.betaald, o.totaalprijs, u.naam AS klant_naam
        FROM orders o
        LEFT JOIN users u ON u.id = o.klant_id
        WHERE $act AND o.einddatum >= CURDATE() AND o.startdatum <= CURDATE() + INTERVAL 14 DAY
        ORDER BY o.startdatum ASC, o.tijd_van ASC
    ")->fetchAll();
} catch (\PDOException $e) {
    error_log('Overzicht ophalen mislukt: ' . $e->getMessage());
}

// ============================================================================
// KLANTEN ophalen (geen admins, geen geanonimiseerde accounts) — enkel admin
// ============================================================================
$klanten = [];
$totalKlanten = 0;
$totalPagesKlant = 1;
$perPageKlant = '25';
$pageKlant = 1;
$filterKlantNaam = '';
$filterKlantGemeente = '';
$filterKlantDatum = '';

if ($isVolledigeAdmin) {
    $filterKlantNaam = trim($_GET['k_naam'] ?? '');
    $filterKlantGemeente = trim($_GET['k_gemeente'] ?? '');
    $filterKlantDatum = trim($_GET['k_datum'] ?? '');
    $rawKlantPerPage = $_GET['k_per_page'] ?? '25';
    $perPageKlant = in_array($rawKlantPerPage, ['25', '50', '100', 'alle'], true) ? $rawKlantPerPage : '25';
    $pageKlant = max(1, (int)($_GET['k_page'] ?? 1));

    $klantWhereClauses = ["rol = 'klant'", "email NOT LIKE '%@verwijderd.invalid'"];
    $klantParams = [];
    if ($filterKlantNaam !== '') {
        $klantWhereClauses[] = "naam LIKE ?";
        $klantParams[] = '%' . $filterKlantNaam . '%';
    }
    if ($filterKlantGemeente !== '') {
        $klantWhereClauses[] = "gemeente LIKE ?";
        $klantParams[] = '%' . $filterKlantGemeente . '%';
    }
    if ($filterKlantDatum !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filterKlantDatum)) {
        $klantWhereClauses[] = "DATE(created_at) = ?";
        $klantParams[] = $filterKlantDatum;
    }
    $klantWhereSql = implode(' AND ', $klantWhereClauses);

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE $klantWhereSql");
    $countStmt->execute($klantParams);
    $totalKlanten = (int)$countStmt->fetchColumn();

    $limitSqlKlant = '';
    if ($perPageKlant !== 'alle') {
        $perPageKlantInt = (int)$perPageKlant;
        $totalPagesKlant = max(1, (int)ceil($totalKlanten / $perPageKlantInt));
        $pageKlant = min($pageKlant, $totalPagesKlant);
        $offsetKlant = ($pageKlant - 1) * $perPageKlantInt;
        $limitSqlKlant = "LIMIT $perPageKlantInt OFFSET $offsetKlant";
    } else {
        $pageKlant = 1;
    }

    $stmt = $pdo->prepare("
        SELECT id, naam, email, telefoon, straatnaam, straatnummer, postcode, gemeente, created_at
        FROM users
        WHERE $klantWhereSql
        ORDER BY created_at DESC
        $limitSqlKlant
    ");
    $stmt->execute($klantParams);
    $klanten = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// ============================================================================
// BLOKKERINGEN: artikellijst voor de keuzelijst + lopende en komende blokkeringen
// ============================================================================
$blockProducts = $pdo->query("SELECT id, naam FROM products p WHERE $productFilterP ORDER BY naam")->fetchAll();
$blocks = $pdo->query("
    SELECT b.id, b.startdatum, b.einddatum, b.reden, p.naam
    FROM product_blocks b
    JOIN products p ON p.id = b.product_id
    WHERE b.einddatum >= CURDATE() AND b.einddatum >= b.startdatum AND " . bb_niet_verwijderd($pdo, 'product_blocks', 'b') . "
    ORDER BY b.startdatum, p.naam
")->fetchAll();

// ============================================================================
// EVENEMENTFOTO'S (admin én medewerker)
// ============================================================================
$upload_msg = "";
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['event_photo']) && $csrfValid) {
    $uploadDir = __DIR__ . '/../uploads/events/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    $safeBase = preg_replace('/[^A-Za-z0-9_-]/', '_', pathinfo($_FILES['event_photo']['name'], PATHINFO_FILENAME));
    $fileType = strtolower(pathinfo($_FILES['event_photo']['name'], PATHINFO_EXTENSION));
    $fileName = time() . '_' . ($safeBase !== '' ? $safeBase : 'foto') . '.' . $fileType;
    $targetFilePath = $uploadDir . $fileName;

    $allowTypes = ['jpg', 'png', 'jpeg', 'gif', 'webp'];
    $maxBytes = 8 * 1024 * 1024;
    // Bij een mislukte upload (bv. te groot voor de server) is tmp_name leeg
    $imgInfo = $_FILES['event_photo']['error'] === UPLOAD_ERR_OK ? @getimagesize($_FILES['event_photo']['tmp_name']) : false;
    $allowMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

    if (in_array($fileType, $allowTypes, true) && $imgInfo !== false && in_array($imgInfo['mime'], $allowMimes, true)
        && $_FILES['event_photo']['size'] > 0 && $_FILES['event_photo']['size'] <= $maxBytes) {
        if (move_uploaded_file($_FILES['event_photo']['tmp_name'], $targetFilePath)) {
            // Verkleinen tot max. 1600 px en een lichte .webp-variant aanmaken
            bb_verklein_afbeelding($targetFilePath, 1600);
            bb_convert_to_webp($targetFilePath);
            $pdo->prepare("INSERT INTO events_photos (file_path) VALUES (?)")->execute(['uploads/events/' . $fileName]);
            $upload_msg = admin_ok('Foto toegevoegd!');
        } else {
            $upload_msg = admin_fout('Fout bij het uploaden van de foto.');
        }
    } else {
        $upload_msg = admin_fout('Alleen geldige afbeeldingen (JPG, PNG, GIF, WEBP) t/m ' . round(min($maxBytes, admin_ini_bytes((string)ini_get('upload_max_filesize')) ?: PHP_INT_MAX) / 1048576) . ' MB zijn toegestaan.');
    }
}

// Onderschrift van een foto opslaan (kolom: sql/productteksten_en_fotos.sql)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_photo_text']) && $csrfValid && bb_kolom_bestaat($pdo, 'events_photos', 'omschrijving')) {
    $pdo->prepare("UPDATE events_photos SET omschrijving = ? WHERE id = ?")
        ->execute([bb_kort_in($_POST['foto_omschrijving'] ?? '', 150), (int)$_POST['save_photo_text']]);
    $upload_msg = admin_ok('Onderschrift opgeslagen.');
}

// Foto verwijderen: bestanden wissen + rij als verwijderd markeren (geen DELETE)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_photo']) && $csrfValid) {
    $id = (int)$_POST['delete_photo'];
    $stmt = $pdo->prepare("SELECT file_path FROM events_photos WHERE id = ?");
    $stmt->execute([$id]);
    $photo = $stmt->fetch();

    if ($photo) {
        $pad = __DIR__ . '/../' . $photo['file_path'];
        if (strpos($photo['file_path'], 'uploads/events/') === 0) {
            if (is_file($pad)) {
                @unlink($pad);
            }
            $webpSibling = bb_webp_sibling_pad($photo['file_path']);
            if ($webpSibling !== null && is_file(__DIR__ . '/../' . $webpSibling)) {
                @unlink(__DIR__ . '/../' . $webpSibling);
            }
        }
        if (bb_kolom_bestaat($pdo, 'events_photos', 'verwijderd')) {
            $pdo->prepare("UPDATE events_photos SET verwijderd = 1 WHERE id = ?")->execute([$id]);
        }
        $upload_msg = admin_ok('Foto verwijderd.');
    }
}

// Huidige foto's (verwijderde rijen en ontbrekende bestanden overslaan)
$admin_photos = array_values(array_filter(
    $pdo->query("SELECT * FROM events_photos WHERE " . bb_niet_verwijderd($pdo, 'events_photos') . " ORDER BY uploaded_at DESC")->fetchAll(),
    fn($ph) => is_file(__DIR__ . '/../' . $ph['file_path'])
));

// ============================================================================
// HERO-VIDEO'S (admin én medewerker) — achtergrondvideo bovenaan de homepagina
// Tabel: sql/hero_videos_migratie.sql. Geen DELETE: verwijderen = bestand wissen + verwijderd = 1.
// ============================================================================
$video_msg = "";
$heroVideoTabel = bb_hero_videos_beschikbaar($pdo);

// Upload groter dan post_max_size: PHP gooit dan $_POST én $_FILES leeg weg (ook het CSRF-token)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    $video_msg = admin_fout('Het bestand is groter dan de server toelaat (post_max_size = ' . ini_get('post_max_size') . '). Verklein of comprimeer de video.');
}

// Grootte uit php.ini ("64M") omrekenen naar bytes
function admin_ini_bytes(string $waarde): int {
    $waarde = trim($waarde);
    $getal = (float)$waarde;
    switch (strtolower(substr($waarde, -1))) {
        case 'g': $getal *= 1024;
        case 'm': $getal *= 1024;
        case 'k': $getal *= 1024;
    }
    return (int)$getal;
}
// Werkelijke uploadgrens = de kleinste van onze eigen grens en die van de server
$heroVideoMaxBytes = min(
    BB_HERO_VIDEO_MAX_MB * 1024 * 1024,
    admin_ini_bytes((string)ini_get('upload_max_filesize')) ?: PHP_INT_MAX,
    admin_ini_bytes((string)ini_get('post_max_size')) ?: PHP_INT_MAX
);

// Is dit echt een MP4/MOV- of WebM-bestand? (eerste bytes controleren, niet alleen de extensie)
function admin_is_video(string $pad, string $ext): bool {
    $kop = @file_get_contents($pad, false, null, 0, 16);
    if ($kop === false || strlen($kop) < 12) {
        return false;
    }
    if ($ext === 'webm') {
        return substr($kop, 0, 4) === "\x1A\x45\xDF\xA3";
    }
    return substr($kop, 4, 4) === 'ftyp'; // MP4 / M4V / MOV (ISO base media)
}

// Foto's kunnen pas als de kolom `soort` bestaat (tweede versie van de migratie)
$heroFotoKolommen = $heroVideoTabel && bb_hero_fotos_beschikbaar($pdo);
$heroFotoMaxBytes = min(
    BB_HERO_FOTO_MAX_MB * 1024 * 1024,
    admin_ini_bytes((string)ini_get('upload_max_filesize')) ?: PHP_INT_MAX,
    admin_ini_bytes((string)ini_get('post_max_size')) ?: PHP_INT_MAX
);

// Upload: video (mp4/m4v/webm) of foto (jpg/png/webp), herkend aan de extensie én de inhoud
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['hero_media']) && $csrfValid) {
    $bestand = $_FILES['hero_media'];
    $ext = strtolower(pathinfo((string)$bestand['name'], PATHINFO_EXTENSION));
    $isFoto = in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true);
    $isVideo = in_array($ext, ['mp4', 'm4v', 'webm'], true);
    $maxBytes = $isFoto ? $heroFotoMaxBytes : $heroVideoMaxBytes;
    $maxTekst = round($maxBytes / 1048576) . ' MB';
    if (!$heroVideoTabel) {
        $video_msg = admin_fout('De tabel hero_videos bestaat nog niet. Voer eerst sql/hero_videos_migratie.sql uit.');
    } elseif ((int)$bestand['error'] === UPLOAD_ERR_INI_SIZE || (int)$bestand['error'] === UPLOAD_ERR_FORM_SIZE) {
        $video_msg = admin_fout('Het bestand is te groot voor de server (max. ' . round(min($heroVideoMaxBytes, admin_ini_bytes((string)ini_get('upload_max_filesize')) ?: PHP_INT_MAX) / 1048576) . ' MB).');
    } elseif ((int)$bestand['error'] !== UPLOAD_ERR_OK) {
        $video_msg = admin_fout('Fout bij het uploaden (code ' . (int)$bestand['error'] . ').');
    } elseif (!$isFoto && !$isVideo) {
        $video_msg = admin_fout('Alleen video\'s (MP4, WebM) of foto\'s (JPG, PNG, WEBP) zijn toegestaan.');
    } elseif ($isFoto && !$heroFotoKolommen) {
        $video_msg = admin_fout('Voor foto\'s moet sql/hero_videos_migratie.sql opnieuw uitgevoerd worden (nieuwe kolommen soort en duur_sec).');
    } elseif ($bestand['size'] <= 0 || $bestand['size'] > $maxBytes) {
        $video_msg = admin_fout(($isFoto ? 'De foto' : 'De video') . ' is te groot (max. ' . $maxTekst . ').');
    } elseif ($isVideo && !admin_is_video($bestand['tmp_name'], $ext)) {
        $video_msg = admin_fout('Dit bestand is geen geldige MP4- of WebM-video.');
    } elseif ($isFoto && (!($imgInfo = @getimagesize($bestand['tmp_name'])) || !in_array($imgInfo['mime'], ['image/jpeg', 'image/png', 'image/webp'], true))) {
        $video_msg = admin_fout('Dit bestand is geen geldige JPG-, PNG- of WEBP-afbeelding.');
    } else {
        $relMap = $isFoto ? BB_HERO_FOTO_MAP : BB_HERO_VIDEO_MAP;
        $map = __DIR__ . '/../' . $relMap;
        if (!is_dir($map)) {
            mkdir($map, 0755, true);
        }
        $basis = preg_replace('/[^A-Za-z0-9_-]/', '_', pathinfo((string)$bestand['name'], PATHINFO_FILENAME));
        $basis = substr($basis !== '' ? $basis : ($isFoto ? 'foto' : 'video'), 0, 80);
        $doelExt = $ext === 'm4v' ? 'mp4' : ($ext === 'jpeg' ? 'jpg' : $ext);
        $naam = time() . '_' . $basis . '.' . $doelExt;
        if (move_uploaded_file($bestand['tmp_name'], $map . $naam)) {
            if ($isFoto) {
                // Schermvullend: max. 2400 px breed (scherp op grote schermen) + lichte .webp-variant
                bb_verklein_afbeelding($map . $naam, 2400);
                bb_convert_to_webp($map . $naam);
            }
            // Nieuw item achteraan in de volgorde
            $volgende = (int)$pdo->query("SELECT COALESCE(MAX(volgorde), 0) + 1 FROM hero_videos WHERE verwijderd = 0")->fetchColumn();
            $grootte = (int)(@filesize($map . $naam) ?: $bestand['size']);
            if ($heroFotoKolommen) {
                $pdo->prepare("INSERT INTO hero_videos (soort, file_path, originele_naam, grootte_bytes, volgorde, actief) VALUES (?, ?, ?, ?, ?, 1)")
                    ->execute([$isFoto ? 'foto' : 'video', $relMap . $naam, mb_substr((string)$bestand['name'], 0, 255), $grootte, $volgende]);
            } else {
                $pdo->prepare("INSERT INTO hero_videos (file_path, originele_naam, grootte_bytes, volgorde, actief) VALUES (?, ?, ?, ?, 1)")
                    ->execute([$relMap . $naam, mb_substr((string)$bestand['name'], 0, 255), $grootte, $volgende]);
            }
            $video_msg = admin_ok(($isFoto ? 'Foto' : 'Video') . ' toegevoegd! Staat nu bovenaan de homepagina.');
        } else {
            $video_msg = admin_fout('Het bestand kon niet opgeslagen worden op de server.');
        }
    }
}

// Volgorde / actief (en voor foto's: toontijd) bijwerken
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_hero_video']) && $csrfValid && $heroVideoTabel) {
    $id = (int)$_POST['update_hero_video'];
    $volgorde = max(0, min(999, (int)($_POST['volgorde'] ?? 0)));
    $actief = isset($_POST['actief']) ? 1 : 0;
    if ($heroFotoKolommen && isset($_POST['duur_sec'])) {
        $duur = max(2, min(60, (int)$_POST['duur_sec']));
        $pdo->prepare("UPDATE hero_videos SET volgorde = ?, actief = ?, duur_sec = ? WHERE id = ? AND verwijderd = 0")->execute([$volgorde, $actief, $duur, $id]);
    } else {
        $pdo->prepare("UPDATE hero_videos SET volgorde = ?, actief = ? WHERE id = ? AND verwijderd = 0")->execute([$volgorde, $actief, $id]);
    }
    $video_msg = admin_ok('Bijgewerkt.');
}

// Verwijderen: bestand(en) wissen + rij als verwijderd markeren (geen DELETE)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_hero_video']) && $csrfValid && $heroVideoTabel) {
    $id = (int)$_POST['delete_hero_video'];
    $stmt = $pdo->prepare("SELECT file_path FROM hero_videos WHERE id = ? AND verwijderd = 0");
    $stmt->execute([$id]);
    $item = $stmt->fetch();
    if ($item) {
        $pad = (string)$item['file_path'];
        if (strpos($pad, BB_HERO_VIDEO_MAP) === 0 || strpos($pad, BB_HERO_FOTO_MAP) === 0) {
            if (is_file(__DIR__ . '/../' . $pad)) {
                @unlink(__DIR__ . '/../' . $pad);
            }
            $webp = bb_webp_sibling_pad($pad); // foto's hebben ook een .webp-variant
            if ($webp !== null && is_file(__DIR__ . '/../' . $webp)) {
                @unlink(__DIR__ . '/../' . $webp);
            }
        }
        $pdo->prepare("UPDATE hero_videos SET verwijderd = 1, actief = 0 WHERE id = ?")->execute([$id]);
        $video_msg = admin_ok('Verwijderd.');
    }
}

$admin_hero_videos = bb_hero_videos($pdo, false);

// Welke sectie staat standaard open?
$beschikbareSecties = ['overzicht', 'bestellingen', 'wachtlijst', 'blokkeringen', 'fotos', 'reviews', 'faq'];
if ($isVolledigeAdmin) {
    $beschikbareSecties = array_merge($beschikbareSecties, ['products', 'pakketten', 'klanten', 'kortingscodes', 'nieuwsbrief']);
}
$actieveSectie = in_array($_GET['section'] ?? '', $beschikbareSecties, true) ? $_GET['section'] : 'overzicht';
function admin_sectie_klasse($id) {
    global $actieveSectie;
    return $actieveSectie === $id ? ' class="active"' : '';
}
?>
<!DOCTYPE html>
<html lang="nl-BE">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Beheer - Beam &amp; Bass</title>
    <link rel="icon" type="image/jpeg" href="../image/website-icon.jpg">
    <link rel="stylesheet" href="admin.css?v=<?php echo filemtime(__DIR__ . '/admin.css'); ?>">
</head>
<body class="admin-zijbalk">

<header>
    <nav>
        <div data-bb-action="showSection" data-section="overzicht">Overzicht</div>
        <div data-bb-action="showSection" data-section="bestellingen">Bestellingen</div>
        <div data-bb-action="showSection" data-section="wachtlijst">Wachtlijst<?php if ($wachtlijstWachtend > 0): ?> <span class="nav-badge"><?php echo $wachtlijstWachtend; ?></span><?php endif; ?></div>
        <?php if ($isVolledigeAdmin): ?>
            <div data-bb-action="showSection" data-section="products">Producten</div>
            <div data-bb-action="showSection" data-section="pakketten">Pakketten</div>
            <div data-bb-action="showSection" data-section="klanten">Klanten</div>
            <div data-bb-action="showSection" data-section="kortingscodes">Kortingscodes</div>
            <div data-bb-action="showSection" data-section="nieuwsbrief">Nieuwsbrief</div>
        <?php endif; ?>
        <div data-bb-action="showSection" data-section="blokkeringen">Blokkeringen</div>
        <div data-bb-action="showSection" data-section="fotos">Foto's</div>
        <div data-bb-action="showSection" data-section="reviews">Reviews</div>
        <div data-bb-action="showSection" data-section="faq">FAQ<?php if ($faqOnbeantwoord > 0): ?> <span class="nav-badge"><?php echo $faqOnbeantwoord; ?></span><?php endif; ?></div>
        <a href="beveiliging.php" class="nav-link">2FA</a>
    </nav>
    <div class="header-meta">
        Ingelogd als <strong><?php echo htmlspecialchars($_SESSION['user_naam'] ?? 'beheerder'); ?></strong>
        — rol: <span class="accent"><?php echo htmlspecialchars($adminRol); ?></span>
        &nbsp;·&nbsp; <a href="../index.php">&larr; terug naar de website</a>
    </div>
</header>

<?php echo $flash; ?>
<?php echo $message; ?>

<?php
require __DIR__ . '/sections/overzicht.php';
require __DIR__ . '/sections/bestellingen.php';
require __DIR__ . '/sections/wachtlijst.php';
if ($isVolledigeAdmin) {
    require __DIR__ . '/sections/producten.php';
    require __DIR__ . '/sections/pakketten.php';
    require __DIR__ . '/sections/klanten.php';
    require __DIR__ . '/sections/kortingscodes.php';
    require __DIR__ . '/sections/nieuwsbrief.php';
}
require __DIR__ . '/sections/blokkeringen.php';
require __DIR__ . '/sections/fotos.php';
require __DIR__ . '/sections/reviews.php';
require __DIR__ . '/sections/faq.php';
?>

<script src="../js/admin-dashboard.php" defer></script>
<script src="../js/bb-events.js?v=<?php echo filemtime(__DIR__ . '/../js/bb-events.js'); ?>" defer></script>
</body>
</html>
