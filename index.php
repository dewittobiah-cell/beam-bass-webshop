<?php
// ============================================================================
// Beam & Bass — Licht & Geluid verhuur (webshop).
// Refactor: de logica zit in includes/ (bootstrap, auth, cart, head) en de
// JavaScript (podium-visualizer + shop-UI) in js/visualizer.js.
// ============================================================================
require_once __DIR__ . '/includes/bootstrap.php';
// Producten ophalen (inclusief p.foto); soft-deleted producten nooit tonen
$productNietVerwijderd = bb_niet_verwijderd($pdo, 'products', 'p');
$sql = "SELECT 
    p.id,
    p.naam, 
    p.beschrijving, 
    p.prijs, 
    p.favoriet,
    p.weergave_volgorde,
    p.foto,
    p.weergeven,
    COALESCE(SUM(s.aantal), 0) AS aantal_in_stock, 
    t.type_naam,
    COALESCE(p.visual_role, t.visual_role) AS visual_role,
    COALESCE(p.visual_max_display, t.visual_max_display) AS visual_max_display
FROM products p
LEFT JOIN product_types t ON p.type_id = t.id
LEFT JOIN product_stock s ON p.id = s.product_id
WHERE $productNietVerwijderd
GROUP BY 
    p.id, 
    p.naam, 
    p.beschrijving, 
    p.prijs, 
    p.favoriet,
    p.weergave_volgorde,
    p.foto,
    p.weergeven,
    t.type_naam,
    t.type_volgorde,
    t.visual_role,
    t.visual_max_display,
    p.visual_role,
    p.visual_max_display
HAVING aantal_in_stock > 0 OR p.weergeven = 1
ORDER BY
    t.type_volgorde ASC,
    aantal_in_stock DESC,
    p.weergave_volgorde ASC,
    p.favoriet DESC,
    p.naam ASC;";

$stmt = $pdo->query($sql);
$products = $stmt->fetchAll();

// Producten van dezelfde categorie bij elkaar houden, anders verschijnt die categorie twee keer
$perCategorie = [];
foreach ($products as $productRij) {
    $perCategorie[$productRij['type_naam']][] = $productRij;
}
$products = array_merge(...array_values($perCategorie));

// Productfoto: .webp-variant gebruiken als die bestaat (lichter), anders het origineel
foreach ($products as &$productRij) {
    $fotoNaam = (string)($productRij['foto'] ?? '');
    if ($fotoNaam !== '' && strpos($fotoNaam, '/') === false) {
        $productRij['foto'] = basename(bb_image_src('image/products/' . $fotoNaam));
    }
}
unset($productRij);

// Haal foto's van voorgaande evenementen op (verwijderde of ontbrekende bestanden overslaan)
$stmt_photos = $pdo->query("SELECT * FROM events_photos WHERE " . bb_niet_verwijderd($pdo, 'events_photos') . " ORDER BY uploaded_at DESC");
$events_photos = array_values(array_filter($stmt_photos->fetchAll(), fn($ph) => is_file(__DIR__ . '/' . $ph['file_path'])));

// Achtergrond voor de hero: video's en foto's (dashboard > Foto's); leeg = standaardfoto
$heroVideos = bb_hero_videos($pdo, true);

// POPULAIRE SETS: actieve pakketten ophalen (beheerbaar via admin/dashboard.php)
$popularSets = [];
try {
    $stmtSets = $pdo->query("SELECT * FROM packages WHERE actief = 1 AND " . bb_niet_verwijderd($pdo, 'packages') . " ORDER BY volgorde ASC, id ASC");
    $setRows = $stmtSets->fetchAll();
    if (!empty($setRows)) {
        $setIds = array_map(fn($sp) => (int)$sp['id'], $setRows);
        $setInSql = implode(',', array_fill(0, count($setIds), '?'));
        $stmtSetItems = $pdo->prepare("
            SELECT pi.package_id, pi.product_id, pi.aantal,
                p.naam AS product_naam,
                p.prijs AS product_prijs,
                COALESCE(p.visual_role, t.visual_role) AS visual_role,
                COALESCE(SUM(s.aantal), 0) AS aantal_in_stock
            FROM package_items pi
            JOIN products p ON p.id = pi.product_id
            LEFT JOIN product_types t ON p.type_id = t.id
            LEFT JOIN product_stock s ON s.product_id = p.id
            WHERE pi.package_id IN ($setInSql) AND pi.aantal > 0 AND $productNietVerwijderd
            GROUP BY pi.package_id, pi.product_id, pi.aantal, p.naam, p.prijs, p.visual_role, t.visual_role
            ORDER BY pi.id ASC
        ");
        $stmtSetItems->execute($setIds);
        $setItemsMap = [];
        foreach ($stmtSetItems->fetchAll() as $setItem) {
            $setItemsMap[(int)$setItem['package_id']][] = [
                'product_id' => (int)$setItem['product_id'],
                'aantal' => (int)$setItem['aantal'],
                'label' => $setItem['product_naam'],
                'role' => $setItem['visual_role'],
                'unitPrice' => (float)$setItem['product_prijs'],
                'stock' => (int)$setItem['aantal_in_stock'],
            ];
        }
        foreach ($setRows as $setRow) {
            $popularSets[] = [
                'key' => 'pakket_' . (int)$setRow['id'],
                'icon' => (string)$setRow['icoon'],
                'naam' => $setRow['naam'],
                'omschrijving' => (string)($setRow['beschrijving'] ?? ''),
                'vaste_prijs' => $setRow['vaste_prijs'] !== null ? (float)$setRow['vaste_prijs'] : null,
                'max_personen' => !empty($setRow['max_personen']) ? (int)$setRow['max_personen'] : null,
                'items' => $setItemsMap[(int)$setRow['id']] ?? [],
            ];
        }
    }
} catch (\PDOException $e) {
    // Tabellen bestaan nog niet (sql/packages_migratie.sql nog niet uitgevoerd)
    error_log('Pakketten ophalen mislukt: ' . $e->getMessage());
}


// REVIEWS OPHALEN & OPSLAAN
$review_message = "";
// Statusmelding die onderaan de pagina (na het laden van de DOM) via showToast() getoond wordt.
// Gebruikt i.p.v. echo "<script>alert(...)</script>" zodat er nooit output vóór <!DOCTYPE html> staat.
$toastNotification = null;
// Eenmalige melding na een redirect (bv. na het aanklikken van een bevestigingslink)
if (!empty($_SESSION['bb_toast_flash']) && is_array($_SESSION['bb_toast_flash'])) {
    $toastNotification = $_SESSION['bb_toast_flash'];
    unset($_SESSION['bb_toast_flash']);
}
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['submit_review']) && $csrfValid) {
    $rev_naam = trim($_POST['review_naam'] ?? '');
    $rev_sterren = (int)($_POST['review_sterren'] ?? 5);
    $rev_bericht = trim($_POST['review_bericht'] ?? '');

    // Honeypot: het veld 'website' is voor mensen onzichtbaar; bots vullen het in
    if (!empty($_POST['website'])) {
        $review_message = "Bedankt voor je review! Na controle wordt deze op de website geplaatst.";
    } elseif (!bb_rate_limit($pdo, 'review_' . bb_client_ip(), 3, 3600)) {
        $review_message = "Je hebt recent al een review geplaatst. Bedankt!";
    } elseif ($rev_naam !== '' && $rev_bericht !== '' && $rev_sterren >= 1 && $rev_sterren <= 5) {
        try {
            $stmt_rev = $pdo->prepare("INSERT INTO reviews (klant_naam, sterren, bericht, goedgekeurd) VALUES (?, ?, ?, 0)");
            $stmt_rev->execute([bb_kort_in($rev_naam, 100), $rev_sterren, bb_kort_in($rev_bericht, 2000)]);
            $review_message = "Bedankt voor je review! Na controle wordt deze op de website geplaatst.";
        } catch (Exception $e) {
            error_log('Review opslaan mislukt: ' . $e->getMessage());
            $review_message = "Er ging iets mis bij het opslaan van je review.";
        }
    } else {
        $review_message = "Vul alle velden correct in.";
    }
}

// FAQ: vraag van een bezoeker opslaan (beantwoorden in dashboard > FAQ), daarna PRG
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['submit_faq_vraag']) && $csrfValid) {
    // is_string(): een array als invoer wordt een lege string
    $faqNaam = mb_substr(trim(is_string($_POST['faq_naam'] ?? null) ? $_POST['faq_naam'] : ''), 0, 100);
    $faqVraag = trim(is_string($_POST['faq_vraag'] ?? null) ? $_POST['faq_vraag'] : '');
    $faqLengte = mb_strlen($faqVraag);
    if ($faqLengte < 5 || $faqLengte > 500) {
        $_SESSION['bb_toast_flash'] = ['type' => 'error', 'message' => 'Typ een vraag van 5 tot 500 tekens.'];
    } elseif (!bb_rate_limit($pdo, 'faq_' . bb_client_ip(), 3, 3600)) {
        $_SESSION['bb_toast_flash'] = ['type' => 'success', 'message' => 'Je hebt recent al een vraag gesteld. Bedankt!'];
    } else {
        try {
            $pdo->prepare("INSERT INTO faq_vragen (naam, vraag) VALUES (?, ?)")->execute([$faqNaam !== '' ? $faqNaam : null, $faqVraag]);
            $_SESSION['bb_toast_flash'] = ['type' => 'success', 'message' => 'Bedankt voor je vraag! We beantwoorden ze zo snel mogelijk in onze FAQ.'];
        } catch (\PDOException $e) {
            error_log('FAQ-vraag opslaan mislukt: ' . $e->getMessage());
            $_SESSION['bb_toast_flash'] = ['type' => 'error', 'message' => 'Er ging iets mis bij het versturen van je vraag.'];
        }
    }
    header('Location: ' . bb_pagina_url('huren') . '#faq');
    exit;
}

// FAQ: beantwoorde en gepubliceerde vragen (tabel bestaat pas na sql/faq_en_pakketpersonen_migratie.sql)
$faqGepubliceerd = [];
try {
    $faqGepubliceerd = $pdo->query("SELECT vraag, antwoord FROM faq_vragen WHERE zichtbaar = 1 AND verwijderd = 0 AND antwoord IS NOT NULL AND antwoord <> '' ORDER BY beantwoord_op ASC, id ASC")->fetchAll();
} catch (\PDOException $e) {
    error_log('FAQ ophalen mislukt: ' . $e->getMessage());
}

// Alleen goedgekeurde reviews ophalen voor weergave
$reviews = [];
try {
    $stmt_get_rev = $pdo->query("SELECT * FROM reviews WHERE goedgekeurd = 1 AND " . bb_niet_verwijderd($pdo, 'reviews') . " ORDER BY created_at DESC LIMIT 50");
    $reviews = $stmt_get_rev->fetchAll();
} catch (Exception $e) {
    error_log('Reviews ophalen mislukt: ' . $e->getMessage());
}

// Reviewsamenvatting voor de homepage en de winkelwagen: gemiddelde score en
// één korte, goede review om naast de bestelknop te tonen
$bbReviewGemiddelde = null;
$bbReviewUitgelicht = null;
if (!empty($reviews)) {
    $bbReviewGemiddelde = array_sum(array_map(fn($r) => (int)$r['sterren'], $reviews)) / count($reviews);
    foreach ($reviews as $rev) {
        if ((int)$rev['sterren'] >= 4 && mb_strlen((string)$rev['bericht']) <= 220) {
            $bbReviewUitgelicht = $rev;
            break;
        }
    }
}

