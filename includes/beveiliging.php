<?php
// ============================================================================
// BEVEILIGINGSHELPERS — geladen door config.php.
//   - willekeurige tokens
//   - sessie ongeldig maken na een wachtwoordwijziging (vingerafdruk)
//   - tweestapsverificatie (TOTP, RFC 6238) zonder externe bibliotheek
//   - cross-site-verzoeken herkennen (Sec-Fetch-Site)
//   - gelijke reactietijd bij inloggen met een onbekend e-mailadres
// Nieuwe kolommen (sql/beveiliging_migratie.sql) worden altijd eerst gecheckt
// met bb_kolom_bestaat(): zonder migratie blijft alles werken zoals voorheen.
// ============================================================================

// Tweestapsverificatie verplicht voor admin/medewerker zodra de kolom
// users.totp_secret bestaat. Wie nog geen 2FA heeft, wordt in het dashboard
// naar admin/beveiliging.php gestuurd om het in te stellen.
define('BB_2FA_VERPLICHT_PERSONEEL', true);

// Maximaal aantal openstaande (niet verwerkte, niet geannuleerde, toekomstige)
// bestellingen per klant. Daarboven: contact opnemen.
define('BB_MAX_OPEN_BESTELLINGEN', 5);

// Geldigheid van de bevestigingslink na registratie
define('BB_VERIFICATIE_TTL_SECONDS', 48 * 3600);

function bb_token(): string {
    return bin2hex(random_bytes(32));
}

// ---------------------------------------------------------------------------
// SESSIE-VINGERAFDRUK: een hash van de wachtwoordhash in de sessie. Wijzigt het
// wachtwoord (profiel of reset), dan klopt de vingerafdruk van alle andere
// sessies niet meer en worden die uitgelogd.
// ---------------------------------------------------------------------------
function bb_sessie_vingerafdruk(string $wachtwoordHash): string {
    return hash('sha256', 'bb-sessie|' . $wachtwoordHash);
}

function bb_sessie_vingerafdruk_zetten(string $wachtwoordHash): void {
    $_SESSION['bb_pw_fp'] = bb_sessie_vingerafdruk($wachtwoordHash);
}

// Klopt de sessie nog met de gebruiker uit de database? Sessies van vóór deze
// controle (zonder vingerafdruk) krijgen er eenmalig een.
function bb_sessie_vingerafdruk_ok(array $userRij): bool {
    $hash = (string)($userRij['wachtwoord'] ?? '');
    if (!isset($_SESSION['bb_pw_fp'])) {
        bb_sessie_vingerafdruk_zetten($hash);
        return true;
    }
    return hash_equals((string)$_SESSION['bb_pw_fp'], bb_sessie_vingerafdruk($hash));
}

// Sessie volledig afsluiten (server + cookie)
function bb_sessie_beeindigen(): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

// Voor endpoints die zelf geen gebruikersrij laden (cart.php, factuur.php):
// geeft de gebruikersrij terug, of null (en logt uit) als de sessie niet meer klopt.
function bb_sessie_gebruiker(PDO $pdo): ?array {
    if (!isset($_SESSION['user_id'])) {
        return null;
    }
    $stmt = $pdo->prepare("SELECT id, naam, email, wachtwoord, rol FROM users WHERE id = ?");
    $stmt->execute([(int)$_SESSION['user_id']]);
    $rij = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$rij || !bb_sessie_vingerafdruk_ok($rij)) {
        bb_sessie_beeindigen();
        return null;
    }
    $_SESSION['user_rol'] = $rij['rol'];
    return $rij;
}

// Inloggen met een onbekend e-mailadres even traag laten verlopen als met een
// bekend adres (anders verraadt de reactietijd welke adressen een account hebben).
function bb_dummy_password_verify(string $wachtwoord): void {
    static $dummy = null;
    if ($dummy === null) {
        $dummy = password_hash('bb-dummy-' . bin2hex(random_bytes(8)), PASSWORD_DEFAULT);
    }
    password_verify($wachtwoord, $dummy);
}

