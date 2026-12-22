<?php
// ============================================================================
// WINKELWAGEN & BESTELLING — afhandeling van confirm_order + winkelwagendata
// én de HTML van #cartOverlay (gerenderd via bb_render_cart_overlay()).
// Wordt bovenaan index.php ge-include (vóór de output).
// ============================================================================
// VASTE PAKKETPRIJS: als de winkelwagen exact overeenkomt met een actief pakket
// dat een vaste_prijs heeft, geldt die pakketdagprijs voor het hele pakket
// (in plaats van de som van de losse producten).
function detect_fixed_package_dayprice(array $popularSets, array $cartItems) {
    $cartMap = [];
    foreach ($cartItems as $ci) {
        $cartMap[(int)$ci['product_id']] = (int)$ci['aantal'];
    }
    if (empty($cartMap)) {
        return null;
    }
    foreach ($popularSets as $ps) {
        if ($ps['vaste_prijs'] === null || empty($ps['items'])) {
            continue;
        }
        $setMap = [];
        foreach ($ps['items'] as $it) {
            $setMap[(int)$it['product_id']] = (int)$it['aantal'];
        }
        if (count($setMap) !== count($cartMap)) {
            continue;
        }
        $heeftExacteMatch = true;
        foreach ($setMap as $pid => $aantal) {
            if (!isset($cartMap[$pid]) || $cartMap[$pid] !== $aantal) {
                $heeftExacteMatch = false;
                break;
            }
        }
        if ($heeftExacteMatch) {
            return ['naam' => $ps['naam'], 'dag_prijs' => (float)$ps['vaste_prijs']];
        }
    }
    return null;
}

