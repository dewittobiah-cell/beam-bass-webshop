<?php
// ============================================================================
// AUTHENTICATIE & PROFIEL — POST-afhandeling (inloggen met rate-limiting,
// registreren, profiel opslaan, wachtwoord resetten, account verwijderen)
// én de bijbehorende HTML-overlays (#authOverlay, #resetPasswordOverlay,
// #profileOverlay). Wordt bovenaan index.php ge-include (vóór de output);
// de overlays worden in de body gerenderd via bb_render_auth_overlays().
// ============================================================================
// Waarde uit $_POST als tekst (arrays en andere types worden een lege string)
function bb_post_tekst(string $sleutel): string {
    $waarde = $_POST[$sleutel] ?? '';
    return is_string($waarde) ? $waarde : '';
}

// Login afronden: nieuwe sessie-id, gebruikersgegevens en vingerafdruk in de sessie
function bb_login_voltooien(array $user): void {
    session_regenerate_id(true);
    unset($_SESSION['bb_2fa_user_id'], $_SESSION['bb_2fa_tijd'], $_SESSION['bb_2fa_pogingen']);
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['user_naam'] = $user['naam'];
    $_SESSION['user_email'] = $user['email'];
    $_SESSION['user_rol'] = $user['rol'];
    bb_sessie_vingerafdruk_zetten((string)$user['wachtwoord']);
    header("Location: index.php#huren");
    exit;
}

// E-mailbevestiging (sql/beveiliging_migratie.sql) beschikbaar?
function bb_verificatie_beschikbaar(PDO $pdo): bool {
    return bb_kolom_bestaat($pdo, 'users', 'email_geverifieerd') && bb_kolom_bestaat($pdo, 'users', 'verificatie_token');
}

// Nieuwe bevestigingslink aanmaken en mailen (max. 3 per uur per account).
// In de database staat alleen de hash van het token.
function bb_verificatie_mail_versturen(PDO $pdo, int $userId, string $email): void {
    if (!bb_rate_limit($pdo, 'verifmail_' . $userId, 3, 3600)) {
        return;
    }
    $token = bb_token();
    $pdo->prepare("UPDATE users SET verificatie_token = ?, verificatie_vervaltijd = ? WHERE id = ?")
        ->execute([hash('sha256', $token), date('Y-m-d H:i:s', time() + BB_VERIFICATIE_TTL_SECONDS), $userId]);
    $link = BB_BASE_URL . 'index.php?verifieer=' . $token;
    $body = "Hallo,\n\n"
        . "Bevestig je e-mailadres om je account bij Beam & Bass te activeren:\n"
        . $link . "\n\n"
        . "De link is " . (int)(BB_VERIFICATIE_TTL_SECONDS / 3600) . " uur geldig. Heb je geen account aangemaakt? Dan mag je deze mail negeren.\n\n"
        . "Met vriendelijke groet,\nBeam & Bass";
    if (!bb_mail($email, 'Bevestig je account bij Beam & Bass', $body)) {
        error_log('Bevestigingsmail mislukt voor gebruiker #' . $userId);
    }
}

// AANMELDEN
$auth_message = "";

// Eenmalige melding na een redirect (bv. na het aanklikken van een bevestigingslink)
if (!empty($_SESSION['bb_auth_flash'])) {
    $auth_message = (string)$_SESSION['bb_auth_flash'];
    unset($_SESSION['bb_auth_flash']);
}

// Bevestigingslink uit de registratiemail (?verifieer=<token>)
if (isset($_GET['verifieer']) && is_string($_GET['verifieer']) && bb_verificatie_beschikbaar($pdo)) {
    $stmtV = $pdo->prepare("SELECT id, verificatie_vervaltijd FROM users WHERE verificatie_token = ? AND email_geverifieerd = 0");
    $stmtV->execute([hash('sha256', $_GET['verifieer'])]);
    $rijV = $stmtV->fetch();
    if ($rijV && $rijV['verificatie_vervaltijd'] && strtotime($rijV['verificatie_vervaltijd']) > time()) {
        $pdo->prepare("UPDATE users SET email_geverifieerd = 1, verificatie_token = NULL, verificatie_vervaltijd = NULL WHERE id = ?")
            ->execute([(int)$rijV['id']]);
        $_SESSION['bb_auth_flash'] = "Je e-mailadres is bevestigd. Je kan nu inloggen.";
    } else {
        $_SESSION['bb_auth_flash'] = "Deze bevestigingslink is ongeldig of vervallen. Log in met je e-mailadres en wachtwoord, dan sturen we een nieuwe link.";
    }
    // PRG: token uit de adresbalk en browsergeschiedenis halen
    header("Location: index.php");
    exit;
}

// Tweede stap van het inloggen (2FA) bezig? Maximaal 5 minuten geldig.
$bb2faBezig = !empty($_SESSION['bb_2fa_user_id']) && (time() - (int)($_SESSION['bb_2fa_tijd'] ?? 0)) <= 300;
if (!$bb2faBezig) {
    unset($_SESSION['bb_2fa_user_id'], $_SESSION['bb_2fa_tijd'], $_SESSION['bb_2fa_pogingen']);
}