// ---------------------------------------------------------------------------
// CROSS-SITE-VERZOEKEN: browsers sturen Sec-Fetch-Site mee. Scripts met
// sessiedata (js/bb-config.php, js/admin-dashboard.php) leveren niets als ze
// vanaf een andere site ingeladen worden. Oude browsers zonder de header
// blijven werken (SameSite=Lax beschermt daar al).
// ---------------------------------------------------------------------------
function bb_is_cross_site_verzoek(): bool {
    $site = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? '';
    return $site !== '' && !in_array($site, ['same-origin', 'none'], true);
}

// ---------------------------------------------------------------------------
// TOTP (RFC 6238): 6 cijfers, 30 seconden, HMAC-SHA1 — werkt met Google
// Authenticator, Microsoft Authenticator, Aegis, 1Password, Bitwarden, ...
// ---------------------------------------------------------------------------
const BB_BASE32_ALFABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

function bb_base32_encode(string $data): string {
    $bits = '';
    foreach (str_split($data) as $teken) {
        $bits .= str_pad(decbin(ord($teken)), 8, '0', STR_PAD_LEFT);
    }
    $uit = '';
    foreach (str_split($bits, 5) as $blok) {
        $uit .= BB_BASE32_ALFABET[bindec(str_pad($blok, 5, '0', STR_PAD_RIGHT))];
    }
    return $uit;
}

function bb_base32_decode(string $tekst): string {
    $tekst = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $tekst));
    $bits = '';
    foreach (str_split($tekst) as $teken) {
        $pos = strpos(BB_BASE32_ALFABET, $teken);
        if ($pos === false) {
            return '';
        }
        $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
    }
    $uit = '';
    foreach (str_split($bits, 8) as $byte) {
        if (strlen($byte) === 8) {
            $uit .= chr(bindec($byte));
        }
    }
    return $uit;
}

function bb_totp_nieuw_geheim(): string {
    return bb_base32_encode(random_bytes(20)); // 160 bits, 32 tekens
}

function bb_totp_code(string $geheim, int $stap): string {
    $sleutel = bb_base32_decode($geheim);
    $hmac = hash_hmac('sha1', pack('N*', 0, $stap), $sleutel, true);
    $offset = ord($hmac[19]) & 0x0f;
    $getal = ((ord($hmac[$offset]) & 0x7f) << 24) | (ord($hmac[$offset + 1]) << 16)
           | (ord($hmac[$offset + 2]) << 8) | ord($hmac[$offset + 3]);
    return str_pad((string)($getal % 1000000), 6, '0', STR_PAD_LEFT);
}

// Controleert een code (1 stap speling voor/na voor klokverschil). Geeft de
// gebruikte tijdstap terug, of null. $laatsteStap = laatst gebruikte stap
// (een code mag maar één keer gebruikt worden).
function bb_totp_controleer(string $geheim, string $code, ?int $laatsteStap = null): ?int {
    $code = preg_replace('/\s+/', '', $code);
    if ($geheim === '' || !preg_match('/^\d{6}$/', $code)) {
        return null;
    }
    $nu = intdiv(time(), 30);
    foreach ([0, -1, 1] as $afwijking) {
        $stap = $nu + $afwijking;
        if ($laatsteStap !== null && $stap <= $laatsteStap) {
            continue;
        }
        if (hash_equals(bb_totp_code($geheim, $stap), $code)) {
            return $stap;
        }
    }
    return null;
}

// otpauth://-link voor de QR-code in de authenticator-app
function bb_totp_uri(string $email, string $geheim): string {
    $label = rawurlencode('Beam & Bass') . ':' . rawurlencode($email);
    return 'otpauth://totp/' . $label . '?' . http_build_query([
        'secret' => $geheim,
        'issuer' => 'Beam & Bass',
        'algorithm' => 'SHA1',
        'digits' => 6,
        'period' => 30,
    ], '', '&', PHP_QUERY_RFC3986);
}

// Heeft de database de 2FA-kolommen al?
function bb_2fa_beschikbaar(PDO $pdo): bool {
    return bb_kolom_bestaat($pdo, 'users', 'totp_secret') && bb_kolom_bestaat($pdo, 'users', 'totp_laatste_stap');
}