// Aantal openstaande bestellingen van een klant: nog niet verwerkt, niet
// geannuleerd en de huurperiode is nog niet voorbij
function bb_aantal_open_bestellingen(PDO $pdo, int $klantId): int {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM orders o WHERE o.klant_id = ? AND o.verwerkt = 0 AND o.einddatum >= CURDATE() AND " . bb_order_actief($pdo, 'o'));
    $stmt->execute([$klantId]);
    return (int)$stmt->fetchColumn();
}

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['confirm_order']) && isset($_SESSION['user_id']) && $csrfValid) {
    $orderError = "";
    $cartItemsForOrder = cart_get_items($pdo, (int)$_SESSION['user_id']);
    $startdatum = $_POST['startdatum'] ?? '';
    $einddatum = $_POST['einddatum'] ?? '';
    $tijdVan = (string)($_POST['Tijd_Van'] ?? '');
    $tijdTot = (string)($_POST['Tijd_Tot'] ?? '');
    // Server-side validatie van de vrije velden (nooit enkel op 'required' in de browser vertrouwen)
    $locatieNaam = bb_kort_in($_POST['Locatienaam'] ?? '', 150);
    $locatieAdres = bb_kort_in($_POST['Locatieadres'] ?? '', 255);
    $opmerkingen = bb_kort_in($_POST['Bericht'] ?? '', 2000);
    $spotifyPlaylist = trim((string)($_POST['SpotifyPlaylist'] ?? ''));

    if (empty($cartItemsForOrder)) {
        $orderError = "Je winkelwagen is leeg.";
    } elseif ($locatieNaam === '' || $locatieAdres === '') {
        $orderError = "Vul de naam en het volledige adres van de locatie in.";
    } elseif (!preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $tijdVan) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $tijdTot)) {
        $orderError = "Vul een geldige start- en eindtijd in.";
    } elseif ($spotifyPlaylist !== '' && (strlen($spotifyPlaylist) > 500 || !preg_match('~^https://open\.spotify\.com/~i', $spotifyPlaylist))) {
        $orderError = "De Spotify-link moet beginnen met https://open.spotify.com/ (laat het veld leeg als je geen playlist hebt).";
    } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startdatum) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $einddatum)
        || $startdatum > $einddatum || $startdatum < date('Y-m-d')
        || $einddatum > date('Y-m-d', strtotime('+' . CART_AVAILABILITY_WINDOW_DAYS . ' days'))) {
        $orderError = "Kies een geldige huurperiode (startdatum niet in het verleden, einddatum op of na de startdatum, maximaal " . CART_AVAILABILITY_WINDOW_DAYS . " dagen vooruit).";
    } elseif ($startdatum === $einddatum && $tijdVan !== '' && $tijdTot !== '' && ($einddatum . ' ' . $tijdTot) <= ($startdatum . ' ' . $tijdVan)) {
        $orderError = "Kies een geldige huurperiode (de eindtijd moet later liggen dan de starttijd als start- en einddatum gelijk zijn).";
    } elseif (bb_aantal_open_bestellingen($pdo, (int)$_SESSION['user_id']) >= BB_MAX_OPEN_BESTELLINGEN) {
        // Voorkomt dat één account met nepbestellingen alle voorraad vastzet
        $orderError = "Je hebt al " . BB_MAX_OPEN_BESTELLINGEN . " openstaande reservaties. Neem contact met ons op als je nog iets wil reserveren.";
    } elseif (!empty($conflictDates = cart_unavailable_dates($pdo, $cartItemsForOrder, $startdatum, $einddatum))) {
        $orderError = "Eén of meerdere producten uit je winkelwagen zijn niet meer beschikbaar in de gekozen periode (bv. op " . htmlspecialchars($conflictDates[0]) . "). Kies een andere periode.";
    } elseif (!bb_rate_limit($pdo, 'bestelling_' . (int)$_SESSION['user_id'], 5, 86400)) {
        // Als laatste: enkel geldige bestellingen tellen mee voor de daglimiet
        $orderError = "Je plaatste vandaag al meerdere bestellingen. Neem contact met ons op als je nog iets wil reserveren.";
    }

    if ($orderError !== "") {
        $toastNotification = ['type' => 'error', 'message' => $orderError];
    } else {
        try {
            // Staffelkorting: dag 1 = 100%, elke extra huurdag = 25% (BB_STAFFEL_EXTRA_DAG)
            // (24-uursblokken op basis van datum én tijd samen)
            $rentalDays = rental_days($startdatum, $einddatum, $tijdVan, $tijdTot);
            $pdo->beginTransaction();

            // Vergrendel de betrokken productrijen (SELECT ... FOR UPDATE) zodat
            // twee gelijktijdige bestellingen voor dezelfde producten na elkaar
            // verwerkt worden: de tweede ziet dan de reservatie van de eerste.
            $lockIds = array_map(fn($ci) => (int)$ci['product_id'], $cartItemsForOrder);
            sort($lockIds);
            $pdo->prepare("SELECT id FROM products WHERE id IN (" . implode(',', array_fill(0, count($lockIds), '?')) . ") ORDER BY id FOR UPDATE")
                ->execute($lockIds);

            // Binnen de transactie (na de lock) nogmaals de beschikbaarheid checken
            if (!empty(cart_unavailable_dates($pdo, $cartItemsForOrder, $startdatum, $einddatum))) {
                $pdo->rollBack();
                throw new Exception('conflict');
            }

            // Staffelkorting toepassen op de dagprijs; bij een exact passend pakket
            // met vaste_prijs geldt de pakketdagprijs i.p.v. de som van de losse producten
            $fixedPackage = detect_fixed_package_dayprice($popularSets, $cartItemsForOrder);
            $cleanPrice = $fixedPackage !== null
                ? round($fixedPackage['dag_prijs'] * rental_staffel_factor($rentalDays), 2)
                : cart_total($cartItemsForOrder, $rentalDays);

            // KORTINGSCODE server-side opnieuw valideren (nooit vertrouwen op client):
            // bestaat, actief = 1 en CURDATE() binnen geldig_van - geldig_tot.
            $kortingscodeGebruikt = '';
            $kortingBedrag = 0.0;
            $codeData = discount_zoek_geldige($pdo, (string)($_POST['toegepaste_kortingscode'] ?? ''));
            if ($codeData) {
                $kortingBedrag = discount_bereken($codeData, $cleanPrice);
                if ($kortingBedrag > 0) {
                    $kortingscodeGebruikt = $codeData['code'];
                    $cleanPrice = round(max(0, $cleanPrice - $kortingBedrag), 2);
                } else {
                    $kortingBedrag = 0.0;
                }
            }

            // Optionele kolommen (kortingscode, korting_bedrag, spotify_playlist)
            // enkel meenemen als de migratie al uitgevoerd is (graceful fallback).
            $orderKolommen = [
                'klant_id'     => (int)$_SESSION['user_id'],
                'locatienaam'  => $locatieNaam,
                'locatieadres' => $locatieAdres,
                'startdatum'   => $startdatum,
                'einddatum'    => $einddatum,
                'tijd_van'     => $tijdVan,
                'tijd_tot'     => $tijdTot,
                'totaalprijs'  => $cleanPrice,
                'opmerkingen'  => $opmerkingen,
            ];
            if (bb_kolom_bestaat($pdo, 'orders', 'kortingscode') && bb_kolom_bestaat($pdo, 'orders', 'korting_bedrag')) {
                $orderKolommen['kortingscode'] = $kortingscodeGebruikt !== '' ? $kortingscodeGebruikt : null;
                $orderKolommen['korting_bedrag'] = $kortingBedrag;
            } elseif ($kortingscodeGebruikt !== '') {
                error_log('Kolommen kortingscode/korting_bedrag ontbreken: voer sql/kortingscodes_migratie.sql uit.');
            }
            $spotifyOpgeslagen = false;
            if ($spotifyPlaylist !== '' && bb_kolom_bestaat($pdo, 'orders', 'spotify_playlist')) {
                $orderKolommen['spotify_playlist'] = $spotifyPlaylist;
                $spotifyOpgeslagen = true;
            }
            $stmt = $pdo->prepare("INSERT INTO orders (" . implode(', ', array_keys($orderKolommen)) . ") VALUES (" . implode(', ', array_fill(0, count($orderKolommen), '?')) . ")");
            $stmt->execute(array_values($orderKolommen));
            
            $orderId = $pdo->lastInsertId();

            $stmtItem = $pdo->prepare("INSERT INTO order_items (order_id, product_id, aantal, prijs_per_stuk) VALUES (?, ?, ?, ?)");
            $bestelling_samenvatting = "\n--- Bestelde artikelen ---\n";

            foreach ($cartItemsForOrder as $cartItem) {
                $stmtItem->execute([$orderId, $cartItem['product_id'], $cartItem['aantal'], $cartItem['prijs']]);
                $bestelling_samenvatting .= $cartItem['naam'] . " (ID: " . $cartItem['product_id'] . "): " . $cartItem['aantal'] . " stuks\n";
            }

            // Winkelwagen leegmaken (UPDATE aantal = 0, geen DELETE-rechten nodig)
            cart_clear($pdo, (int)$_SESSION['user_id']);

            if ($pdo->commit()) {
                $klant_email = $_SESSION['user_email'];
                $klant_naam  = $_SESSION['user_naam'];
                
                $subject_klant = "Bevestiging van je bestelling bij Beam & Bass (#$orderId)";

                $bericht_klant = "Beste $klant_naam,\n\n";
                $bericht_klant .= "Bedankt voor je bestelling! We hebben deze in goede orde ontvangen.\n";
                $bericht_klant .= "Bestelnummer: #$orderId\n";
                $bericht_klant .= "Locatie: " . $locatieNaam . "\n";
                $bericht_klant .= "Huurperiode: van $startdatum ($tijdVan) tot $einddatum ($tijdTot) — $rentalDays huurdag" . ($rentalDays === 1 ? '' : 'en') . "\n\n";
                $bericht_klant .= "Details van je bestelling:\n";
                $bericht_klant .= $bestelling_samenvatting;
                if ($spotifyPlaylist !== '') {
                    $bericht_klant .= "\nSpotify-playlist voor de DJ: $spotifyPlaylist\n";
                }
                if ($kortingscodeGebruikt !== '') {
                    $bericht_klant .= "\nKortingscode: $kortingscodeGebruikt (korting: -€" . number_format($kortingBedrag, 2, ',', '.') . ")\n";
                }
                $bericht_klant .= "\nTotaalprijs: €" . number_format($cleanPrice, 2, ',', '.') . "\n\n";
                $bericht_klant .= "We nemen zo snel mogelijk contact met je op.\n\n";
                $bericht_klant .= "Met vriendelijke groet,\nBeam & Bass";

                if (!bb_mail($klant_email, $subject_klant, $bericht_klant, BB_MAIL_ADMIN)) {
                    error_log('Bevestigingsmail mislukt voor bestelling #' . $orderId . ' (klant: ' . $klant_email . ')');
                }

                // Directe admin-notificatie per mail (via bb_mail; klantadres in Reply-To)
                $admin_email = BB_MAIL_ADMIN;
                $subject_admin = "Nieuwe bestelling #$orderId - Beam & Bass";

                $admin_telefoon = (isset($profileData) && is_array($profileData) && !empty($profileData['telefoon'])) ? $profileData['telefoon'] : '-';
                $bericht_admin  = "Nieuwe bestelling ontvangen via de website.\n\n";
                $bericht_admin .= "Bestelnummer: #$orderId\n";
                $bericht_admin .= "Klantnaam: $klant_naam\n";
                $bericht_admin .= "E-mailadres: $klant_email\n";
                $bericht_admin .= "Telefoonnummer: $admin_telefoon\n";
                $bericht_admin .= "Huurperiode: van $startdatum ($tijdVan) tot $einddatum ($tijdTot)\n";
                $bericht_admin .= "Locatie: " . $locatieNaam . ", " . $locatieAdres . "\n";
                $bericht_admin .= $bestelling_samenvatting;
                if ($kortingscodeGebruikt !== '') {
                    $bericht_admin .= "\nKortingscode: $kortingscodeGebruikt (-€" . number_format($kortingBedrag, 2, ',', '.') . ")\n";
                }
                $bericht_admin .= "\nEindbedrag: €" . number_format($cleanPrice, 2, ',', '.') . "\n";
                $bericht_admin .= "Opmerkingen: " . ($opmerkingen !== '' ? $opmerkingen : '-') . "\n";
                if ($spotifyPlaylist !== '') {
                    $bericht_admin .= "Spotify-playlist: $spotifyPlaylist" . ($spotifyOpgeslagen ? '' : ' (niet in de database: kolom spotify_playlist ontbreekt nog)') . "\n";
                }

                if (!bb_mail($admin_email, $subject_admin, $bericht_admin, $klant_email)) {
                    error_log('Admin-notificatie mislukt voor bestelling #' . $orderId);
                }
            }

            // Google Agenda-link voor de koper (lokale Belgische tijd, zonder Z)
            $orderGcalUrl = build_google_calendar_url(
                'Beam & Bass Verhuur',
                $startdatum,
                $einddatum,
                $tijdVan,
                $tijdTot,
                trim($locatieNaam . ', ' . $locatieAdres),
                "Huurperiode: $startdatum $tijdVan tot $einddatum $tijdTot\n" .
                "Locatie: " . $locatieNaam . ", " . $locatieAdres
            );
            $orderSuccessGcalUrl = $orderGcalUrl;
            $orderSuccessOrderId = $orderId;

            $toastNotification = ['type' => 'success', 'message' => 'Bestelling #' . $orderId . ' succesvol ontvangen!'];
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($e->getMessage() === 'conflict') {
                $toastNotification = ['type' => 'error', 'message' => 'Een product uit je winkelwagen is in de gekozen periode niet meer beschikbaar. Kies een andere periode.'];
            } else {
                error_log('Bestelling opslaan mislukt: ' . $e->getMessage());
                $toastNotification = ['type' => 'error', 'message' => 'Er ging iets mis bij het verwerken van je bestelling. Probeer het later opnieuw.'];
            }
        }
    }
}		