// Laagste dagprijs van een complete set, voor "sets vanaf € X" op de homepage.
// Vaste pakketprijs als die er is, anders de som van de producten in de set.
$bbSetVanafPrijs = null;
foreach ($popularSets as $set) {
    $setPrijs = $set['vaste_prijs'];
    if ($setPrijs === null) {
        $setPrijs = 0.0;
        foreach ($set['items'] as $setItem) {
            $setPrijs += $setItem['unitPrice'] * $setItem['aantal'];
        }
    }
    if ($setPrijs > 0 && ($bbSetVanafPrijs === null || $setPrijs < $bbSetVanafPrijs)) {
        $bbSetVanafPrijs = $setPrijs;
    }
}

// ============================================================================
// PAGINA'S: elke sectie heeft een eigen adres (index.php?pagina=...), met een
// eigen <title>, beschrijving en canonical. Zo kan Google "Huren" of "Over ons"
// apart tonen. Wisselen tussen secties blijft zonder herladen (js/visualizer.js
// past de URL aan); oude #-links blijven werken.
// ============================================================================
$bbPaginas = [
    'home' => [
        'sectie' => 'home',
        'titel' => 'Beam & Bass - Licht & geluid verhuur',
        'beschrijving' => 'Professionele licht- en geluidsverhuur in Hasselt en Limburg voor elk evenement. Van speakers tot moving heads: wij leveren en bouwen op bij jou op locatie.',
    ],
    'huren' => [
        'sectie' => 'huren',
        'titel' => 'Licht & geluid huren - Beam & Bass',
        'beschrijving' => 'Stel je eigen set samen uit ons volledige assortiment en zie meteen hoe die op het podium staat. Elke combinatie kan, met prijzen per dag inclusief btw, levering en opbouw.',
    ],
    'assortiment' => [
        'sectie' => 'assortiment',
        'titel' => 'Volledig assortiment - Beam & Bass',
        'beschrijving' => 'Alle speakers, DJ-sets, lichten, rookmachines en statieven die je bij Beam & Bass kunt huren, per categorie en met dagprijs.',
    ],
    'over-ons' => [
        'sectie' => 'over-ons',
        'titel' => 'Over ons - Beam & Bass',
        'beschrijving' => 'Beam & Bass is een licht- en geluidsverhuur uit Hasselt. We leveren, bouwen op en breken af, overal in Vlaanderen.',
    ],
    'contact' => [
        'sectie' => 'CONTACTEER-ONS',
        'titel' => 'Contact - Beam & Bass',
        'beschrijving' => 'Vraag advies over je opstelling. Bel, mail of stuur een WhatsApp-bericht, elke dag van 10 tot 22 uur.',
    ],
];
$bbPagina = (string)($_GET['pagina'] ?? 'home');
if (!isset($bbPaginas[$bbPagina])) {
    $bbPagina = 'home';
}
$bbActieveSectie = $bbPaginas[$bbPagina]['sectie'];

// Attributen voor een <section>: actief bij laden + slug/titel voor de URL in JS
function bb_sectie_attr(string $slug): string {
    global $bbPaginas, $bbPagina;
    $p = $bbPaginas[$slug];
    return 'id="' . htmlspecialchars($p['sectie']) . '"'
        . ($slug === $bbPagina ? ' class="active"' : '')
        . ' data-pagina="' . htmlspecialchars($slug) . '"'
        . ' data-titel="' . htmlspecialchars($p['titel']) . '"';
}

// Hoofdtitel van een sectie: <h1> voor de pagina die geladen wordt, anders <h2>
// met dezelfde opmaak. Zo heeft elke pagina precies één <h1>.
function bb_sectie_kop(string $slug, string $html): string {
    global $bbPagina;
    $tag = ($slug === $bbPagina) ? 'h1' : 'h2';
    return "<$tag class=\"sectie-titel\">$html</$tag>";
}

// Interne link naar een pagina (echte href voor zoekmachines, JS wisselt zonder herladen)
function bb_pagina_url(string $slug): string {
    return $slug === 'home' ? 'index.php' : 'index.php?pagina=' . rawurlencode($slug);
}

// ============================================================================
// WACHTLIJST (uitverkocht): bezoeker laat e-mail achter om verwittigd te
// worden zodra een product terug op voorraad is.
// ============================================================================
// ============================================================================
// DOUBLE OPT-IN: links uit de bevestigingsmails van nieuwsbrief en wachtlijst
//   index.php?nieuwsbrief=bevestig&t=<token>  -> inschrijving activeren
//   index.php?nieuwsbrief=uit&t=<token>       -> uitschrijven (link in elke nieuwsbrief)
//   index.php?wachtlijst=bevestig&t=<token>   -> wachtlijstinschrijving bevestigen
// Na verwerking een redirect zonder token in de URL (melding via de sessie).
// ============================================================================
$bbOptinToken = (isset($_GET['t']) && is_string($_GET['t']) && preg_match('/^[a-f0-9]{64}$/', $_GET['t'])) ? $_GET['t'] : null;
if ($bbOptinToken !== null && (isset($_GET['nieuwsbrief']) || isset($_GET['wachtlijst']))) {
    $bbOptinMelding = ['type' => 'error', 'message' => 'Deze link is ongeldig of al gebruikt.'];
    try {
        if (($_GET['nieuwsbrief'] ?? '') === 'bevestig' && bb_kolom_bestaat($pdo, 'newsletter_subscribers', 'token')) {
            $st = $pdo->prepare("UPDATE newsletter_subscribers SET bevestigd = 1, actief = 1 WHERE token = ? AND " . bb_niet_verwijderd($pdo, 'newsletter_subscribers'));
            $st->execute([$bbOptinToken]);
            $chk = $pdo->prepare("SELECT COUNT(*) FROM newsletter_subscribers WHERE token = ? AND bevestigd = 1");
            $chk->execute([$bbOptinToken]);
            if ((int)$chk->fetchColumn() > 0) {
                $bbOptinMelding = ['type' => 'success', 'message' => 'Je inschrijving voor de nieuwsbrief is bevestigd. Bedankt!'];
            }
        } elseif (($_GET['nieuwsbrief'] ?? '') === 'uit' && bb_kolom_bestaat($pdo, 'newsletter_subscribers', 'token')) {
            $chk = $pdo->prepare("SELECT COUNT(*) FROM newsletter_subscribers WHERE token = ?");
            $chk->execute([$bbOptinToken]);
            if ((int)$chk->fetchColumn() > 0) {
                $pdo->prepare("UPDATE newsletter_subscribers SET actief = 0 WHERE token = ?")->execute([$bbOptinToken]);
                $bbOptinMelding = ['type' => 'success', 'message' => 'Je bent uitgeschreven voor de nieuwsbrief. Je ontvangt geen nieuwsbrieven meer.'];
            }
        } elseif (($_GET['wachtlijst'] ?? '') === 'bevestig' && bb_kolom_bestaat($pdo, 'stock_waitlist', 'token')) {
            $chk = $pdo->prepare("SELECT COUNT(*) FROM stock_waitlist WHERE token = ?");
            $chk->execute([$bbOptinToken]);
            if ((int)$chk->fetchColumn() > 0) {
                $pdo->prepare("UPDATE stock_waitlist SET bevestigd = 1 WHERE token = ?")->execute([$bbOptinToken]);
                $bbOptinMelding = ['type' => 'success', 'message' => 'Bevestigd! We mailen je zodra het product terug beschikbaar is.'];
            }
        }
    } catch (\PDOException $e) {
        error_log('Opt-in-link verwerken mislukt: ' . $e->getMessage());
    }
    $_SESSION['bb_toast_flash'] = $bbOptinMelding;
    header('Location: index.php');
    exit;
}

// Bevestigingsmail voor nieuwsbrief/wachtlijst (max. 3 per uur per adres)
function bb_optin_mail(PDO $pdo, string $email, string $onderwerp, string $uitleg, string $link): void {
    if (!bb_rate_limit($pdo, 'optinmail_' . hash('sha256', strtolower($email)), 3, 3600)) {
        return;
    }
    $body = "Hallo,\n\n$uitleg\n\nKlik op deze link om te bevestigen:\n$link\n\n"
        . "Heb je dit niet zelf aangevraagd? Dan mag je deze mail negeren: zonder bevestiging sturen we je niets.\n\n"
        . "Met vriendelijke groet,\nBeam & Bass";
    if (!bb_mail($email, $onderwerp, $body)) {
        error_log('Bevestigingsmail (opt-in) mislukt');
    }
}