if ($_SERVER["REQUEST_METHOD"] == "POST" && !$csrfValid) {
    $auth_message = "Ongeldige of verlopen aanvraag. Herlaad de pagina en probeer opnieuw.";
}
if ($_SERVER["REQUEST_METHOD"] == "POST" && $csrfValid) {
    // 2FA: code uit de authenticator-app
    if (isset($_POST['login_2fa_annuleer'])) {
        unset($_SESSION['bb_2fa_user_id'], $_SESSION['bb_2fa_tijd'], $_SESSION['bb_2fa_pogingen']);
        $bb2faBezig = false;
    } elseif (isset($_POST['login_2fa'])) {
        $pendingId = (int)($_SESSION['bb_2fa_user_id'] ?? 0);
        if (!$bb2faBezig || $pendingId <= 0) {
            $auth_message = "Je aanmelding is verlopen. Log opnieuw in.";
        } elseif ((int)($_SESSION['bb_2fa_pogingen'] ?? 0) >= 5 || !bb_rate_limit($pdo, '2fa_' . $pendingId, 5, 900)) {
            unset($_SESSION['bb_2fa_user_id'], $_SESSION['bb_2fa_tijd'], $_SESSION['bb_2fa_pogingen']);
            $bb2faBezig = false;
            $auth_message = "Te veel foute codes. Log over enkele minuten opnieuw in.";
        } else {
            $stmt2 = $pdo->prepare("SELECT * FROM users WHERE id = ?");
            $stmt2->execute([$pendingId]);
            $user2 = $stmt2->fetch(PDO::FETCH_ASSOC);
            $laatste = ($user2 && $user2['totp_laatste_stap'] !== null) ? (int)$user2['totp_laatste_stap'] : null;
            $stap = $user2 ? bb_totp_controleer((string)$user2['totp_secret'], bb_post_tekst('totp_code'), $laatste) : null;
            if ($stap !== null) {
                // Code maar één keer bruikbaar: alleen doorgaan als deze stap nieuwer is dan de vorige
                $upd = $pdo->prepare("UPDATE users SET totp_laatste_stap = ? WHERE id = ? AND (totp_laatste_stap IS NULL OR totp_laatste_stap < ?)");
                $upd->execute([$stap, $pendingId, $stap]);
                if ($upd->rowCount() > 0) {
                    bb_rate_limit_reset($pdo, '2fa_' . $pendingId);
                    bb_login_voltooien($user2);
                }
            }
            $_SESSION['bb_2fa_pogingen'] = (int)($_SESSION['bb_2fa_pogingen'] ?? 0) + 1;
            $auth_message = "Onjuiste of al gebruikte code. Probeer het opnieuw met de volgende code.";
        }
    }

    if (isset($_POST['login'])) {
        // Rate-limiting per account én per IP via de database (sessie-tellers
        // zijn te omzeilen door simpelweg cookies te wissen).
        $loginEmail = trim($_POST['email'] ?? '');
        $loginIp = bb_client_ip();
        $keyAccount = 'login_' . hash('sha256', strtolower($loginEmail) . '|' . $loginIp);
        $keyIp = 'loginip_' . $loginIp;
        $dbLimited = !bb_rate_limit($pdo, $keyAccount, 5, 900) || !bb_rate_limit($pdo, $keyIp, 30, 900);

        $now = time();
        if ($dbLimited || ($_SESSION['login_locked_until'] ?? 0) > $now) {
            $auth_message = "Te veel mislukte pogingen. Probeer het over enkele minuten opnieuw.";
        } else {
            $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
            $stmt->execute([$loginEmail]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            $loginWachtwoord = bb_post_tekst('wachtwoord');
            if (!$user) {
                // Even lang rekenen als bij een bestaand account (geen user-enumeration via de reactietijd)
                bb_dummy_password_verify($loginWachtwoord);
            }

            if ($user && password_verify($loginWachtwoord, $user['wachtwoord'])) {
                unset($_SESSION['login_attempts'], $_SESSION['login_locked_until']);
                // Alleen de teller van dit account resetten, NIET die van het IP:
                // anders kan iemand met een eigen account de IP-limiet steeds
                // terugzetten en zo andere accounts blijven proberen.
                bb_rate_limit_reset($pdo, $keyAccount);

                if (bb_verificatie_beschikbaar($pdo) && (int)$user['email_geverifieerd'] === 0) {
                    // Pas melden NA een juist wachtwoord (anders verraadt dit welke adressen bestaan)
                    bb_verificatie_mail_versturen($pdo, (int)$user['id'], (string)$user['email']);
                    $auth_message = "Bevestig eerst je e-mailadres. We stuurden je een nieuwe bevestigingslink (kijk ook in je spam).";
                } elseif (bb_2fa_beschikbaar($pdo) && !empty($user['totp_secret'])) {
                    // Tweede stap: code uit de authenticator-app vragen
                    session_regenerate_id(true);
                    $_SESSION['bb_2fa_user_id'] = (int)$user['id'];
                    $_SESSION['bb_2fa_tijd'] = time();
                    $_SESSION['bb_2fa_pogingen'] = 0;
                    header("Location: index.php");
                    exit;
                } else {
                    bb_login_voltooien($user);
                }
            } else {
                $_SESSION['login_attempts'] = ($_SESSION['login_attempts'] ?? 0) + 1;
                if ($_SESSION['login_attempts'] >= 5) {
                    $_SESSION['login_locked_until'] = $now + 300;
                    $auth_message = "Te veel mislukte pogingen. Probeer het over enkele minuten opnieuw.";
                } else {
                    $auth_message = "Onjuiste gegevens.";
                }
            }
        }
    }
	
    if (isset($_POST['register'])) {
        $regEmail = filter_var(trim(bb_post_tekst('email')), FILTER_VALIDATE_EMAIL);
        $regWachtwoord = bb_post_tekst('wachtwoord');
        $regVelden = [
            'naam'         => bb_kort_in(bb_post_tekst('naam'), 100),
            'telefoon'     => bb_kort_in(bb_post_tekst('telefoon'), 20), // kolom users.telefoon = VARCHAR(20)
            'straatnaam'   => bb_kort_in(bb_post_tekst('straatnaam'), 150),
            'straatnummer' => bb_kort_in(bb_post_tekst('straatnummer'), 20),
            'postcode'     => bb_kort_in(bb_post_tekst('postcode'), 10),
            'gemeente'     => bb_kort_in(bb_post_tekst('gemeente'), 100),
        ];

        // Rate-limit per IP: voorkomt dat een bot massaal accounts aanmaakt of
        // via "bestaat al" e-mailadressen afschuimt
        if (!bb_rate_limit($pdo, 'register_' . bb_client_ip(), 5, 3600)) {
            $auth_message = "Te veel registratiepogingen. Probeer het over een uur opnieuw.";
        } elseif ($regEmail === false) {
            $auth_message = "Vul een geldig e-mailadres in.";
        } elseif (in_array('', $regVelden, true)) {
            $auth_message = "Vul alle velden in (naam, GSM-nummer en volledig adres).";
        } elseif (!preg_match('/^[0-9+\s\/().-]{8,20}$/', $regVelden['telefoon'])) {
            $auth_message = "Vul een geldig GSM-nummer in.";
        } elseif (strlen($regWachtwoord) < 8) {
            $auth_message = "Wachtwoord moet minstens 8 tekens bevatten.";
        } elseif ($regWachtwoord !== bb_post_tekst('wachtwoord_bevestig')) {
            $auth_message = "De twee wachtwoorden komen niet overeen.";
        } else {
            $verificatieActief = bb_verificatie_beschikbaar($pdo);
            // Met e-mailbevestiging: altijd dezelfde melding, of het adres nu al
            // een account heeft of niet (geen user-enumeration).
            $regGeneriek = "Bijna klaar! We stuurden je een mail met een link om je account te bevestigen (kijk ook in je spam).";
            $stmtBestaat = $pdo->prepare("SELECT id FROM users WHERE email = ?");
            $stmtBestaat->execute([$regEmail]);
            if ($stmtBestaat->fetchColumn() !== false) {
                if ($verificatieActief) {
                    // De echte eigenaar van het adres krijgt een seintje (max. 1 per uur)
                    if (bb_rate_limit($pdo, 'regbestaat_' . hash('sha256', strtolower($regEmail)), 1, 3600)) {
                        bb_mail($regEmail, 'Je hebt al een account bij Beam & Bass',
                            "Hallo,\n\nIemand (misschien jij) probeerde een nieuw account aan te maken met dit e-mailadres, maar je hebt al een account.\n\n"
                            . "Log in via " . BB_BASE_URL . "index.php of vraag daar een nieuw wachtwoord aan via \"Wachtwoord vergeten?\".\n\n"
                            . "Was jij dit niet? Dan hoef je niets te doen.\n\nMet vriendelijke groet,\nBeam & Bass");
                    }
                    $auth_message = $regGeneriek;
                } else {
                    $auth_message = "Er bestaat al een account met dit e-mailadres. Log in of vraag een nieuw wachtwoord aan.";
                }
            } else {
                $hash = password_hash($regWachtwoord, PASSWORD_DEFAULT);
                try {
                    // rol niet meegeven: de kolom staat standaard op 'klant' (en
                    // na sql/db_rechten_aanscherpen.sql mag de site rol niet eens zetten)
                    $regKolommen = ['naam', 'email', 'wachtwoord', 'telefoon', 'straatnaam', 'straatnummer', 'postcode', 'gemeente'];
                    $regWaarden = [$regVelden['naam'], $regEmail, $hash, $regVelden['telefoon'], $regVelden['straatnaam'], $regVelden['straatnummer'], $regVelden['postcode'], $regVelden['gemeente']];
                    if ($verificatieActief) {
                        $regKolommen[] = 'email_geverifieerd';
                        $regWaarden[] = 0;
                    }
                    $stmt = $pdo->prepare("INSERT INTO users (" . implode(', ', $regKolommen) . ") VALUES (" . implode(', ', array_fill(0, count($regKolommen), '?')) . ")");
                    $stmt->execute($regWaarden);
                    if ($verificatieActief) {
                        bb_verificatie_mail_versturen($pdo, (int)$pdo->lastInsertId(), $regEmail);
                        $auth_message = $regGeneriek;
                    } else {
                        $auth_message = "Registratie gelukt! Je kunt nu inloggen.";
                    }
                } catch (Exception $e) {
                    error_log('Registratie mislukt: ' . $e->getMessage());
                    $auth_message = "Registreren is niet gelukt. Probeer het later opnieuw.";
                }
            }
        }
    }
}

$profileData = null;
if (isset($_SESSION['user_id'])) {
	$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
	$stmt->execute([$_SESSION['user_id']]);
	$profileData = $stmt->fetch();

	// Rol altijd uit de database halen: als een account van rol verandert
	// (bv. admin -> klant) geldt dat direct, zonder opnieuw inloggen.
	if ($profileData && isset($profileData['rol']) && bb_sessie_vingerafdruk_ok($profileData)) {
		$_SESSION['user_rol'] = $profileData['rol'];
	} else {
		// Account bestaat niet (meer) of het wachtwoord is intussen gewijzigd
		// (bv. na een reset op een ander toestel): sessie ongeldig maken
		bb_sessie_beeindigen();
		header("Location: index.php");
		exit;
	}

	// Bestelgeschiedenis van deze klant (voor "Mijn Profiel")
	try {
		$stmt_myorders = $pdo->prepare("
			SELECT o.*
			FROM orders o
			WHERE o.klant_id = ?
			ORDER BY o.created_at DESC
			LIMIT 30
		");
		$stmt_myorders->execute([(int)$_SESSION['user_id']]);
		$myOrders = $stmt_myorders->fetchAll();

		$myOrderItems = [];
		if (!empty($myOrders)) {
			$ids = array_map(fn($o) => (int)$o['id'], $myOrders);
			$inSql = implode(',', array_fill(0, count($ids), '?'));
			$stmt_myitems = $pdo->prepare("
				SELECT oi.order_id, oi.product_id, oi.aantal, oi.prijs_per_stuk, p.naam
				FROM order_items oi
				JOIN products p ON p.id = oi.product_id
				WHERE oi.order_id IN ($inSql)
				ORDER BY p.naam ASC
			");
			$stmt_myitems->execute($ids);
			foreach ($stmt_myitems->fetchAll() as $row) {
				$myOrderItems[(int)$row['order_id']][] = $row;
			}
		}
	} catch (\PDOException $e) {
		error_log('Bestelgeschiedenis ophalen mislukt: ' . $e->getMessage());
		$myOrders = [];
		$myOrderItems = [];
	}
}

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['save_profile']) && $csrfValid && $profileData) {
    $emailNieuw = filter_var(trim(bb_post_tekst('update_email')), FILTER_VALIDATE_EMAIL);
    $nieuwWachtwoord = bb_post_tekst('nieuw_wachtwoord');
    // Zelfde grenzen als bij registreren (en de kolombreedtes in de database)
    $profielVelden = [
        'naam'         => bb_kort_in(bb_post_tekst('update_naam'), 100),
        'telefoon'     => bb_kort_in(bb_post_tekst('update_telefoon'), 20),
        'straatnaam'   => bb_kort_in(bb_post_tekst('update_straat'), 150),
        'straatnummer' => bb_kort_in(bb_post_tekst('update_nummer'), 20),
        'postcode'     => bb_kort_in(bb_post_tekst('update_postcode'), 10),
        'gemeente'     => bb_kort_in(bb_post_tekst('update_gemeente'), 100),
    ];
    $emailOud = (string)$profileData['email'];
    $emailGewijzigd = $emailNieuw !== false && strcasecmp($emailNieuw, $emailOud) !== 0;
    $fout = '';

    if ($emailNieuw === false) {
        $fout = 'Vul een geldig e-mailadres in.';
    } elseif (in_array('', $profielVelden, true)) {
        $fout = 'Vul alle velden in (naam, GSM-nummer en volledig adres).';
    } elseif (!preg_match('/^[0-9+\s\/().-]{8,20}$/', $profielVelden['telefoon'])) {
        $fout = 'Vul een geldig GSM-nummer in.';
    } elseif ($nieuwWachtwoord !== '' && strlen($nieuwWachtwoord) < 8) {
        $fout = 'Nieuw wachtwoord moet minstens 8 tekens bevatten.';
    } elseif ($nieuwWachtwoord !== '' && $nieuwWachtwoord !== bb_post_tekst('bevestig_wachtwoord')) {
        $fout = 'Wachtwoorden komen niet overeen!';
    } elseif (($nieuwWachtwoord !== '' || $emailGewijzigd)
        && !password_verify(bb_post_tekst('huidig_wachtwoord'), (string)$profileData['wachtwoord'])) {
        // Wachtwoord én e-mailadres wijzigen ALLEEN na controle van het huidige
        // wachtwoord: wie een sessie overneemt, kan anders zijn eigen adres
        // invullen, een reset aanvragen en zo het account kapen.
        $fout = $emailGewijzigd && $nieuwWachtwoord === ''
            ? 'Vul je huidige wachtwoord in om je e-mailadres te wijzigen.'
            : 'Huidig wachtwoord is onjuist.';
    }

    if ($fout !== '') {
        $toastNotification = ['type' => 'error', 'message' => $fout];
    } else {
        try {
            $pdo->beginTransaction();
            $nieuweHash = null;
            if ($nieuwWachtwoord !== '') {
                $nieuweHash = password_hash($nieuwWachtwoord, PASSWORD_DEFAULT);
                $stmt_pass = $pdo->prepare("UPDATE users SET wachtwoord = ? WHERE id = ?");
                $stmt_pass->execute([$nieuweHash, $_SESSION['user_id']]);
            }
            $stmt = $pdo->prepare("UPDATE users SET naam = ?, email = ?, telefoon = ?, straatnaam = ?, straatnummer = ?, postcode = ?, gemeente = ? WHERE id = ?");
            $stmt->execute([
                $profielVelden['naam'],
                $emailNieuw,
                $profielVelden['telefoon'],
                $profielVelden['straatnaam'],
                $profielVelden['straatnummer'],
                $profielVelden['postcode'],
                $profielVelden['gemeente'],
                $_SESSION['user_id']
            ]);
            $pdo->commit();

            if ($nieuweHash !== null) {
                // Deze sessie blijft geldig; alle andere sessies van dit account vervallen
                session_regenerate_id(true);
                bb_sessie_vingerafdruk_zetten($nieuweHash);
            }
            if ($emailGewijzigd) {
                // Seintje naar het OUDE adres, zodat een ongewenste wijziging opvalt
                bb_mail($emailOud, 'Je e-mailadres bij Beam & Bass is gewijzigd',
                    "Hallo,\n\nHet e-mailadres van je account bij Beam & Bass werd zonet gewijzigd naar: $emailNieuw\n\n"
                    . "Was jij dit niet? Neem dan meteen contact op via " . BB_PUBLIEK_EMAIL . ".\n\nMet vriendelijke groet,\nBeam & Bass");
            }
            $profileData = array_merge($profileData, $profielVelden, ['email' => $emailNieuw]); // formulier toont de nieuwe gegevens
            $_SESSION['user_naam'] = $profielVelden['naam'];
            $_SESSION['user_email'] = $emailNieuw;
            $toastNotification = ['type' => 'success', 'message' => 'Profiel bijgewerkt!'];
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Profiel bijwerken mislukt: ' . $e->getMessage());
            $toastNotification = ['type' => 'error', 'message' => 'Bijwerken mislukt (bestaat het e-mailadres al?). Probeer het later opnieuw.'];
        }
    }
}


if (isset($_POST['request_reset']) && $csrfValid) {
    $email = filter_var($_POST['reset_email'] ?? '', FILTER_VALIDATE_EMAIL);
    $ip = bb_client_ip();
    // Max. 3 reset-aanvragen per uur per e-mailadres+IP (anti mail-spam)
    $rateKey = 'reset_' . hash('sha256', strtolower((string)$email) . '|' . $ip);

    if ($email !== false && bb_rate_limit($pdo, $rateKey, 3, 3600)) {
        $token = bin2hex(random_bytes(32));
        // Alleen de hash van het token gaat de database in (bij DB-leak geen bruikbare tokens)
        $tokenHash = hash('sha256', $token);
        $expiry = date('Y-m-d H:i:s', time() + RESET_TOKEN_TTL_SECONDS); // reset-token max. 1 uur geldig

        $stmt = $pdo->prepare("UPDATE users SET token_reset = ?, token_vervaltijd = ? WHERE email = ?");
        $stmt->execute([$tokenHash, $expiry, $email]);

        if ($stmt->rowCount() > 0) {
            // Reset-link op de vaste basis-URL (BB_BASE_URL in config.php), niet
            // op de vervalsbare Host-header. Verzending via bb_mail().
            $reset_link = BB_BASE_URL . 'index.php?token=' . $token;
            if (!bb_mail($email, "Wachtwoord opnieuw instellen", "Klik hier om je wachtwoord opnieuw in te stellen: " . $reset_link)) {
                error_log('Reset-mail mislukt voor ' . $email);
            }
        }
    }
    // Altijd dezelfde melding tonen (geen user-enumeration)
    $toastNotification = ['type' => 'success', 'message' => 'Als dit adres bekend is, ontvang je een resetlink.'];
}


$resetTokenUser = null;
$resetTokenError = "";
$resetTokenSuccess = "";
$resetToken = $_GET['token'] ?? ($_POST['reset_token'] ?? null);
if (!is_string($resetToken) || $resetToken === '') {
    $resetToken = null;
}
if ($resetToken) {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE token_reset = ?");
    $stmt->execute([hash('sha256', (string)$resetToken)]);
    $candidate = $stmt->fetch();
    if ($candidate && $candidate['token_vervaltijd'] && strtotime($candidate['token_vervaltijd']) > time()) {
        // Token geldig (max. RESET_TOKEN_TTL_SECONDS = 1 uur na aanvraag)
        $resetTokenUser = $candidate;
    } else {
        // Vervallen of ongeldig token: direct opruimen in de database (UPDATE-only,
        // het webshopdb-account heeft geen DELETE-rechten) zodat een oud token
        // nooit hergebruikt kan worden.
        if ($candidate && !empty($candidate['id'])) {
            try {
                $pdo->prepare("UPDATE users SET token_reset = NULL, token_vervaltijd = NULL WHERE id = ?")
                    ->execute([(int)$candidate['id']]);
            } catch (\PDOException $e) {
                error_log('Vervallen reset-token opruimen mislukt: ' . $e->getMessage());
            }
        }
        $resetTokenError = "Deze resetlink is ongeldig of vervallen. Vraag een nieuwe link aan.";
    }
}

if (isset($_POST['do_password_reset']) && $resetTokenUser && $csrfValid) {
    if (strlen(bb_post_tekst('nieuw_wachtwoord')) < 8) {
        $resetTokenError = "Wachtwoord moet minstens 8 tekens bevatten.";
    } elseif (bb_post_tekst('nieuw_wachtwoord') !== bb_post_tekst('bevestig_wachtwoord')) {
        $resetTokenError = "Wachtwoorden komen niet overeen.";
    } else {
        // Nieuwe hash = nieuwe sessie-vingerafdruk: alle bestaande sessies van
        // dit account (ook een eventueel gestolen sessie) worden uitgelogd.
        // De resetlink bewijst ook dat het e-mailadres van de gebruiker is.
        $nieuw_hash = password_hash(bb_post_tekst('nieuw_wachtwoord'), PASSWORD_DEFAULT);
        $extraReset = bb_verificatie_beschikbaar($pdo) ? ', email_geverifieerd = 1, verificatie_token = NULL, verificatie_vervaltijd = NULL' : '';
        $pdo->prepare("UPDATE users SET wachtwoord = ?, token_reset = NULL, token_vervaltijd = NULL$extraReset WHERE id = ?")
            ->execute([$nieuw_hash, $resetTokenUser['id']]);
        $resetTokenSuccess = "Je wachtwoord is gewijzigd. Je kan nu inloggen.";
        $resetTokenUser = null;
    }
}

if (isset($_POST['delete_account_permanently']) && isset($_SESSION['user_id']) && $csrfValid) {
    // Account verwijderen ALLEEN na controle van het huidige wachtwoord.
    // Geen DELETE (geen rechten, en bestellingen/facturen moeten bewaard blijven
    // voor de boekhouding): de persoonsgegevens worden geanonimiseerd, het
    // wachtwoord onbruikbaar gemaakt en de winkelwagen geleegd. Het account kan
    // daarna niet meer inloggen en het e-mailadres is vrij voor een nieuw account.
    $ok = false;
    $klantIdVerwijder = (int)$_SESSION['user_id'];
    try {
        $stmtPw = $pdo->prepare("SELECT wachtwoord, rol FROM users WHERE id = ?");
        $stmtPw->execute([$klantIdVerwijder]);
        $rijPw = $stmtPw->fetch();
        if ($rijPw && ($rijPw['rol'] ?? '') !== 'klant') {
            $toastNotification = ['type' => 'error', 'message' => 'Een admin- of medewerkersaccount kan niet via de website verwijderd worden.'];
        } elseif ($rijPw && password_verify((string)($_POST['delete_wachtwoord'] ?? ''), $rijPw['wachtwoord'])) {
            $pdo->beginTransaction();
            $anon = $pdo->prepare("
                UPDATE users
                SET naam = 'Verwijderde gebruiker', email = ?, wachtwoord = ?, telefoon = '',
                    straatnaam = '', straatnummer = '', postcode = '', gemeente = '',
                    token_reset = NULL, token_vervaltijd = NULL
                WHERE id = ?
            ");
            $anon->execute([
                'verwijderd-' . $klantIdVerwijder . '@verwijderd.invalid',
                password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
                $klantIdVerwijder,
            ]);
            cart_clear($pdo, $klantIdVerwijder);
            $pdo->commit();
            $ok = $anon->rowCount() > 0;
        }
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Account verwijderen mislukt: ' . $e->getMessage());
    }

    if ($ok) {
        $_SESSION = array();
        // Sessie-cookie in de browser expireren (zelfde params als bij het aanmaken)
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
        header("Location: index.php");
        exit;
    }
    if (empty($toastNotification)) {
        $toastNotification = ['type' => 'error', 'message' => 'Het wachtwoord is onjuist. Je account werd niet verwijderd.'];
    }
}


function bb_render_auth_overlays() {
    global $auth_message, $resetTokenUser, $resetTokenError, $resetTokenSuccess, $resetToken;
    global $profileData, $myOrders, $myOrderItems, $bb2faBezig;
?>	<div id="authOverlay" class="overlay<?php echo (!empty($auth_message) || !empty($bb2faBezig)) ? '' : ' bb-hidden'; ?>">
		<div class="auth-container">
			<span class="close-btn" data-bb-action="toggleAuthOverlay">&times;</span>

			<?php if (!empty($bb2faBezig)): ?>
			<!-- Tweede stap van het inloggen: code uit de authenticator-app -->
			<h2>Verificatiecode</h2>
			<?php if ($auth_message): ?>
				<p class="auth-msg"><?php echo htmlspecialchars($auth_message); ?></p>
			<?php endif; ?>
			<p>Open je authenticator-app en vul de code van 6 cijfers voor Beam &amp; Bass in.</p>
			<form method="POST" action="index.php">
				<?php echo csrf_field(); ?>
				<input type="text" name="totp_code" inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7" autocomplete="one-time-code" placeholder="123456" required autofocus>
				<button type="submit" name="login_2fa">Bevestigen</button>
			</form>
			<form method="POST" action="index.php">
				<?php echo csrf_field(); ?>
				<button type="submit" name="login_2fa_annuleer" class="btn-muted">Annuleren</button>
			</form>
			<?php else: ?>
			<div class="tabs">
				<button class="tab-btn active" data-bb-action="openTab" data-tab="loginTab">Inloggen</button>
				<button class="tab-btn" data-bb-action="openTab" data-tab="registerTab">Registreren</button>
			</div>

			<?php if($auth_message): ?>
				<p class="auth-msg"><?php echo htmlspecialchars($auth_message); ?></p>
			<?php endif; ?>

			<div id="loginTab" class="tab-content active">
				<form method="POST" action="index.php">
					<?php echo csrf_field(); ?>
					<input type="email" name="email" placeholder="E-mailadres" required>
					<input type="password" name="wachtwoord" placeholder="Wachtwoord" required>
					<button type="submit" name="login">Inloggen</button>
					<p class="switch-text">Nog geen account? <a href="#" data-bb-action="openTab" data-tab="registerTab">Klik dan hier</a></p>
					<p class="switch-text"><a href="#" data-bb-action="openTab" data-tab="forgotPasswordTab">Wachtwoord vergeten?</a></p>
				</form>
			</div>

			<div id="registerTab" class="tab-content">
				<form method="POST" action="index.php">
					<?php echo csrf_field(); ?>
					<input type="text" name="naam" placeholder="Volledige naam" maxlength="100" autocomplete="name" required>
					<input type="email" name="email" placeholder="E-mail" autocomplete="email" required>
					<input type="password" name="wachtwoord" placeholder="Wachtwoord (minstens 8 tekens)" minlength="8" autocomplete="new-password" required>
					<input type="password" name="wachtwoord_bevestig" placeholder="Herhaal wachtwoord" minlength="8" autocomplete="new-password" required>
					<input type="tel" name="telefoon" placeholder="GSM-nummer" autocomplete="tel" required>
					<input type="text" name="straatnaam" placeholder="Straatnaam" required>
					<input type="text" name="straatnummer" placeholder="Huisnummer" required>
					<input type="text" name="postcode" placeholder="Postcode" required>
					<input type="text" name="gemeente" placeholder="Gemeente" required>
					<button type="submit" name="register">Account aanmaken</button>
				</form>
			</div>
			
			<div id="forgotPasswordTab" class="tab-content">
				<form method="POST" action="index.php">
					<?php echo csrf_field(); ?>
					<p>Vul je e-mailadres in om een link te ontvangen waarmee je een nieuw wachtwoord instelt.</p>
					<input type="email" name="reset_email" placeholder="E-mailadres" required>
					<button type="submit" name="request_reset">Stuur link</button>
					<button type="button" data-bb-action="openTab" data-tab="loginTab">Terug</button>
				</form>
			</div>
			<?php endif; ?>
		</div>
	</div>

	<?php if ($resetTokenUser || $resetTokenError || $resetTokenSuccess): ?>
		<div id="resetPasswordOverlay" class="overlay">
			<div class="auth-container">
				<h2>Nieuw wachtwoord instellen</h2>

				<?php if ($resetTokenSuccess): ?>
					<p class="auth-msg"><?php echo htmlspecialchars($resetTokenSuccess); ?></p>
					<button type="button" data-bb-action="closeResetOverlay">Naar inloggen</button>
				<?php elseif ($resetTokenUser): ?>
					<?php if ($resetTokenError): ?>
						<p class="auth-msg"><?php echo htmlspecialchars($resetTokenError); ?></p>
					<?php endif; ?>
					<form method="POST" action="index.php">
						<?php echo csrf_field(); ?>
						<input type="hidden" name="reset_token" value="<?php echo htmlspecialchars($resetToken); ?>">
						<input type="password" name="nieuw_wachtwoord" placeholder="Nieuw wachtwoord" required>
						<input type="password" name="bevestig_wachtwoord" placeholder="Bevestig nieuw wachtwoord" required>
						<button type="submit" name="do_password_reset">Wachtwoord opslaan</button>
					</form>
				<?php else: ?>
					<p class="auth-msg"><?php echo htmlspecialchars($resetTokenError); ?></p>
					<button type="button" data-bb-action="closeResetOverlay">Naar inloggen</button>
				<?php endif; ?>
			</div>
		</div>
	<?php endif; ?>
<?php if (isset($_SESSION['user_id'])): ?>		<div id="profileOverlay" class="overlay bb-hidden">
			<div class="auth-container">
				<span class="close-btn" data-bb-action="toggleProfileOverlay">&times;</span>
				<h2>Mijn Profiel</h2>
				
				<form id="profileForm" method="POST" action="index.php">
					<?php echo csrf_field(); ?>
					<label for="update_naam">Naam:</label>
					<input type="text" id="update_naam" name="update_naam" value="<?php echo htmlspecialchars($profileData['naam']); ?>">

					<label for="update_email">E-mail:</label>
					<input type="email" id="update_email" name="update_email" value="<?php echo htmlspecialchars($profileData['email']); ?>">

					<label for="update_telefoon">GSM-nummer:</label>
					<input type="tel" id="update_telefoon" name="update_telefoon" value="<?php echo htmlspecialchars($profileData['telefoon']); ?>">

					<label>Straat &amp; Nummer:</label>
					<div class="field-group">
						<input type="text" name="update_straat" value="<?php echo htmlspecialchars($profileData['straatnaam']); ?>" class="flex-3">
						<input type="text" name="update_nummer" value="<?php echo htmlspecialchars($profileData['straatnummer']); ?>" class="flex-1">
					</div>

					<label>Postcode &amp; Gemeente:</label>
					<div class="field-group">
						<input type="text" name="update_postcode" value="<?php echo htmlspecialchars($profileData['postcode']); ?>" class="flex-1">
						<input type="text" name="update_gemeente" value="<?php echo htmlspecialchars($profileData['gemeente']); ?>" class="flex-3">
					</div>

					<hr>
					<h3>Wachtwoord Wijzigen</h3>

					<label>Nieuw wachtwoord:<br><small>(leeg laten om niet te wijzigen)</small></label>
					<div class="field-group field-group-col">
						<input type="password" name="nieuw_wachtwoord" id="p_pass" placeholder="Nieuw wachtwoord">
						<input type="password" name="bevestig_wachtwoord" id="p_pass_check" placeholder="Bevestig nieuw wachtwoord">
					<input type="password" name="huidig_wachtwoord" id="huidig_wachtwoord" placeholder="Huidig wachtwoord (verplicht bij nieuw wachtwoord of e-mailadres)" autocomplete="current-password">
					</div>

					<?php if (array_key_exists('totp_secret', $profileData)): ?>
					<hr>
					<h3>Tweestapsverificatie</h3>
					<p class="profiel-2fa">
						<?php echo (string)$profileData['totp_secret'] !== '' ? 'Staat <strong>aan</strong>.' : 'Staat uit. Beveilig je account extra met een code uit een app op je telefoon.'; ?>
						<a href="beveiliging.php"><?php echo (string)$profileData['totp_secret'] !== '' ? 'Beheren' : 'Instellen'; ?></a>
					</p>
					<?php endif; ?>

					<hr>

					<div class="form-actions">
						<button type="submit" name="save_profile" id="saveBtn" disabled>Opslaan</button>
						<button type="button" data-bb-action="toggleProfileOverlay">Annuleren</button>
						<hr>
						<button type="button" data-bb-action="verwijderAccount" class="btn-danger">
							Account verwijderen
						</button>
					</div>
				</form>

				<!-- Account verwijderen: eigen formulier met een echt wachtwoordveld
				     (vroeger via prompt(), waarbij het wachtwoord leesbaar op het scherm stond) -->
				<div id="deleteAccountBox" class="delete-account-box bb-hidden">
					<form method="POST" action="index.php" data-bb-confirm="Weet je zeker dat je je account definitief wilt verwijderen? Dit kan niet ongedaan gemaakt worden.">
						<?php echo csrf_field(); ?>
						<p>Je persoonsgegevens worden gewist en je kan niet meer inloggen. Facturen van eerdere bestellingen blijven (zonder je gegevens) bewaard voor de boekhouding.</p>
						<input type="password" name="delete_wachtwoord" id="deleteWachtwoord" placeholder="Huidig wachtwoord" autocomplete="current-password" required>
						<button type="submit" name="delete_account_permanently" value="1" class="btn-danger">Account definitief verwijderen</button>
					</form>
				</div>

				<h3 class="orders-title">Mijn reservaties</h3>
				<div class="orders-scroll">
					<?php if (empty($myOrders)): ?>
						<p class="orders-empty">Je hebt nog geen bestellingen geplaatst.</p>
					<?php else: ?>
						<table class="orders-table">
							<thead>
								<tr class="orders-thead-row">
									<th class="orders-th">Bestelling</th>
									<th class="orders-th">Huurperiode</th>
									<th class="orders-th">Totaal</th>
									<th class="orders-th">Status</th>
									<th class="orders-th"></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ($myOrders as $order): ?>
									<?php
										$days = rental_days($order['startdatum'], $order['einddatum'], $order['tijd_van'] ?? null, $order['tijd_tot'] ?? null);
										$statusTxt = [];
										if (!empty($order['geannuleerd'])) {
											$statusTxt[] = '<span class="status-warn">Geannuleerd</span>';
										} else {
											$statusTxt[] = !empty($order['verwerkt']) ? '<span class="status-ok">Verwerkt</span>' : '<span class="status-warn">Te verwerken</span>';
											$statusTxt[] = !empty($order['betaald']) ? '<span class="status-ok">Betaald</span>' : '<span class="status-warn">Niet betaald</span>';
										}
									?>
									<tr class="orders-row">
										<td class="orders-td orders-td-id">#<?php echo (int)$order['id']; ?></td>
										<td class="orders-td">
											<?php echo date('d-m-Y', strtotime($order['startdatum'])); ?>
											tot
											<?php echo date('d-m-Y', strtotime($order['einddatum'])); ?>
											<br><small class="muted"><?php echo $days; ?> huurdag<?php echo $days === 1 ? '' : 'en'; ?></small>
										</td>
										<td class="orders-td">€<?php echo number_format((float)$order['totaalprijs'], 2, ',', '.'); ?></td>
										<td class="orders-td"><?php echo implode('<br>', $statusTxt); ?></td>
										<td class="orders-td">
											<a href="factuur.php?id=<?php echo (int)$order['id']; ?>" target="_blank" class="btn-mini">Factuur</a>
											<button type="button" data-bb-action="toggleOrderDetail" data-order-id="<?php echo (int)$order['id']; ?>" class="btn-mini btn-mini-block">Details</button>
											<?php
											$reorderItems = array_map(fn($r) => ['product_id' => (int)$r['product_id'], 'aantal' => (int)$r['aantal']], ($myOrderItems[(int)$order['id']] ?? []));
											$gcalUrlProfile = build_google_calendar_url(
												'Beam & Bass Verhuur',
												$order['startdatum'],
												$order['einddatum'],
												$order['tijd_van'] ?? null,
												$order['tijd_tot'] ?? null,
												trim(($order['locatienaam'] ?? '') . ', ' . ($order['locatieadres'] ?? '')),
												"Huurperiode: {$order['startdatum']} " . ($order['tijd_van'] ?? '09:00') . " tot {$order['einddatum']} " . ($order['tijd_tot'] ?? '23:59') . "\n" .
												"Locatie: " . ($order['locatienaam'] ?? '')
											);
											?>
											<a href="<?php echo htmlspecialchars($gcalUrlProfile); ?>" target="_blank" rel="noopener" class="btn-mini btn-mini-block">Google Agenda</a>
											<button type="button" data-bb-action="reorderOrder" data-items="<?php echo htmlspecialchars(json_encode($reorderItems), ENT_QUOTES, 'UTF-8'); ?>" class="btn-mini btn-mini-accent btn-mini-block">Opnieuw bestellen</button>
											<div id="orderDetail_<?php echo (int)$order['id']; ?>" class="order-detail bb-hidden">
												<?php foreach (($myOrderItems[(int)$order['id']] ?? []) as $row): ?>
													<div class="order-item-row">
														<span><?php echo htmlspecialchars($row['naam']); ?> × <?php echo (int)$row['aantal']; ?></span>
														<span class="order-item-price">€<?php echo number_format((float)$row['prijs_per_stuk'] * (int)$row['aantal'], 2, ',', '.'); ?> / dag</span>
													</div>
												<?php endforeach; ?>
												<?php if (!empty($order['spotify_playlist'])): ?>
													<div class="muted">Spotify-playlist: <a href="<?php echo htmlspecialchars($order['spotify_playlist']); ?>" target="_blank" rel="noopener noreferrer">openen</a></div>
												<?php endif; ?>
												<div class="muted order-placed">Geplaatst op: <?php echo date('d-m-Y H:i', strtotime($order['created_at'])); ?></div>
											</div>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</div>
			</div>
		</div>
<?php endif; ?>
<?php
}