$cartItems = [];
$cartTotal = 0;
$cartCount = 0;
$cartUnavailableDates = [];
if (isset($_SESSION['user_id'])) {
    try {
        $cartItems = cart_get_items($pdo, (int)$_SESSION['user_id']);
        $cartTotal = cart_total($cartItems);
        $cartCount = cart_count($cartItems);
        $cartUnavailableDates = cart_unavailable_dates($pdo, $cartItems, date('Y-m-d'), date('Y-m-d', strtotime('+' . CART_AVAILABILITY_WINDOW_DAYS . ' days')));
    } catch (\PDOException $e) {
        error_log('Winkelwagen ophalen mislukt: ' . $e->getMessage());
    }
}
function bb_render_cart_overlay() {
    global $cartItems, $cartTotal, $reviews, $bbReviewGemiddelde, $bbReviewUitgelicht;
    if (!isset($_SESSION['user_id'])) {
        return;
    }
    // Spotify-vak tonen als er een DJ (visual_role 'dj') in de winkelwagen zit
    $heeftDj = false;
    foreach ($cartItems as $ci) {
        if (($ci['role'] ?? '') === 'dj') { $heeftDj = true; break; }
    }
?>		<div id="cartOverlay" class="overlay bb-hidden">
			<div class="auth-container">
				<span class="close-btn" data-bb-action="toggleCartOverlay">&times;</span>
				<h2>Winkelwagen</h2>

				<p id="cartEmptyMsg" class="<?php echo empty($cartItems) ? '' : 'bb-hidden'; ?>">Je winkelwagen is leeg.</p>

				<div id="cartItemsList">
					<?php foreach ($cartItems as $item): ?>
					<div class="cart-row">
						<span class="cart-name"><?php echo htmlspecialchars($item['naam']); ?></span>
						<span>€<?php echo number_format($item['prijs'], 2, ',', '.'); ?></span>
						<span class="cart-qty-display" title="Aantal">× <?php echo (int)$item['aantal']; ?></span>
						<span class="cart-subtotal">€<?php echo number_format($item['prijs'] * $item['aantal'], 2, ',', '.'); ?></span>
						<button type="button" class="btn-icon-remove" data-bb-action="removeCartItem" data-product-id="<?php echo (int)$item['product_id']; ?>" title="Verwijderen" aria-label="Verwijderen">
							<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"></path><path d="M10 11v6"></path><path d="M14 11v6"></path><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"></path></svg>
						</button>
					</div>
					<?php endforeach; ?>
				</div>

				<div id="cartCheckoutBox" class="cart-checkout<?php echo empty($cartItems) ? ' bb-hidden' : ''; ?>">
					<!-- KORTINGSCODE -->
					<div id="kortingscodeRij" class="discount-row">
						<input type="text" id="kortingscodeInput" placeholder="Kortingscode (bv. FUIF20)" autocomplete="off" class="discount-input">
						<button type="button" id="kortingscodeBtn" data-bb-action="applyDiscountCode" class="btn-accent">Toepassen</button>
						<button type="button" id="kortingscodeVerwijder" data-bb-action="removeDiscountCode" class="btn-secondary bb-hidden">Verwijderen</button>
					</div>
					<p id="kortingsregel" class="discount-line bb-hidden"></p>
					<p class="cart-total-line">Totaalprijs: <span id="cartTotal">€<?php echo number_format($cartTotal, 2, ',', '.'); ?></span></p>
					<button type="button" data-bb-action="clearCart" class="btn-muted">Winkelwagen leegmaken</button>

					<hr class="hr-soft">
					<h3>Gegevens huurperiode</h3>
					<form id="checkoutForm" method="POST" action="index.php#huren">
						<?php echo csrf_field(); ?>
						<input type="hidden" name="startdatum" id="startdatum" required>
						<input type="hidden" name="einddatum" id="einddatum" required>
						<input type="hidden" name="toegepaste_kortingscode" id="toegepasteKortingscode" value="">

						<label>Huurperiode:</label>
						<div class="checkout-calendar-wrap">
							<div class="rental-calendar">
								<div class="cal-header">
									<button type="button" class="cal-nav-btn" data-bb-action="calNav" data-dir="-1">‹</button>
									<span id="calMonthLabel" class="cal-month-label"></span>
									<button type="button" class="cal-nav-btn" data-bb-action="calNav" data-dir="1">›</button>
								</div>
								<div id="calGrid" class="cal-grid"></div>
								<p class="cal-legend">
									<span class="cal-legend-unavailable">■</span> niet beschikbaar &nbsp;
									<span class="cal-legend-selected">■</span> geselecteerd
								</p>
							</div>
							<p id="rentalPeriodLabel" class="rental-period-label">Kies een start- en einddatum in de kalender.</p>
						</div>

						<label>Huurtijd:</label>
						<div class="field-group field-group-center">
							Van <input type="time" name="Tijd_Van" required>
							Tot <input type="time" name="Tijd_Tot" required>
						</div>

						<label for="Locatienaam">Locatienaam:</label>
						<input type="text" id="Locatienaam" class="locatie-input" name="Locatienaam" placeholder="Locatienaam evenement" maxlength="150" required>

						<label for="Locatieadres">Locatieadres:</label>
						<input type="text" id="Locatieadres" class="locatie-input" name="Locatieadres" placeholder="Volledig adres van de locatie" maxlength="255" required>

						<label for="Bericht">Opmerkingen:</label>
						<textarea id="Bericht" name="Bericht" placeholder="Opmerkingen" maxlength="2000"></textarea>
						<div id="spotifyVak" class="<?php echo $heeftDj ? '' : 'bb-hidden'; ?>">
							<label for="SpotifyPlaylist">Spotify-playlist (optioneel):</label>
							<input type="url" id="SpotifyPlaylist" name="SpotifyPlaylist" class="locatie-input" placeholder="https://open.spotify.com/playlist/..." maxlength="500" pattern="https://open\.spotify\.com/.*">
							<small class="muted">Kopieer hier de link van je Spotify-playlist, dan stemt de DJ de muziek daarop af.</small>
						</div>

						<?php if (!empty($bbReviewUitgelicht)): ?>
						<!-- Review vlak bij de bestelknop: sociale bevestiging op het moment van beslissen -->
						<figure class="cart-review">
							<blockquote class="cart-review-tekst">"<?php echo htmlspecialchars($bbReviewUitgelicht['bericht']); ?>"</blockquote>
							<figcaption class="cart-review-bron">
								<span class="review-stars" aria-label="<?php echo (int)$bbReviewUitgelicht['sterren']; ?> op 5 sterren"><?php echo str_repeat('★', (int)$bbReviewUitgelicht['sterren']); ?></span>
								<?php echo htmlspecialchars($bbReviewUitgelicht['klant_naam']); ?>
								<?php if ($bbReviewGemiddelde !== null && count($reviews) > 1): ?>
									&middot; gemiddeld <?php echo number_format($bbReviewGemiddelde, 1, ',', ''); ?>/5 uit <?php echo count($reviews); ?> reviews
								<?php endif; ?>
							</figcaption>
						</figure>
						<?php endif; ?>

						<div class="form-actions">
							<button type="submit" name="confirm_order">Bestelling bevestigen</button>
						</div>
					</form>
				</div>
			</div>
		</div><?php
}