$waitlist_message = "";
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['waitlist_submit']) && $csrfValid) {
    $wl_email = filter_var(trim((string)($_POST['waitlist_email'] ?? '')), FILTER_VALIDATE_EMAIL);
    $wl_product = (int)($_POST['waitlist_product_id'] ?? 0);
    if ($wl_email === false || $wl_product <= 0) {
        $waitlist_message = "Vul een geldig e-mailadres in.";
    } elseif (!bb_rate_limit($pdo, 'waitlist_' . bb_client_ip(), 5, 3600)) {
        $waitlist_message = "Je hebt recent al een melding aangevraagd. Bedankt!";
    } else {
        try {
            $wlOptin = bb_kolom_bestaat($pdo, 'stock_waitlist', 'bevestigd') && bb_kolom_bestaat($pdo, 'stock_waitlist', 'token');
            // Ingelogd met hetzelfde (al bevestigde) e-mailadres: geen extra bevestiging nodig
            $wlEigenAdres = isset($_SESSION['user_id']) && strcasecmp((string)($_SESSION['user_email'] ?? ''), $wl_email) === 0;
            if ($wlOptin) {
                // Double opt-in: pas na het klikken op de link in de mail komt het
                // adres echt op de wachtlijst (anders kan iedereen andermans adres opgeven)
                $wlToken = bb_token();
                $stmt_wl = $pdo->prepare("
                    INSERT INTO stock_waitlist (product_id, email, bevestigd, token) VALUES (?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE notified = 0,
                        bevestigd = IF(bevestigd = 1, 1, VALUES(bevestigd)),
                        token = IF(bevestigd = 1, token, VALUES(token))
                ");
                $stmt_wl->execute([$wl_product, $wl_email, $wlEigenAdres ? 1 : 0, $wlToken]);
                $stWl = $pdo->prepare("SELECT bevestigd, token FROM stock_waitlist WHERE product_id = ? AND email = ?");
                $stWl->execute([$wl_product, $wl_email]);
                $wlRij = $stWl->fetch();
                if ($wlRij && !(int)$wlRij['bevestigd']) {
                    bb_optin_mail($pdo, $wl_email, 'Bevestig je voorraadmelding - Beam & Bass',
                        'Je vroeg om een mail zodra een product bij Beam & Bass terug beschikbaar is.',
                        BB_BASE_URL . 'index.php?wachtlijst=bevestig&t=' . $wlRij['token']);
                    $waitlist_message = "Bijna klaar! Bevestig je melding via de link in je mailbox.";
                } else {
                    $waitlist_message = "Top! We verwittigen je via e-mail zodra dit product terug beschikbaar is.";
                }
            } else {
                // Wie zich opnieuw inschrijft nadat hij al eens verwittigd werd, komt
                // terug op de wachtlijst (notified weer 0).
                if (bb_kolom_bestaat($pdo, 'stock_waitlist', 'notified')) {
                    $stmt_wl = $pdo->prepare("INSERT INTO stock_waitlist (product_id, email) VALUES (?, ?) ON DUPLICATE KEY UPDATE notified = 0");
                } else {
                    $stmt_wl = $pdo->prepare("INSERT IGNORE INTO stock_waitlist (product_id, email) VALUES (?, ?)");
                }
                $stmt_wl->execute([$wl_product, $wl_email]);
                $waitlist_message = "Top! We verwittigen je via e-mail zodra dit product terug beschikbaar is.";
            }
        } catch (\PDOException $e) {
            // Tabel bestaat (nog) niet — melding alsnog tonen zodat de UX niet breekt
            error_log('Wachtlijst opslaan mislukt: ' . $e->getMessage());
            $waitlist_message = "Top! We verwittigen je zodra dit product terug beschikbaar is.";
        }
    }
}

// ============================================================================
// NIEUWSBRIEF: e-mailadres inschrijven voor updates (GDPR: expliciete toestemming).
// ============================================================================
$newsletter_message = "";
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['newsletter_submit']) && $csrfValid) {
    $nl_email = filter_var(trim((string)($_POST['newsletter_email'] ?? '')), FILTER_VALIDATE_EMAIL);
    if ($nl_email === false) {
        $newsletter_message = "Vul een geldig e-mailadres in.";
    } elseif (!bb_rate_limit($pdo, 'newsletter_' . bb_client_ip(), 3, 3600)) {
        $newsletter_message = "Je hebt je recent al ingeschreven. Bedankt!";
    } else {
        try {
            if (bb_kolom_bestaat($pdo, 'newsletter_subscribers', 'bevestigd') && bb_kolom_bestaat($pdo, 'newsletter_subscribers', 'token')) {
                // Double opt-in (GDPR): inschrijving pas actief na klikken op de
                // link in de bevestigingsmail. Al bevestigde, actieve inschrijvers
                // blijven ongemoeid; wie zich eerder uitschreef moet opnieuw bevestigen.
                $nlToken = bb_token();
                $stmt_nl = $pdo->prepare("
                    INSERT INTO newsletter_subscribers (email, actief, bevestigd, token) VALUES (?, 0, 0, ?)
                    ON DUPLICATE KEY UPDATE
                        bevestigd = IF(bevestigd = 1 AND actief = 1 AND verwijderd = 0, 1, 0),
                        token = IF(bevestigd = 1 AND actief = 1 AND verwijderd = 0, token, VALUES(token)),
                        actief = IF(bevestigd = 1 AND actief = 1 AND verwijderd = 0, 1, 0),
                        verwijderd = 0
                ");
                $stmt_nl->execute([$nl_email, $nlToken]);
                $stNl = $pdo->prepare("SELECT bevestigd, token FROM newsletter_subscribers WHERE email = ?");
                $stNl->execute([$nl_email]);
                $nlRij = $stNl->fetch();
                if ($nlRij && !(int)$nlRij['bevestigd']) {
                    bb_optin_mail($pdo, $nl_email, 'Bevestig je inschrijving - Beam & Bass',
                        'Je schreef je in voor de nieuwsbrief van Beam & Bass (af en toe nieuws over apparatuur, acties en tips).',
                        BB_BASE_URL . 'index.php?nieuwsbrief=bevestig&t=' . $nlRij['token']);
                }
                // Altijd dezelfde melding (verraadt niet of het adres al ingeschreven is)
                $newsletter_message = "Bijna klaar! Bevestig je inschrijving via de link in je mailbox.";
            } else {
                $stmt_nl = $pdo->prepare("INSERT INTO newsletter_subscribers (email) VALUES (?) ON DUPLICATE KEY UPDATE actief = 1");
                $stmt_nl->execute([$nl_email]);
                $newsletter_message = "Bedankt voor je inschrijving! Je ontvangt binnenkort nieuws van ons.";
            }
        } catch (\PDOException $e) {
            error_log('Nieuwsbrief inschrijving mislukt: ' . $e->getMessage());
            $newsletter_message = "Bedankt voor je inschrijving!";
        }
    }
}

// ============================================================================
// "NU OPEN / NU GESLOTEN" — berekent op basis van de openingsuren (10:00–22:00)
// of we op dit moment bereikbaar zijn. Toont een live badge in de contactsectie.
// ============================================================================
$bbNuOpen = false;
$bbNuOpenLabel = '';
{
    $nuUur = (int)date('H');
    $nuMin = (int)date('i');
    $nuSeconden = $nuUur * 3600 + $nuMin * 60;
    $openSeconden  = 10 * 3600;   // 10:00
    $dichtSeconden = 22 * 3600;   // 22:00
    if ($nuSeconden >= $openSeconden && $nuSeconden < $dichtSeconden) {
        $bbNuOpen = true;
        $bbNuOpenLabel = 'Nu open — bereikbaar tot 22:00';
    } else {
        $bbNuOpen = false;
        if ($nuSeconden < $openSeconden) {
            $bbNuOpenLabel = 'Nu gesloten — open vanaf 10:00';
        } else {
            $bbNuOpenLabel = 'Nu gesloten — morgen open vanaf 10:00';
        }
    }
}

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/cart.php';
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['contact_vraag'])) {
    if (!$csrfValid) {
        $contact_status = "Ongeldige of verlopen aanvraag. Herlaad de pagina en probeer opnieuw.";
    } else {
        $naam = trim($_POST['naam'] ?? '');
        $emailRaw = filter_var($_POST['email'] ?? '', FILTER_VALIDATE_EMAIL);
        $bericht = trim($_POST['bericht'] ?? '');

        if ($emailRaw === false) {
            $contact_status = "Vul een geldig e-mailadres in.";
        } elseif ($naam === '' || $bericht === '') {
            $contact_status = "Vul alle velden in.";
        } elseif (!bb_rate_limit($pdo, 'contact_' . bb_client_ip(), 5, 3600)) {
            // Rate-limit: voorkomt dat het formulier gebruikt wordt om de mailbox te overspoelen
            $contact_status = "Je hebt recent al een paar berichten gestuurd. Probeer het later opnieuw, of bel of WhatsApp ons.";
        } else {
            // Lengtes begrenzen (mailbody en onderwerpregel)
            $naam = bb_kort_in($naam, 100);
            $bericht = bb_kort_in($bericht, 5000);
            // Verzending via de ingebouwde PHP mail() (bb_mail in config.php).
            // From = eigen domein (SPF/DKIM); het bezoekersadres in Reply-To.
            $email_content  = "Naam: $naam\n";
            $email_content .= "E-mail: $emailRaw\n\n";
            $email_content .= "Vraag:\n$bericht\n";

            if (bb_mail(BB_MAIL_ADMIN, "Nieuwe vraag van website - Beam & Bass", $email_content, $emailRaw)) {
                // PRG: redirect zodat herladen van de pagina geen dubbele mail verstuurt.
                // Succesmelding via eenmalige sessie-flag (niet vervalsbaar via de URL).
                $_SESSION['contact_ok'] = true;
                header("Location: index.php#CONTACTEER-ONS");
                exit;
            }
            error_log('Contactformulier: mail() mislukt voor ' . $emailRaw);
            $contact_status = "Er is iets misgegaan. Probeer het later opnieuw.";
        }
    }
}

// Succesmelding tonen na de PRG-redirect (eenmalige sessie-flag)
if (!empty($_SESSION['contact_ok'])) {
    unset($_SESSION['contact_ok']);
    $contact_status = "Bedankt! Je bericht is verzonden.";
}

// Configuratie-object voor js/visualizer.js. Wordt als extern script geladen
// (js/bb-config.php), zodat er geen inline <script> in de pagina nodig is.
$_SESSION['bb_config'] = [
    'csrfToken' => csrf_token(),
    'isLoggedIn' => isset($_SESSION['user_id']),
    'cartUnavailableDates' => $cartUnavailableDates,
    'availabilityWindowDays' => (int)CART_AVAILABILITY_WINDOW_DAYS,
    'popularSets' => $popularSets,
    'orderSuccess' => !empty($orderSuccessGcalUrl),
    'orderId' => $orderSuccessOrderId ?? null,
    'toast' => $toastNotification,
    'waitlistMessage' => $waitlist_message !== '' ? $waitlist_message : null,
    'newsletterMessage' => $newsletter_message !== '' ? $newsletter_message : null,
];
?>
<!DOCTYPE html>
<html lang="nl-BE">
<?php require __DIR__ . '/includes/head.php'; ?>
<body>
<header>
	<nav class="navbar">
	  <div class="nav-left">
		  <a href="<?php echo bb_pagina_url('home'); ?>" data-bb-action="showSection" data-section="home" class="nav-brand" aria-label="Beam & Bass home">
			<img src="image/logo-header.png" alt="Beam &amp; Bass logo" class="nav-logo" width="545" height="240">
		  </a>
		  <input type="checkbox" id="menu-toggle" class="menu-toggle">
		  <label for="menu-toggle" class="hamburger">
			<span></span>
			<span></span>
			<span></span>
		  </label>
		  <ul class="nav-links">
	  		<li><a href="<?php echo bb_pagina_url('home'); ?>" data-bb-action="showSection" data-section="home">Home</a></li>
			<li><a href="<?php echo bb_pagina_url('huren'); ?>" data-bb-action="showSection" data-section="huren">Huren</a></li>
			<li><a href="<?php echo bb_pagina_url('over-ons'); ?>" data-bb-action="showSection" data-section="over-ons">Over ons</a></li>
			<li><a href="<?php echo bb_pagina_url('contact'); ?>" data-bb-action="showSection" data-section="CONTACTEER-ONS">Contact</a></li>
		</ul>
	  </div>

	  <div class="nav-right">
		  <a href="<?php echo bb_pagina_url('huren'); ?>" class="nav-cta" data-bb-action="showSection" data-section="huren" data-top>Stel je set samen</a>
		  <?php if(isset($_SESSION['user_id'])): ?>
			<div class="user-menu" id="userMenu">
				<button type="button" class="user-menu-btn" id="userMenuBtn" aria-haspopup="true" aria-controls="userDropdown" aria-expanded="false" data-bb-action="toggleUserMenu">
					<span class="user-menu-naam"><span class="user-menu-welkom">Welkom, </span><?php echo htmlspecialchars($_SESSION['user_naam']); ?></span>
					<svg class="user-menu-chevron" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"></polyline></svg>
				</button>
				<div class="user-dropdown" id="userDropdown">
					<button type="button" class="user-dropdown-item" data-bb-action="menuOpenCart">
						<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="21" r="1"></circle><circle cx="20" cy="21" r="1"></circle><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path></svg>
						Winkelwagen
						<span id="cartBadge" class="user-dropdown-badge<?php echo $cartCount > 0 ? '' : ' bb-hidden'; ?>"><?php echo $cartCount; ?></span>
					</button>
					<button type="button" class="user-dropdown-item" data-bb-action="menuOpenProfile">
						<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
						Profiel
					</button>
            <?php if (is_personeel()): ?>
					<a class="user-dropdown-item" href="admin/dashboard.php">
						<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="3" width="7" height="7"></rect><rect x="14" y="14" width="7" height="7"></rect><rect x="3" y="14" width="7" height="7"></rect></svg>
						Dashboard
					</a>
            <?php endif; ?>
					<div class="user-dropdown-divider"></div>
					<form method="POST" action="logout.php" class="user-dropdown-form">
						<?php echo csrf_field(); ?>
						<button type="submit" class="user-dropdown-item user-dropdown-logout">
							<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line></svg>
							Uitloggen
						</button>
					</form>
				</div>
			</div>
        <?php else: ?>
				<span><a href="#" data-bb-action="toggleAuthOverlay" class="nav-login-link" aria-label="Inloggen of registreren"><svg class="ic nav-login-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg><span class="nav-login-lang">Inloggen / registreren</span><span class="nav-login-kort">Inloggen</span></a></span>
        <?php endif; ?>
	  </div>
</nav>
</header>

<section <?php echo bb_sectie_attr('home'); ?>>
    <?php
    // Schermvullende hero: standaardfoto als vast beeld/terugval, daarboven de video's en
    // foto's uit het dashboard. Het eerste item staat al in de HTML; bij meerdere items
    // wisselt js/visualizer.js (initHeroMedia) ze af met een overvloeier.
    $heroFoto = bb_image_src('image/trouw-feest.png');
    $heroMedia = array_map(function ($v) {
        $src = $v['soort'] === 'foto' ? bb_image_src($v['file_path']) : $v['file_path'];
        return [
            'type' => $v['soort'],
            'src'  => $src . '?v=' . (int)@filemtime(__DIR__ . '/' . $src),
            'duur' => (int)$v['duur_sec'],
        ];
    }, $heroVideos);
    $heroEerste = $heroMedia[0] ?? null;
    ?>
    <div class="hero<?php echo $heroMedia ? ' hero-met-media' : ''; ?>"<?php if ($heroMedia): ?> data-media="<?php echo htmlspecialchars(json_encode($heroMedia, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP)); ?>"<?php endif; ?>>
        <img src="<?php echo htmlspecialchars($heroFoto); ?>" alt="Opgebouwde licht- en geluidsset op een trouwfeest" class="hero-bg" loading="eager" decoding="async">
        <?php if ($heroEerste && $heroEerste['type'] === 'video'): ?>
        <video class="hero-laag hero-laag-actief" muted autoplay playsinline preload="auto"<?php echo count($heroMedia) === 1 ? ' loop' : ''; ?>
               poster="<?php echo htmlspecialchars($heroFoto); ?>" aria-hidden="true" tabindex="-1">
            <source src="<?php echo htmlspecialchars($heroEerste['src']); ?>" type="<?php echo preg_match('/\.webm(\?|$)/i', $heroEerste['src']) ? 'video/webm' : 'video/mp4'; ?>">
        </video>
        <?php elseif ($heroEerste): ?>
        <img src="<?php echo htmlspecialchars($heroEerste['src']); ?>" alt="" class="hero-laag hero-laag-foto hero-laag-actief<?php echo count($heroMedia) === 1 ? ' hero-laag-lus' : ''; ?>" loading="eager" decoding="async" aria-hidden="true"
             data-hero-duur="<?php echo (int)$heroEerste['duur'] + 2; ?>">
        <?php endif; ?>
        <div class="hero-overlay"></div>
        <div class="hero-content">
            <?php echo bb_sectie_kop('home', 'Professioneel licht &amp; geluid voor elk feest'); ?>
            <p>Jij kiest zelf elke speaker, elk licht en elk effect — wij leveren, bouwen op en breken nadien af, gratis in heel Vlaanderen.</p>
            <?php if ($bbSetVanafPrijs !== null): ?>
            <p class="hero-prijs">Vanaf <strong>€<?php echo number_format($bbSetVanafPrijs, 2, ',', '.'); ?></strong> per dag, levering en opbouw inbegrepen.</p>
            <?php endif; ?>
            <div class="hero-ctas">
                <a href="<?php echo bb_pagina_url('huren'); ?>" class="hero-cta" data-bb-action="showSection" data-section="huren">Stel je eigen set samen</a>
                <a href="<?php echo bb_pagina_url('contact'); ?>" class="hero-cta hero-cta-secondary" data-bb-action="showSection" data-section="CONTACTEER-ONS">Vraag vrijblijvend advies</a>
            </div>
            <?php if ($bbReviewGemiddelde !== null): ?>
            <button type="button" class="hero-reviews" data-bb-action="toggleReviewOverlay">
                <span class="review-stars" aria-hidden="true">★</span>
                <?php echo number_format($bbReviewGemiddelde, 1, ',', ''); ?> / 5 uit <?php echo count($reviews); ?> review<?php echo count($reviews) === 1 ? '' : 's'; ?>
            </button>
            <?php endif; ?>
        </div>
        <button type="button" class="hero-scroll" aria-label="Scroll naar beneden">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="12" y1="4" x2="12" y2="20"></line><polyline points="5 13 12 20 19 13"></polyline></svg>
        </button>
    </div>
    <div class="trust-badges" id="home-intro">
        <span class="trust-badge"><svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg> Verzekerde activiteit</span>
        <span class="trust-badge"><svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg> Levering, opbouw &amp; afbraak inbegrepen</span>
        <span class="trust-badge"><svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg> Elke dag bereikbaar van 10 tot 22 uur</span>
        <span class="trust-badge"><svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg> Alle prijzen inclusief 21% btw</span>
    </div>

    <hr class="sectie-lijn">
    <h2 class="events-title sectie-titel">Van eerste idee tot laatste nummer geregeld</h2>
    <p class="home-lead">Van verjaardag tot fuif: wij leveren, bouwen op en breken af. Twijfel je welke opstelling bij je zaal past? We denken graag met je mee. Bel, mail of stuur een WhatsApp.</p>

    <!-- Hoe het werkt: tijdlijn met de tekst afwisselend rechts en links van de lijn (rits) -->
    <ol class="steps-grid">
        <li class="step-card">
            <span class="step-marker" aria-hidden="true"></span>
            <div class="step-body">
                <span class="step-num">01</span>
                <h3>Jij kiest zelf</h3>
                <p>Stel je set samen uit het volledige assortiment: elke speaker, elk licht en elk effect kies je zelf, in de aantallen die jij wil. Liever een kant-en-klaar pakket als startpunt? Ook dat kan.</p>
            </div>
        </li>
        <li class="step-card">
            <span class="step-marker" aria-hidden="true"></span>
            <div class="step-body">
                <span class="step-num">02</span>
                <h3>Wij leveren en bouwen op</h3>
                <p>We leveren alles op je locatie en bouwen de volledige licht- en geluidsopstelling vakkundig op.</p>
            </div>
        </li>
        <li class="step-card">
            <span class="step-marker" aria-hidden="true"></span>
            <div class="step-body">
                <span class="step-num">03</span>
                <h3>Jij feest en geniet</h3>
                <p>Jij geniet van je evenement — wij regelen licht, geluid en nadien ook de afbraak.</p>
            </div>
        </li>
    </ol>

    <!-- Reviews: de drie nieuwste, de rest staat in het reviewvenster -->
    <?php if (!empty($reviews)): ?>
    <hr class="sectie-lijn">
    <h2 class="events-title sectie-titel">Wat klanten zeggen</h2>
    <p class="review-score"><span class="review-stars" aria-hidden="true">★</span> <span><strong><?php echo number_format($bbReviewGemiddelde, 1, ',', ''); ?> op 5</strong>, gemiddeld over <?php echo count($reviews); ?> review<?php echo count($reviews) === 1 ? '' : 's'; ?></span></p>
    <div class="review-rij">
        <?php foreach (array_slice($reviews, 0, 3) as $rev): ?>
        <figure class="review-kaart">
            <span class="review-stars" role="img" aria-label="<?php echo (int)$rev['sterren']; ?> op 5 sterren"><?php echo str_repeat('★', (int)$rev['sterren']) . str_repeat('☆', 5 - (int)$rev['sterren']); ?></span>
            <blockquote><?php echo htmlspecialchars(mb_strimwidth((string)$rev['bericht'], 0, 260, '…')); ?></blockquote>
            <figcaption><?php echo htmlspecialchars($rev['klant_naam']); ?></figcaption>
        </figure>
        <?php endforeach; ?>
    </div>
    <button type="button" class="btn-secondary" data-bb-action="toggleReviewOverlay">Alle reviews lezen of er zelf een schrijven</button>
    <?php endif; ?>
    <!-- Evenementfoto's: blok alleen tonen als er foto's zijn (geen lege staat op de homepage) -->
    <?php if (!empty($events_photos)): ?>
    <hr class="sectie-lijn">
    <h2 class="events-title sectie-titel">Voorgaande evenementen</h2>
    <div class="event-photos-grid">
        <?php foreach ($events_photos as $photo): ?>
            <div class="event-photo-wrapper">
                <img src="<?php echo htmlspecialchars(bb_image_src($photo['file_path'])); ?>" alt="<?php echo htmlspecialchars(($photo['omschrijving'] ?? '') ?: 'Foto van een voormalig evenement met Beam & Bass'); ?>" class="event-photo" loading="lazy" decoding="async">
                <?php if (!empty($photo['omschrijving'])): ?><p class="event-photo-tekst"><?php echo htmlspecialchars($photo['omschrijving']); ?></p><?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- GOED OM TE WETEN (vaste info, geen gedateerd nieuws dat veroudert) -->
    <hr class="sectie-lijn">
    <h2 class="events-title sectie-titel">Goed om te weten</h2>
    <div class="news-grid">
        <article class="news-card">
            <span class="news-date">Levering</span>
            <h3>Gratis levering in heel Vlaanderen</h3>
            <p>We leveren kosteloos in heel Vlaanderen, of je nu in Hasselt, Genk, Leuven of Antwerpen feestviert. We zijn minstens 1 uur vóór de start van je evenement ter plaatse, en na afloop halen we alles op wanneer het jou past.</p>
        </article>
        <article class="news-card">
            <span class="news-date">Tip</span>
            <h3>Voeg een hazer toe voor zichtbare lichtstralen</h3>
            <p>Zonder rook blijven moving heads en lasers subtiel. Met een hazer of rookmachine worden je lichtstralen echt spectaculair.</p>
        </article>
        <article class="news-card">
            <span class="news-date">Korting</span>
            <h3>Meerdagenkorting automatisch toegepast</h3>
            <p>Elke extra huurdag kost maar 25% van de dagprijs. Huur je 2 dagen? Dan betaal je 1,25× de dagprijs. Bij 3 dagen 1,5×. De korting wordt automatisch verrekend in je winkelwagen.</p>
        </article>
    </div>

    <hr class="sectie-lijn">
    <div class="oproep">
        <div>
            <h2>Klaar om je feest samen te stellen?</h2>
            <p>Kies je set en zie je podium meteen verschijnen, of vraag ons eerst om advies.</p>
        </div>
        <div class="hero-ctas">
            <a href="<?php echo bb_pagina_url('huren'); ?>" class="hero-cta" data-bb-action="showSection" data-section="huren" data-top>Stel je set samen</a>
            <a href="<?php echo bb_pagina_url('contact'); ?>" class="hero-cta hero-cta-secondary" data-bb-action="showSection" data-section="CONTACTEER-ONS" data-top>Vraag advies</a>
        </div>
    </div>
</section>

<section <?php echo bb_sectie_attr('over-ons'); ?>>
    <?php echo bb_sectie_kop('over-ons', 'Over ons'); ?>
    <div class="over-ons-kolommen">
    <div>
    <p>Beam &amp; Bass is ontstaan uit liefde voor muziek, klank en licht. Ons doel: elk feest onvergetelijk maken met betrouwbare apparatuur en zorgeloze service.</p>
    <p>Wat begon als een fascinatie voor speakers, groeide uit tot een passie voor lichtontwerp. Om beide te combineren, startten we ons eigen verhuurbedrijf. Vanuit Hasselt leveren we vandaag licht en geluid in heel Vlaanderen.</p>
    <p>Ons uitgangspunt: <strong>jij bepaalt</strong>. Geen vaste formules, maar een assortiment waaruit je zelf elke combinatie samenstelt, van één speaker tot een volledig podium. Wil je advies? Dan denken we graag met je mee.</p>
    </div>
    <div class="trust-badges">
        <span class="trust-badge"><svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg> Verzekerde activiteit</span>
        <span class="trust-badge"><svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg> Levering, opbouw &amp; afbraak inbegrepen</span>
        <span class="trust-badge"><svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg> Elke dag bereikbaar van 10 tot 22 uur</span>
        <span class="trust-badge"><svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg> Alle prijzen inclusief 21% btw</span>
    </div>
    </div>

    <hr class="sectie-lijn">
    <div class="oproep">
        <div>
            <h2>Klaar om je feest samen te stellen?</h2>
            <p>Kies je set en zie je podium meteen verschijnen, of vraag ons eerst om advies.</p>
        </div>
        <div class="hero-ctas">
            <a href="<?php echo bb_pagina_url('huren'); ?>" class="hero-cta" data-bb-action="showSection" data-section="huren" data-top>Stel je set samen</a>
            <a href="<?php echo bb_pagina_url('contact'); ?>" class="hero-cta hero-cta-secondary" data-bb-action="showSection" data-section="CONTACTEER-ONS" data-top>Vraag advies</a>
        </div>
    </div>
</section>

<section <?php echo bb_sectie_attr('huren'); ?>>
    <?php echo bb_sectie_kop('huren', 'Stel je eigen set samen'); ?>

	<p class="huren-intro">
		Kies per categorie hoeveel speakers, lichten en effecten je wilt en zie je opstelling meteen live verschijnen.
		Liever een kant-en-klaar pakket als startpunt? <a href="#populaireSets" data-bb-action="scrollToId" data-target="populaireSets">Bekijk de populaire sets</a>.
	</p>

	<!-- BEVESTIGING NA GESLAAGDE BESTELLING (met Google Agenda-knop) -->
	<?php if (!empty($orderSuccessGcalUrl)): ?>
	<div id="orderSuccessBox" class="notice-box notice-success">
		<span class="notice-icon-lg" aria-hidden="true"><svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg></span>
		<div class="notice-body">
			<strong class="notice-title">Je bestelling is geplaatst!</strong>
			<div class="notice-text">We nemen zo snel mogelijk contact met je op. Bewaar je huurperiode meteen in je agenda:</div>
		</div>
		<a href="<?php echo htmlspecialchars($orderSuccessGcalUrl); ?>" target="_blank" rel="noopener" class="btn-gold"><svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg> Zet in Google Agenda</a>
	</div>
	<?php endif; ?>

	<!-- STAFFELKORTING: uitleg over meerdaagse huurkorting -->
	<div class="notice-box notice-info">
		<span class="notice-icon" aria-hidden="true"><svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg></span>
		<div>
			<p class="notice-lead">Meerdagenkorting: elke extra huurdag kost maar 25% van de dagprijs</p>
			<p class="notice-sub">2 dagen = 1,25× de dagprijs, 3 dagen = 1,5×, 5 dagen = 2×. Dat wordt automatisch verrekend in je winkelwagen. Alle prijzen zijn dagprijzen <strong>inclusief 21% btw</strong>.</p>
		</div>
	</div>

	<!-- ZEKERHEDEN: borg, annulatie en levering in één oogopslag (details in de FAQ) -->
	<div class="trust-badges huren-zekerheden">
		<span class="trust-badge"><svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg> Geen waarborg</span>
		<span class="trust-badge"><svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg> Gratis annuleren tot 7 dagen vooraf</span>
		<span class="trust-badge"><svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg> Gratis levering &amp; opbouw in heel Vlaanderen</span>
		<a href="#faq" class="huren-zekerheden-link" data-bb-action="scrollToId" data-target="faq">Alle afspraken</a>
	</div>

	<!-- POSTCODECHECK: leveren we bij jou? (afhandeling in js/bb-events.js) -->
	<form class="postcode-check" data-bb-submit="postcodeCheck" novalidate>
		<label for="postcodeCheck">Leveren we bij jou?</label>
		<div class="postcode-rij">
			<input type="text" id="postcodeCheck" name="postcode" inputmode="numeric" maxlength="4" placeholder="Postcode, bv. 3500" autocomplete="postal-code">
			<button type="submit">Check</button>
		</div>
		<p class="postcode-resultaat" aria-live="polite"></p>
	</form>

	<div class="rent-layout">
	<div id="RentForm" class="rent-list">

		<!-- ZOEK- EN BEDIENINGSBALK -->
		<div class="product-toolbar">
			<input type="text" id="productZoekveld" placeholder="Zoek een product..." autocomplete="off"
				class="product-search-input">
			<button type="button" data-bb-action="setAllCatsOpen" data-open="true" class="btn-toolbar btn-toolbar-accent">Alles openen</button>
			<button type="button" data-bb-action="setAllCatsOpen" data-open="false" class="btn-toolbar btn-toolbar-muted">Alles sluiten</button>
		</div>

		<?php
		$categorieIndex = 0;
		$current_type = "";

		foreach ($products as $product) {
            $maxStock = (int)$product['aantal_in_stock'];
            $isOutOfStock = ($maxStock <= 0);
            // Uitverkocht: enkel op de assortimentpagina (zie melding hierboven)
            if ($isOutOfStock) continue;

			if ($current_type != $product['type_naam']) {
				if ($current_type != "") {
					echo "</div></div></div>"; // product-grid, cat-body en cat-accordion sluiten
				}
				$current_type = $product['type_naam'];
				$categorieIndex++;
				$eersteCategorieOpen = ($categorieIndex === 1);

				// Inklapbaar categorieblok (accordion-stijl): standaard alleen de eerste open
				echo "<div class='cat-accordion" . ($eersteCategorieOpen ? " open" : "") . "'>";
				echo "<button type='button' class='cat-header' data-bb-action='toggleCatHeader' aria-expanded='" . ($eersteCategorieOpen ? "true" : "false") . "'>";
				echo "<span class='cat-arrow' aria-hidden='true'>&#9656;</span>";
				echo "<span class='cat-name'>" . htmlspecialchars($current_type) . "</span>";
				echo "<span class='cat-meta'>";
				echo "<span class='cat-count'></span>"; // aantal producten, gevuld bij het laden
				echo "<span class='cat-badge bb-hidden'></span>"; // geselecteerde stuks
				echo "</span>";
				echo "</button>";
				echo "<div class='cat-body" . ($eersteCategorieOpen ? "" : " bb-hidden") . "'>";
				echo "<div class='product-grid'>";
			}
			
			$visualRole = $product['visual_role'] ?? '';
			$visualMax = (int)($product['visual_max_display'] ?? 2);

			echo "<div class='product-card" . ($isOutOfStock ? " product-out-of-stock" : "") . "' data-role='" . htmlspecialchars($visualRole) . "' data-visual-max='" . $visualMax . "' data-max-stock='" . $maxStock . "' data-product-id='" . (int)$product['id'] . "'>";
			echo "<h4 class='product-name-link' data-bb-action='openProductModal' data-name=\"" . htmlspecialchars($product['naam'], ENT_QUOTES) . "\" data-beschrijving=\"" . htmlspecialchars($product['beschrijving'] ?? '', ENT_QUOTES) . "\" data-prijs=\"" . $product['prijs'] . "\" data-stock=\"" . $maxStock . "\" data-foto=\"" . htmlspecialchars($product['foto'] ?? '', ENT_QUOTES) . "\" data-product-id=\"" . (int)$product['id'] . "\">" . htmlspecialchars($product['naam']) . "</h4>";
			echo "<p class='product-price'>€" . number_format($product['prijs'], 2, ',', '.') . " / dag</p>";
			if ($isOutOfStock) {
				echo "<p class='product-stock product-stock-out'>Momenteel niet op voorraad</p>";
			} else {
				echo "<p class='product-stock'>Op voorraad: " . number_format($maxStock, 0) . "</p>";
			}
			
			// Details knop om de pop-up te openen
			echo "<button type='button' class='btn-details' data-bb-action='openProductModal' data-name=\"" . htmlspecialchars($product['naam'], ENT_QUOTES) . "\" data-beschrijving=\"" . htmlspecialchars($product['beschrijving'] ?? '', ENT_QUOTES) . "\" data-prijs=\"" . $product['prijs'] . "\" data-stock=\"" . $maxStock . "\" data-foto=\"" . htmlspecialchars($product['foto'] ?? '', ENT_QUOTES) . "\" data-product-id=\"" . (int)$product['id'] . "\"><svg class=\"ic\" viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\"><circle cx=\"12\" cy=\"12\" r=\"10\"></circle><line x1=\"12\" y1=\"16\" x2=\"12\" y2=\"12\"></line><line x1=\"12\" y1=\"8\" x2=\"12.01\" y2=\"8\"></line></svg> Bekijk details &amp; foto</button>";

			if ($isOutOfStock) {
				// Wachtlijst-UI: e-mailveld + knop om verwittiging aan te vragen (niet toevoegbaar aan visualizer)
				echo "<div class='waitlist-box'>";
				echo "<form method='POST' action='index.php#huren' class='waitlist-form'>";
				echo csrf_field();
				echo "<input type='hidden' name='waitlist_product_id' value='" . (int)$product['id'] . "'>";
				echo "<input type='email' name='waitlist_email' placeholder='jouw@email.be' required class='waitlist-email' aria-label='E-mailadres voor voorraadmelding'>";
				echo "<button type='submit' name='waitlist_submit' class='btn-waitlist'>Meld me wanneer beschikbaar</button>";
				echo "</form>";
				echo "</div>";
			} else {
				echo "<div class='quantity-selector'>";
				echo "<button type='button' class='qty-btn minus disabled' data-bb-action='updateQty' data-change='-1' data-max='$maxStock'>−</button>";
				echo "<span class='qty-display'>0</span>";
				$plusDisabled = ($maxStock <= 0) ? 'disabled' : '';
				echo "<button type='button' class='qty-btn plus $plusDisabled' data-bb-action='updateQty' data-change='1' data-max='$maxStock'>+</button>";
				echo "<input type='hidden' class='qty-hidden' data-unitprice='" . $product['prijs'] . "' value='0'>";
				echo "</div>";

				echo "<button type='button' class='btn-add-cart' data-bb-action='addToCart' data-product-id='" . (int)$product['id'] . "' data-max='" . $maxStock . "'>Toevoegen aan winkelwagen</button>";
			}
			echo "</div>";
        }
        
        if ($current_type != "") {
            echo "</div></div></div>"; // product-grid, cat-body en cat-accordion sluiten
        }
        ?>
	</div>
	<aside id="visualizer-container" class="rent-stage">
		<!-- Open/dicht-knop voor het podium (alleen zichtbaar op mobiel; desktop toont het paneel altijd) -->
		<button type="button" id="podiumToggleBtn" class="stage-toggle" data-bb-action="togglePodium" aria-expanded="false">
			<span class="stage-toggle-label"><svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg> Podium bekijken</span>
			<span class="stage-toggle-chevron" aria-hidden="true">▾</span>
		</button>
		<p class="stage-hint">Pas de aantallen in de lijst aan en zie je opstelling hier live verschijnen.</p>
		<div class="stage-canvas-wrap">
			<canvas id="stageCanvas"></canvas>
		</div>

		<!-- SFEERSTANDEN OP HET PODIUM -->
		<div class="stage-modes">
			<button type="button" id="modePartyBtn" data-bb-action="setStageMode" data-mode="party" class="stage-mode-btn">
				<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 18V5l12-2v13"></path><circle cx="6" cy="18" r="3"></circle><circle cx="18" cy="16" r="3"></circle></svg> Feest (op de beat)
			</button>
			<button type="button" id="modeCalmBtn" data-bb-action="setStageMode" data-mode="calm" class="stage-mode-btn">
				<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"></path></svg> Rustig (sfeer)
			</button>
			<button type="button" id="blackoutBtn" data-bb-action="toggleBlackout" class="stage-mode-btn">
				<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon></svg> Alles donker
			</button>
			<button type="button" id="smokeTestBtn" data-bb-action="toggleSmokeTest" class="stage-mode-btn">
				<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 10h-1.26A8 8 0 1 0 9 20h9a5 5 0 0 0 0-10z"></path></svg> Rooktest
			</button>
		</div>

		<button type="button" id="editTStandBtn" data-bb-action="openTStandModal" class="btn-secondary btn-block stage-edit-btn bb-hidden">
			<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="4" y1="21" x2="4" y2="14"></line><line x1="4" y1="10" x2="4" y2="3"></line><line x1="12" y1="21" x2="12" y2="12"></line><line x1="12" y1="8" x2="12" y2="3"></line><line x1="20" y1="21" x2="20" y2="16"></line><line x1="20" y1="12" x2="20" y2="3"></line><line x1="1" y1="14" x2="7" y2="14"></line><line x1="9" y1="8" x2="15" y2="8"></line><line x1="17" y1="16" x2="23" y2="16"></line></svg> Lichten op T-statief aanpassen
		</button>

		<!-- LIVE DAGPRIJS van de huidige opstelling (excl. meerdaagse korting) -->
		<div id="setupPriceBox" class="setup-price-box bb-hidden">
			<span class="setup-price-label">Geschatte dagprijs opstelling (excl. meerdaagse korting):</span>
			<span id="setupPriceValue" class="setup-price-value">€0,00</span>
		</div>

		<button type="button" id="addAllSetupBtn" data-bb-action="addEntireSetupToCart" class="btn-gold btn-block stage-add-all">
			<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="21" r="1"></circle><circle cx="20" cy="21" r="1"></circle><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path></svg> Hele opstelling in winkelwagen plaatsen
		</button>

		<div id="smokeTip" class="tip-box bb-hidden">
			<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="16" x2="12" y2="12"></line><line x1="12" y1="8" x2="12.01" y2="8"></line></svg> Tip: voeg een rookmachine/hazer toe zodat je lichtstralen echt zichtbaar worden in de zaal.
		</div>
	</aside>
	</div>

	<?php
	// Uitverkochte producten die wel weergegeven worden, staan enkel op de
	// assortimentpagina; hier tonen we alleen een melding dat ze binnenkort terug zijn
	$uitverkochteProducten = array_values(array_filter($products, fn($p) => (int)$p['aantal_in_stock'] <= 0));
	?>
	<?php if (!empty($uitverkochteProducten)): ?>
		<div class="notice-box notice-info binnenkort-melding">
			<span class="notice-icon" aria-hidden="true"><svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg></span>
			<div class="notice-body">
				<p class="notice-lead">Binnenkort terug op voorraad</p>
				<p class="notice-sub">
					<?php
					$namen = array_map(fn($p) => htmlspecialchars($p['naam']), array_slice($uitverkochteProducten, 0, 4));
					echo implode(', ', $namen);
					if (count($uitverkochteProducten) > 4) echo ' en nog ' . (count($uitverkochteProducten) - 4) . ' andere';
					echo count($uitverkochteProducten) === 1 ? ' is' : ' zijn';
					?>
					momenteel niet op voorraad, maar binnenkort weer beschikbaar. Laat je e-mailadres achter op de assortimentpagina, dan verwittigen we je meteen.
				</p>
			</div>
			<a href="<?php echo bb_pagina_url('assortiment'); ?>" class="btn-secondary binnenkort-knop" data-bb-action="showSection" data-section="assortiment">Bekijk in het assortiment</a>
		</div>
	<?php endif; ?>

	<!-- POPULAIRE SETS: één klik = complete opstelling in winkelwagen + visualizer.
	     Bewust ONDER de eigen samenstelling geplaatst: zelf kiezen is de hoofdroute,
	     een pakket is een handig startpunt dat nadien vrij aanpasbaar blijft. -->
	<hr class="sectie-lijn">
	<div id="populaireSets">
		<h2 class="sets-title">Populaire sets</h2>
		<p class="sets-intro">
			Zin in een vliegende start? Kies een populaire set: alle producten gaan in één keer naar je winkelwagen én naar de visualisatie.
			Jij blijft de baas: daarna kan je er alles aan toevoegen, weglaten of vervangen met elk product hierboven.
			Voor de T-statieven in een set open je daarna de lichtkeuze per statief.
		</p>
		<div class="sets-grid" id="setsGrid"></div>
	</div>

	<p class="huren-extra-knoppen">
		<a href="<?php echo bb_pagina_url('contact'); ?>" class="btn-secondary" data-bb-action="showSection" data-section="CONTACTEER-ONS">Nog vragen? Contacteer ons</a>
		<a href="<?php echo bb_pagina_url('assortiment'); ?>" class="btn-secondary" data-bb-action="showSection" data-section="assortiment">Bekijk ons volledige assortiment</a>
	</p>

	<!-- VEELGESTELDE VRAGEN (zelfde inklapstijl als de categorieën) -->
	<hr class="sectie-lijn">
	<div id="faq">
		<h2 class="sets-title">Veelgestelde vragen</h2>
		<div class="cat-accordion open">
			<button type="button" class="cat-header" data-bb-action="toggleCatHeader" aria-expanded="true">
				<span class="cat-arrow" aria-hidden="true">&#9656;</span>
				<span class="cat-name">Hoe ver kunnen jullie leveren?</span>
			</button>
			<div class="cat-body">
				Wij leveren gratis in heel Vlaanderen. Contacteer ons voor een offerte op maat.
			</div>
		</div>
		<div class="cat-accordion">
			<button type="button" class="cat-header" data-bb-action="toggleCatHeader" aria-expanded="false">
				<span class="cat-arrow" aria-hidden="true">&#9656;</span>
				<span class="cat-name">Hoe laat leveren jullie?</span>
			</button>
			<div class="cat-body bb-hidden">
				Het levermoment hangt af van het startuur van je evenement. We proberen altijd minstens 1 uur vóór de start ter plaatse te zijn, zodat alles op tijd opgebouwd en getest is.
			</div>
		</div>
		<div class="cat-accordion">
			<button type="button" class="cat-header" data-bb-action="toggleCatHeader" aria-expanded="false">
				<span class="cat-arrow" aria-hidden="true">&#9656;</span>
				<span class="cat-name">Wanneer halen jullie het materiaal weer op?</span>
			</button>
			<div class="cat-body bb-hidden">
				Na je evenement halen we alles zo snel mogelijk op, op een moment dat jou past. Dat spreken we samen met je af.
			</div>
		</div>
		<div class="cat-accordion">
			<button type="button" class="cat-header" data-bb-action="toggleCatHeader" aria-expanded="false">
				<span class="cat-arrow" aria-hidden="true">&#9656;</span>
				<span class="cat-name">Hoe werkt de betaling?</span>
			</button>
			<div class="cat-body bb-hidden">
				Na je bestelling ontvang je een factuur. Betaal die liefst zo snel mogelijk via overschrijving, en uiterlijk 1 week vóór je evenement. Alle prijzen zijn inclusief 21% btw.
			</div>
		</div>
		<div class="cat-accordion">
			<button type="button" class="cat-header" data-bb-action="toggleCatHeader" aria-expanded="false">
				<span class="cat-arrow" aria-hidden="true">&#9656;</span>
				<span class="cat-name">Moet ik een waarborg betalen?</span>
			</button>
			<div class="cat-body bb-hidden">
				Nee. Bij Beam &amp; Bass betaal je geen waarborg, alleen de huurprijs op je factuur.
			</div>
		</div>
		<div class="cat-accordion">
			<button type="button" class="cat-header" data-bb-action="toggleCatHeader" aria-expanded="false">
				<span class="cat-arrow" aria-hidden="true">&#9656;</span>
				<span class="cat-name">Wat als er iets kapotgaat?</span>
			</button>
			<div class="cat-body bb-hidden">
				Ons materiaal is verzekerd en wordt getest geleverd. Tijdens de huurperiode ben jij wel verantwoordelijk voor de apparatuur: bescherm ze tegen regen, vocht, hitte en diefstal. Bij schade door verkeerd gebruik of bij verlies vragen we een vergoeding. Meer info vind je in onze <a href="voorwaarden.php#schade">voorwaarden</a>.
			</div>
		</div>
		<div class="cat-accordion">
			<button type="button" class="cat-header" data-bb-action="toggleCatHeader" aria-expanded="false">
				<span class="cat-arrow" aria-hidden="true">&#9656;</span>
				<span class="cat-name">Kan ik mijn bestelling annuleren?</span>
			</button>
			<div class="cat-body bb-hidden">
				Ja, annuleren is gratis tot 7 dagen vóór je evenement. Annuleer je later, dan kunnen we administratie- of reservatiekosten aanrekenen.
			</div>
		</div>
		<div class="cat-accordion">
			<button type="button" class="cat-header" data-bb-action="toggleCatHeader" aria-expanded="false">
				<span class="cat-arrow" aria-hidden="true">&#9656;</span>
				<span class="cat-name">Kan ik de apparatuur ook zelf ophalen?</span>
			</button>
			<div class="cat-body bb-hidden">
				Bij een kleine bestelling onder € 100, zoals een speaker met wat extra's of twee speakers op batterij, kan dat in overleg. Grotere bestellingen leveren we altijd zelf: zo weten we zeker dat alles heel aankomt en werkt voor je feest begint. Levering, opbouw en afbraak zitten dan al in de prijs.
			</div>
		</div>
		<div class="cat-accordion">
			<button type="button" class="cat-header" data-bb-action="toggleCatHeader" aria-expanded="false">
				<span class="cat-arrow" aria-hidden="true">&#9656;</span>
				<span class="cat-name">Mag ik de set zelf bedienen?</span>
			</button>
			<div class="cat-body bb-hidden">
				Ja, onze sets zijn meteen klaar voor gebruik. Bij levering krijg je een korte uitleg, en je kan ons tijdens je evenement steeds bereiken voor vragen.
			</div>
		</div>
		<?php foreach ($faqGepubliceerd as $faq): ?>
		<div class="cat-accordion">
			<button type="button" class="cat-header" data-bb-action="toggleCatHeader" aria-expanded="false">
				<span class="cat-arrow" aria-hidden="true">&#9656;</span>
				<span class="cat-name"><?php echo htmlspecialchars($faq['vraag']); ?></span>
			</button>
			<div class="cat-body bb-hidden">
				<?php echo nl2br(htmlspecialchars($faq['antwoord'])); ?>
			</div>
		</div>
		<?php endforeach; ?>

		<!-- Eigen vraag stellen: komt in dashboard > FAQ -->
		<form method="POST" action="<?php echo bb_pagina_url('huren'); ?>" class="faq-vraag-form">
			<?php echo csrf_field(); ?>
			<h3>Staat je vraag er niet tussen?</h3>
			<p>Stel ze hier. We beantwoorden ze zo snel mogelijk en zetten het antwoord in deze lijst.</p>
			<input type="text" name="faq_naam" maxlength="100" placeholder="Je naam (niet verplicht)" aria-label="Je naam (niet verplicht)">
			<textarea name="faq_vraag" minlength="5" maxlength="500" required placeholder="Je vraag" aria-label="Je vraag"></textarea>
			<button type="submit" name="submit_faq_vraag" class="btn-secondary">Vraag versturen</button>
		</form>
	</div>
</section>

<!-- VERBORGEN PAGINA: volledig assortiment per categorie (niet in de navigatie,
     enkel bereikbaar via de knop onder "Huren" of rechtstreeks via #assortiment) -->
<section <?php echo bb_sectie_attr('assortiment'); ?>>
	<?php echo bb_sectie_kop('assortiment', 'Ons volledige assortiment'); ?>
	<h3>Alles wat je bij Beam &amp; Bass kunt huren, per categorie — alles is vrij te combineren.</h3>

	<?php
	// Producten groeperen per categorie (volgorde van de hoofdquery blijft behouden)
	$assortimentPerCategorie = [];
	foreach ($products as $product) {
		$assortimentPerCategorie[(string)$product['type_naam']][] = $product;
	}

	// Foto kiezen zoals de product-pop-up: eerst products.foto, dan <id>.jpg/.png/.webp, anders het logo
	$assortimentFoto = function (array $product): string {
		$foto = (string)($product['foto'] ?? '');
		$kandidaten = [];
		if ($foto !== '') {
			$kandidaten[] = (strpos($foto, '/') !== false) ? $foto : 'image/products/' . $foto;
		}
		foreach (['jpg', 'png', 'webp'] as $ext) {
			$kandidaten[] = 'image/products/' . (int)$product['id'] . '.' . $ext;
		}
		foreach ($kandidaten as $pad) {
			if (is_file(__DIR__ . '/' . $pad)) return bb_image_src($pad);
		}
		return 'image/website-icon.jpg';
	};
	?>

	<?php if (empty($assortimentPerCategorie)): ?>
		<p class="assortiment-leeg">Er zijn momenteel geen producten beschikbaar.</p>
	<?php else: ?>
		<div class="assortiment-zoekbalk">
			<input type="search" id="assortimentZoekveld" class="product-search-input" placeholder="Zoek op product, categorie of omschrijving..." autocomplete="off" aria-label="Zoek in het assortiment">
		</div>
		<nav class="assortiment-index" aria-label="Categorieën">
			<?php foreach (array_keys($assortimentPerCategorie) as $i => $categorieNaam): ?>
				<a href="#assortiment-cat-<?php echo $i; ?>" class="assortiment-chip" data-bb-action="scrollToId" data-target="assortiment-cat-<?php echo $i; ?>"><?php echo htmlspecialchars($categorieNaam); ?></a>
			<?php endforeach; ?>
		</nav>

		<?php $catNr = 0; foreach ($assortimentPerCategorie as $categorieNaam => $categorieProducten): ?>
			<div class="cat-accordion open" id="assortiment-cat-<?php echo $catNr++; ?>">
				<button type="button" class="cat-header" data-bb-action="toggleCatHeader" aria-expanded="true">
					<span class="cat-arrow" aria-hidden="true">&#9656;</span>
					<span class="cat-name"><?php echo htmlspecialchars($categorieNaam); ?></span>
					<span class="cat-count"><?php echo count($categorieProducten); ?> product<?php echo count($categorieProducten) === 1 ? '' : 'en'; ?></span>
				</button>
				<div class="cat-body">
					<div class="product-grid">
						<?php foreach ($categorieProducten as $product):
							$stock = (int)$product['aantal_in_stock'];
							$attrs = 'data-name="' . htmlspecialchars($product['naam'], ENT_QUOTES) . '"'
								. ' data-beschrijving="' . htmlspecialchars($product['beschrijving'] ?? '', ENT_QUOTES) . '"'
								. ' data-prijs="' . htmlspecialchars((string)$product['prijs'], ENT_QUOTES) . '"'
								. ' data-stock="' . $stock . '"'
								. ' data-foto="' . htmlspecialchars($product['foto'] ?? '', ENT_QUOTES) . '"'
								. ' data-product-id="' . (int)$product['id'] . '"';
						?>
							<div class="product-card assortiment-card<?php echo $stock <= 0 ? ' product-out-of-stock' : ''; ?>"
								data-product-id="<?php echo (int)$product['id']; ?>"
								data-max-stock="<?php echo $stock; ?>"
								data-zoek="<?php echo htmlspecialchars($product['naam'] . ' ' . ($product['beschrijving'] ?? ''), ENT_QUOTES); ?>">
								<div class="assort-foto">
									<img src="<?php echo htmlspecialchars($assortimentFoto($product)); ?>" alt="<?php echo htmlspecialchars($product['naam']); ?>" loading="lazy" decoding="async">
								</div>
								<div class="assort-body">
								<p class="assort-meta">
									<?php echo htmlspecialchars($categorieNaam); ?> &middot;
									<span class="product-stock<?php echo $stock <= 0 ? ' product-stock-out' : ''; ?>"><?php echo $stock > 0 ? $stock . ' beschikbaar' : 'Binnenkort terug op voorraad'; ?></span>
								</p>
								<h4><?php echo htmlspecialchars($product['naam']); ?></h4>
								<?php if (!empty($product['beschrijving'])): ?>
									<p class="product-desc"><?php echo htmlspecialchars(mb_strimwidth((string)$product['beschrijving'], 0, 240, '…')); ?></p>
								<?php endif; ?>
								<button type="button" class="btn-details" data-bb-action="openProductModal" <?php echo $attrs; ?>><svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="16" x2="12" y2="12"></line><line x1="12" y1="8" x2="12.01" y2="8"></line></svg>Meer info</button>
								<div class="assort-prijs">
									<strong class="product-price">€<?php echo number_format((float)$product['prijs'], 2, ',', '.'); ?></strong>
									<span class="assort-prijs-sub">per dag &middot; incl. 21% btw</span>
								</div>
								<?php if ($stock > 0): ?>
									<div class="assort-cart-rij">
										<div class="assort-qty" role="group" aria-label="Aantal">
											<button type="button" class="qty-btn assort-minus disabled" data-bb-action="assortimentQty" data-change="-1" aria-label="Eén minder">−</button>
											<span class="assort-qty-display" aria-live="polite">1</span>
											<button type="button" class="qty-btn assort-plus<?php echo $stock <= 1 ? ' disabled' : ''; ?>" data-bb-action="assortimentQty" data-change="1" aria-label="Eén meer">+</button>
										</div>
										<button type="button" class="btn-add-cart assort-add" data-bb-action="assortimentAddToCart">In winkelwagen</button>
									</div>
								<?php else: ?>
									<!-- Wachtlijst: verwittiging zodra het product terug op voorraad is -->
									<form method="POST" action="index.php#assortiment" class="waitlist-form assort-waitlist">
										<?php echo csrf_field(); ?>
										<input type="hidden" name="waitlist_product_id" value="<?php echo (int)$product['id']; ?>">
										<input type="email" name="waitlist_email" placeholder="jouw@email.be" required class="waitlist-email" aria-label="E-mailadres voor voorraadmelding">
										<button type="submit" name="waitlist_submit" class="btn-waitlist">Meld me wanneer beschikbaar</button>
									</form>
								<?php endif; ?>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
				</div>
			</div>
		<?php endforeach; ?>
		<p id="assortimentGeenResultaat" class="assortiment-leeg">Geen producten gevonden voor deze zoekopdracht.</p>
	<?php endif; ?>

	<p class="huren-extra-knoppen">
		<a href="<?php echo bb_pagina_url('huren'); ?>" class="btn-secondary" data-bb-action="showSection" data-section="huren">Stel je eigen set samen</a>
	</p>
</section>

<section <?php echo bb_sectie_attr('contact'); ?>>
	<?php echo bb_sectie_kop('contact', 'Heb je nog vragen?'); ?>
	<p class="contact-intro">Bel, mail of stuur een WhatsApp. We antwoorden elke dag tussen 10 en 22 uur.</p>

	<p class="contact-meta">
		<span>		<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
		Elke dag bereikbaar van 10:00 tot 22:00</span>
		<?php if (bb_gegeven_ingevuld(BB_ADRES)): ?>
		<span>		<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg>
		<?php echo htmlspecialchars(BB_ADRES); ?>
		</span>
		<?php endif; ?></p>

	<!-- LIVE OPEN/GESLOTEN INDICATOR -->
	<p class="open-status-badge <?php echo $bbNuOpen ? 'open-status-open' : 'open-status-closed'; ?>">
		<?php echo htmlspecialchars($bbNuOpenLabel); ?>
	</p>
    
    <?php if(isset($contact_status)): ?>
        <div class="contact-status">
            <?php echo htmlspecialchars($contact_status); ?>
        </div>
    <?php endif; ?>

    <hr class="sectie-lijn">
    <!-- Verzending loopt via de ingebouwde PHP mail() (zie bb_mail() in config.php) -->
    <form id='contact_vraag' action="index.php#CONTACTEER-ONS" method="POST">
        <?php echo csrf_field(); ?>

        <p>
            <label for="contactNaam">Naam</label>
            <input id="contactNaam" type="text" autocomplete="name" name="naam" value="<?php echo isset($_SESSION['user_naam']) ? htmlspecialchars($_SESSION['user_naam']) : ''; ?>" required class="input-block">
        </p>
        <p>
            <label for="contactEmail">E-mailadres</label>
            <input id="contactEmail" type="email" autocomplete="email" name="email" value="<?php echo isset($_SESSION['user_email']) ? htmlspecialchars($_SESSION['user_email']) : ''; ?>" required class="input-block">
        </p>
        <p>
            <label for="contactBericht">Je vraag</label>
            <textarea id="contactBericht" name="bericht" required class="input-block contact-bericht"></textarea>
        </p>
        
        <button type="submit" name="contact_vraag">Verstuur bericht</button>
    </form>

<div class="contact-links">
    <a href="https://wa.me/32469150743?text=Hallo%20Beam%20%26%20Bass%2C%20ik%20heb%20een%20vraag%20over%20het%20huren%20van%20apparatuur." 
       target="_blank" rel="noopener noreferrer"
       class="btn-whatsapp">
        <svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"></path></svg> Stuur een WhatsApp-bericht
    </a>
    <a href="tel:+32469150743" class="menu-link"><svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path></svg> Bel ons (+32 469 15 07 43)</a>
    <a href="mailto:<?php echo htmlspecialchars(BB_PUBLIEK_EMAIL); ?>" class="menu-link"><svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path><polyline points="22,6 12,13 2,6"></polyline></svg> Stuur ons een e-mail (<?php echo htmlspecialchars(BB_PUBLIEK_EMAIL); ?>)</a>
    
    <h3 class="social-title">Of volg ons op sociale media</h3>
    <div class="social-links">
        <a href="https://www.instagram.com/beam_and_bass_official" target="_blank" rel="noopener noreferrer">
            <img src="image/instagram-icoon.png" alt="Instagram">
        </a>
        <a href="https://www.youtube.com/@beam_and_bass_official" target="_blank" rel="noopener noreferrer">
            <img src="image/youtube-icoon.png" alt="YouTube">
        </a>
    </div>
</div>
</section>
<?php bb_render_auth_overlays(); ?>
<?php bb_render_cart_overlay(); ?>
	<!-- PRODUCT INFORMATIE POP-UP MODAL (zichtbaar voor iedereen, ook gasten) -->
	<div id="productModal" class="overlay overlay-z-1005 bb-hidden">
		<div class="auth-container modal-narrow">
			<span class="close-btn" data-bb-action="closeProductModal">&times;</span>
			<h2 id="modalProductName" class="modal-title"></h2>

			<div class="modal-img-wrap">
				<img id="modalProductImg" src="" alt="Productfoto" class="modal-img">
			</div>

			<div class="modal-desc-wrap">
				<p class="modal-desc-label">Beschrijving:</p>
				<p id="modalProductDesc" class="modal-desc"></p>
			</div>

			<div class="modal-meta">
				<span class="modal-price">Prijs: <span id="modalProductPrice"></span></span>
				<span class="modal-stock">Voorraad: <span id="modalProductStock"></span></span>
			</div>

			<button type="button" data-bb-action="closeProductModal" class="btn-secondary btn-block">Sluiten</button>
		</div>
	</div>

<!-- Zwevende 'Bekijk podium'-balk (enkel zichtbaar op mobiel in #huren); knop opent én sluit het podium -->
<div id="floatingPodiumBar" aria-hidden="true">
    <span class="podiumbar-prijs">Dagprijs: <span id="podiumBarPrijs">€0,00</span></span>
    <button type="button" data-bb-action="togglePodium"><span id="podiumBarBtnLabel"><svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg> Bekijk podium</span></button>
</div>
<!-- Vaste 'Bel direct'-knop, alleen op mobiel; schuift omhoog als de podiumbalk zichtbaar is -->
<a href="tel:+32469150743" class="bel-direct" aria-label="Bel Beam &amp; Bass direct"><svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path></svg>Bel direct</a>
<a href="https://wa.me/32469150743?text=Hallo%20Beam%20%26%20Bass%2C%20ik%20heb%20een%20vraag%20over%20het%20huren%20van%20apparatuur." target="_blank" rel="noopener noreferrer" class="whatsapp-direct" aria-label="Stuur Beam &amp; Bass een WhatsApp-bericht"><svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"></path></svg>WhatsApp</a>

<!-- Uitklapbare Review Overlay -->
<div id="reviewOverlay" class="overlay overlay-z-1000<?php echo !empty($review_message) ? '' : ' bb-hidden'; ?>">
    <div class="auth-container review-container">
        <div class="review-header">
            <h2 class="review-title">Klantbeoordelingen</h2>
            <span class="close-btn close-btn-static" data-bb-action="toggleReviewOverlay">&times;</span>
        </div>

        <div class="review-list">
            <?php if (!empty($reviews)): ?>
                <?php foreach ($reviews as $rev): ?>
                    <div class="review-card">
                        <div class="review-card-head">
                            <strong class="review-author"><?php echo htmlspecialchars($rev['klant_naam']); ?></strong>
                            <span class="review-stars">
                                <?php echo str_repeat('★', (int)$rev['sterren']) . str_repeat('☆', 5 - (int)$rev['sterren']); ?>
                            </span>
                        </div>
                        <p class="review-text">
                            "<?php echo htmlspecialchars($rev['bericht']); ?>"
                        </p>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <p class="review-empty">Er zijn nog geen reviews. Schrijf hieronder als eerste een beoordeling.</p>
            <?php endif; ?>
        </div>

        <div class="review-form-wrap">
            <h4 class="review-form-title">Zelf een review schrijven</h4>

            <?php if (!empty($review_message)): ?>
                <div class="review-msg-box">
                    <?php echo htmlspecialchars($review_message); ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="index.php" class="review-form">
                <?php echo csrf_field(); ?>
                <input type="text" name="website" class="bb-honeypot" tabindex="-1" autocomplete="off" aria-hidden="true">
                
                <div class="review-form-row">
                    <input type="text" name="review_naam" placeholder="Jouw naam" 
                        value="<?php echo isset($_SESSION['user_naam']) ? htmlspecialchars($_SESSION['user_naam']) : ''; ?>" 
                        required class="review-name-input">
                    
                    <select name="review_sterren" required class="review-stars-select">
                        <option value="5">★★★★★ (5)</option>
                        <option value="4">★★★★☆ (4)</option>
                        <option value="3">★★★☆☆ (3)</option>
                        <option value="2">★★☆☆☆ (2)</option>
                        <option value="1">★☆☆☆☆ (1)</option>
                    </select>
                </div>

                <textarea name="review_bericht" placeholder="Hoe was je ervaring met Beam & Bass?" required 
                    class="review-textarea"></textarea>

                <button type="submit" name="submit_review" class="review-submit">Review plaatsen</button>
            </form>
        </div>
    </div>
</div>

<!-- LIGHTBOX: evenementfoto's groot bekijken -->
<div id="lightbox" class="overlay overlay-lightbox bb-hidden">
	<span class="close-btn lightbox-close" data-bb-action="closeLightbox">&times;</span>
	<button type="button" data-bb-action="lightboxNav" data-dir="-1" class="lightbox-nav lightbox-nav-prev">‹</button>
	<div class="lightbox-center">
		<img id="lightboxImg" src="" alt="Evenementfoto" class="lightbox-img">
		<div id="lightboxCounter" class="lightbox-counter"></div>
	</div>
	<button type="button" data-bb-action="lightboxNav" data-dir="1" class="lightbox-nav lightbox-nav-next">›</button>
</div>

<footer class="site-footer">
    <div class="footer-grid">
        <!-- Merk -->
        <div class="footer-kolom footer-merk">
            <a href="<?php echo bb_pagina_url('home'); ?>" data-bb-action="showSection" data-section="home" data-top aria-label="Beam &amp; Bass - naar de homepagina">
                <img src="image/logo-header.png" alt="Beam &amp; Bass" class="footer-logo" width="545" height="240" loading="lazy">
            </a>
            <p class="footer-tekst">Verhuur van licht &amp; geluid uit Hasselt. Levering, opbouw én afbraak inbegrepen, gratis in heel Vlaanderen.</p>
            <?php if (bb_gegeven_ingevuld(BB_ONDERNEMINGSNUMMER)): ?>
            <p class="footer-legal">
                Ondernemingsnummer <?php echo htmlspecialchars(BB_ONDERNEMINGSNUMMER); ?><br>
                Btw-nummer <?php echo htmlspecialchars(BB_BTW_NUMMER); ?>
            </p>
            <?php endif; ?>
        </div>

        <!-- Contact -->
        <div class="footer-kolom">
            <h4 class="footer-kop">Contact</h4>
            <ul class="footer-lijst footer-contact">
                <li><a href="tel:+32469150743"><svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path></svg>+32 469 15 07 43</a></li>
                <li><a href="mailto:<?php echo htmlspecialchars(BB_PUBLIEK_EMAIL); ?>"><svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path><polyline points="22,6 12,13 2,6"></polyline></svg><?php echo htmlspecialchars(BB_PUBLIEK_EMAIL); ?></a></li>
                <li><a href="https://wa.me/32469150743" target="_blank" rel="noopener noreferrer"><svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"></path></svg>WhatsApp</a></li>
                <?php if (bb_gegeven_ingevuld(BB_ADRES)): ?>
                <li><span><svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg><?php echo htmlspecialchars(BB_ADRES); ?></span></li>
                <?php endif; ?>
                <li><span><svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>Elke dag van 10 tot 22 uur</span></li>
            </ul>
        </div>

        <!-- Navigatie: alle pagina's + info -->
        <div class="footer-kolom footer-nav">
            <h4 class="footer-kop">Navigatie</h4>
            <div class="footer-nav-kolommen">
                <ul class="footer-lijst">
                    <li><a href="<?php echo bb_pagina_url('home'); ?>" data-bb-action="showSection" data-section="home" data-top>Home</a></li>
                    <li><a href="<?php echo bb_pagina_url('huren'); ?>" data-bb-action="showSection" data-section="huren" data-top>Stel je set samen</a></li>
                    <li><a href="<?php echo bb_pagina_url('assortiment'); ?>" data-bb-action="showSection" data-section="assortiment" data-top>Volledig assortiment</a></li>
                    <li><a href="<?php echo bb_pagina_url('over-ons'); ?>" data-bb-action="showSection" data-section="over-ons" data-top>Over ons</a></li>
                    <li><a href="#" data-bb-action="toggleReviewOverlay">Reviews</a></li>
                    <li><a href="<?php echo bb_pagina_url('contact'); ?>" data-bb-action="showSection" data-section="CONTACTEER-ONS" data-top>Contact</a></li>
                </ul>
                <ul class="footer-lijst">
                    <li><a href="voorwaarden.php#algemeen">Algemene voorwaarden</a></li>
                    <li><a href="voorwaarden.php#schade">Gebruik &amp; schade</a></li>
                    <li><a href="voorwaarden.php#privacy">Privacybeleid</a></li>
                    <?php if (isset($_SESSION['user_id'])): ?>
                        <li><a href="#" data-bb-action="menuOpenCart">Winkelwagen</a></li>
                    <?php else: ?>
                        <li><a href="#" data-bb-action="toggleAuthOverlay">Inloggen / registreren</a></li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>

        <!-- Huren per categorie -->
        <?php if (!empty($assortimentPerCategorie)): ?>
        <div class="footer-kolom">
            <h4 class="footer-kop">Huren</h4>
            <ul class="footer-lijst">
                <?php foreach (array_keys($assortimentPerCategorie) as $i => $categorieNaam): ?>
                    <li><a href="<?php echo bb_pagina_url('assortiment'); ?>#assortiment-cat-<?php echo $i; ?>" data-bb-action="showSection" data-section="assortiment" data-target="assortiment-cat-<?php echo $i; ?>"><?php echo htmlspecialchars($categorieNaam); ?> huren</a></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>

        <!-- Nieuwsbrief + sociale media -->
        <div class="footer-kolom footer-right">
            <div class="newsletter-box" id="nieuwsbrief">
                <h4 class="newsletter-title">Blijf op de hoogte</h4>
                <p class="newsletter-sub">Ontvang af en toe nieuws over nieuwe apparatuur, acties en tips voor je feest.</p>
                <?php if (!empty($newsletter_message)): ?>
                    <p class="newsletter-msg"><?php echo htmlspecialchars($newsletter_message); ?></p>
                <?php endif; ?>
                <form method="POST" action="index.php#nieuwsbrief" class="newsletter-form">
                    <?php echo csrf_field(); ?>
                    <input type="email" name="newsletter_email" placeholder="jouw@email.be" required class="newsletter-input" aria-label="E-mailadres voor nieuwsbrief">
                    <button type="submit" name="newsletter_submit" class="newsletter-btn">Inschrijven</button>
                </form>
            </div>
            <div class="footer-volg">
            <h4 class="footer-kop">Volg ons</h4>
            <ul class="footer-social">
                <li><a href="https://www.instagram.com/beam_and_bass_official" target="_blank" rel="noopener noreferrer"><svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="2" width="20" height="20" rx="5"></rect><path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"></path><line x1="17.5" y1="6.5" x2="17.51" y2="6.5"></line></svg>Instagram</a></li>
                <li><a href="https://www.youtube.com/@beam_and_bass_official" target="_blank" rel="noopener noreferrer"><svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22.54 6.42a2.78 2.78 0 0 0-1.94-2C18.88 4 12 4 12 4s-6.88 0-8.6.46a2.78 2.78 0 0 0-1.94 2A29 29 0 0 0 1 11.75a29 29 0 0 0 .46 5.33A2.78 2.78 0 0 0 3.4 19c1.72.46 8.6.46 8.6.46s6.88 0 8.6-.46a2.78 2.78 0 0 0 1.94-2 29 29 0 0 0 .46-5.25 29 29 0 0 0-.46-5.33z"></path><polygon points="9.75 15.02 15.5 11.75 9.75 8.48 9.75 15.02"></polygon></svg>YouTube</a></li>
            </ul>
            </div>
        </div>
    </div>

    <div class="footer-onder">
        <p class="footer-copy">&copy; <?php echo date('Y'); ?> Beam &amp; Bass &middot; Licht &amp; geluid verhuur Hasselt</p>
        <a href="#" class="footer-naar-boven" data-bb-action="scrollTop">Naar boven ↑</a>
    </div>
</footer>

<!-- T-STATIEF: POP-UP OM LICHTEN AAN HET STATIEF TE HANGEN -->
<div id="tStandModal" class="overlay overlay-z-1006 bb-hidden">
	<div class="auth-container modal-wide">
		<span class="close-btn" data-bb-action="closeTStandModal">&times;</span>
		<h2 class="modal-title">Lichten aan T-statief hangen</h2>
		<p class="modal-hint">
			Kies per T-statief welke lichten eraan hangen (max. 4 per statief).
			Alleen lichten die je al op de visualisatie hebt gezet, kunnen hier gekozen worden.
			Een licht dat aan het statief hangt, schijnt naar beneden.
		</p>
		<div id="tStandModalBody"></div>
		<button type="button" data-bb-action="closeTStandModal" class="btn-secondary btn-block modal-close-btn">
			Klaar
		</button>
	</div>
</div>
<script src="js/bb-config.php" defer></script>
<script src="js/visualizer.js?v=<?php echo filemtime(__DIR__ . '/js/visualizer.js'); ?>" defer></script>
<script src="js/bb-events.js?v=<?php echo filemtime(__DIR__ . '/js/bb-events.js'); ?>" defer></script>
    <div id="toast-container"></div>
</body>
</html>