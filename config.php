<?php
// Alle datums/tijden (openingsuren-badge, kalender, facturen, rate-limiting)
// in Belgische tijd, los van de php.ini van de server.
date_default_timezone_set('Europe/Brussels');

// ===========================================================================
// SESSIEBEVEILIGING: deze ini-instellingen worden ALTIJD vóór session_start()
// gezet (config.php wordt daarom vóór elke session_start() geladen — zie
// bb_session_start() hieronder en includes/bootstrap.php).
// ===========================================================================
// Vertrouw X-Forwarded-* headers ALLEEN als er een reverse proxy (bv. nginx of
// Cloudflare) vóór de webserver staat die deze headers zelf zet én de
// client-versies stripunt. Standaard UIT: een aanvaller kan de header anders
// zelf meesturen.
// Getest op 2026-12-12: nginx zet X-Real-IP en Apache (mod_remoteip) vult
// daarmee REMOTE_ADDR in; een vervalste X-Real-IP van de bezoeker wordt door
// nginx overschreven. REMOTE_ADDR is dus al het echte IP: laat dit op false.
define('BB_TRUST_PROXY_HEADERS', false);

function bb_https_actief() {
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }
    return BB_TRUST_PROXY_HEADERS && (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

$bbHttpsActief = bb_https_actief();

ini_set('session.use_only_cookies', '1');
ini_set('session.use_strict_mode', '1');      // weiger zelfgekozen sessie-ids
ini_set('session.cookie_httponly', '1');       // cookie niet leesbaar via JavaScript
ini_set('session.cookie_samesite', 'Lax');     // CSRF-bescherming op cookie-niveau
if ($bbHttpsActief) {
    ini_set('session.cookie_secure', '1');     // cookie alleen over HTTPS
}

// Start de sessie met bovenstaande beveiligde instellingen.
// Gebruik overal in het project bb_session_start() in plaats van session_start().
function bb_session_start() {
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    if (bb_https_actief()) {
        ini_set('session.cookie_secure', '1');
    }
    session_start();
}

// Wachtwoord-reset: een reset-token is maximaal 1 uur geldig.
define('RESET_TOKEN_TTL_SECONDS', 3600);

// ============================================================================
// MAIL: alle mails van de website versturen we via de ingebouwde PHP mail()
// (bb_mail hieronder). Voordelen: geen externe dienst (Formspree) nodig en
// CRLF-injectie in headers wordt centraal afgevangen.
// ============================================================================
// From-adres = eigen domein (anders weigeren mailproviders de mail via
// SPF/DKIM). Het adres van de bezoeker mag in Reply-To.
define('BB_MAIL_FROM', 'webshop@dewitjes.net');
define('BB_MAIL_FROM_NAME', 'Beam & Bass');
// Alle mails die voor de beheerder bedoeld zijn (contactformulier, bestelnotificatie)
// gaan naar dit adres. Klantmails (bestelbevestiging, wachtwoord-reset) worden
// bewust NIET naar dit adres gekopieerd — de resetmail bevat een reset-link.
define('BB_MAIL_ADMIN', 'dewittobiah@gmail.com');

// Vaste basis-URL van de webshop. NIET afleiden van $_SERVER['HTTP_HOST']:
// de Host-header is vervalsbaar (reset-links zouden naar een aanvallerdomein
// kunnen wijzen). Pas aan als de site op een ander domein/pad draait.
define('BB_BASE_URL', 'http://tobiah.home.dewitjes.net/webshop/');

// ============================================================================
// BEDRIJFSGEGEVENS — juridisch verplicht op elke pagina (WER informationsplicht).
// VUL HIER DE ECHTE WAARDEN IN van je onderneming.
// ============================================================================
define('BB_ONDERNEMINGSNUMMER', '0XXX.XXX.XXX');   // KVK / ondernemingsnummer
define('BB_BTW_NUMMER', 'BE 0XXX.XXX.XXX');          // BTW-nummer
define('BB_ADRES', 'Straatnaam 0, 3500 Hasselt');    // volledig adres
define('BB_PUBLIEK_EMAIL', 'webshop@dewitjes.net');   // contactadres op de website

// Placeholders (0XXX…, Straatnaam 0) niet publiek tonen zolang de echte gegevens ontbreken
function bb_gegeven_ingevuld(string $waarde): bool {
    return !preg_match('/XXX|Straatnaam/i', $waarde);
}

// Betaalgegevens voor de factuur (overschrijving + betaal-QR-code).
// Zolang BB_IBAN leeg is, toont de factuur geen betaalblok.
define('BB_IBAN', '');                 // bv. 'BE68 5390 0754 7034'
define('BB_BIC', '');                  // bv. 'GKCCBEBB' (optioneel)
define('BB_REKENINGHOUDER', 'Beam & Bass'); // naam zoals bij de bank gekend

// Gestructureerde mededeling (+++123/4567/89012+++) op basis van het
// bestelnummer: 10 cijfers + controlegetal (modulo 97). Zo kan je een
// betaling meteen aan een bestelling koppelen.
function bb_gestructureerde_mededeling(int $orderId): string {
    $basis = str_pad((string)$orderId, 10, '0', STR_PAD_LEFT);
    $controle = (int)bb_mod_string($basis, 97);
    if ($controle === 0) $controle = 97;
    $cijfers = $basis . str_pad((string)$controle, 2, '0', STR_PAD_LEFT);
    return '+++' . substr($cijfers, 0, 3) . '/' . substr($cijfers, 3, 4) . '/' . substr($cijfers, 7, 5) . '+++';
}

// Modulo op een getal als string (zonder bcmath-extensie)
function bb_mod_string(string $getal, int $deler): int {
    $rest = 0;
    foreach (str_split($getal) as $cijfer) {
        $rest = ($rest * 10 + (int)$cijfer) % $deler;
    }
    return $rest;
}

// Inhoud van een EPC-QR-code (SEPA "scan en betaal"), leesbaar door de
// Belgische bankapps. Geeft '' terug als er geen IBAN ingevuld is.
function bb_epc_qr_payload(float $bedrag, string $mededeling): string {
    $iban = strtoupper(preg_replace('/\s+/', '', BB_IBAN));
    if ($iban === '' || $bedrag <= 0) return '';
    return implode("\n", [
        'BCD', '002', '1', 'SCT',
        strtoupper(preg_replace('/\s+/', '', BB_BIC)),
        mb_substr(BB_REKENINGHOUDER, 0, 70),
        $iban,
        'EUR' . number_format($bedrag, 2, '.', ''),
        '',
        // Gestructureerde mededeling als RF-loze Belgische referentie past niet in
        // het "reference"-veld (alleen ISO 11649), dus als vrije tekst meegeven
        '',
        mb_substr($mededeling, 0, 140),
    ]);
}

// Header-waarde ontdoen van CR/LF/NUL (header-injectie)
function bb_mail_clean($value) {
    return str_replace(["\r", "\n", "\0"], '', (string)$value);
}

// Centrale mailfunctie: bb_mail($to, $subject, $body, $replyTo = null, $extraHeaders = [])
// $extraHeaders: ['Naam' => 'waarde'] (bv. List-Unsubscribe), CR/LF wordt gestript.
function bb_mail($to, $subject, $body, $replyTo = null, array $extraHeaders = []) {
    $to = bb_mail_clean($to);
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $subject = bb_mail_clean($subject);
    // Onderwerp MIME-encoden als het non-ASCII bevat (bv. ë in een naam)
    if (function_exists('mb_encode_mimeheader') && preg_match('/[^\x20-\x7E]/', $subject)) {
        $subject = mb_encode_mimeheader($subject, 'UTF-8', 'B', "\r\n");
    }
    $headers  = 'From: "' . BB_MAIL_FROM_NAME . '" <' . BB_MAIL_FROM . ">\r\n";
    $headers .= "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";
    $headers .= "Content-Transfer-Encoding: 8bit\r\n";
    if ($replyTo !== null && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
        $headers .= 'Reply-To: ' . bb_mail_clean($replyTo) . "\r\n";
    }
    foreach ($extraHeaders as $naam => $waarde) {
        if (preg_match('/^[A-Za-z][A-Za-z0-9-]*$/', (string)$naam)) {
            $headers .= $naam . ': ' . bb_mail_clean($waarde) . "\r\n";
        }
    }
    return mail($to, $subject, $body, $headers);
}

// ============================================================================
// RATE-LIMITING via database (tabel bb_rate_limit — zie sql/bb_rate_limit_migratie.sql).
// bb_rate_limit() registreert een hit en geeft false terug zodra het maximum
// binnen het venster is bereikt. Fail-open als de tabel (nog) niet bestaat.
// ============================================================================
// Werkt ZONDER DELETE-rechten: per sleutel bestaat één rij die in één
// atomaire INSERT ... ON DUPLICATE KEY UPDATE wordt opgehoogd of (als het
// venster verlopen is) teruggezet. De tijdsvergelijking gebeurt volledig in
// SQL (NOW()), zodat een verschil in tijdzone tussen PHP en MySQL niet uitmaakt.
// Let op: in ON DUPLICATE KEY UPDATE worden de toewijzingen van links naar
// rechts uitgevoerd; teller wordt dus berekend met de OUDE venster_start.
function bb_rate_limit(PDO $pdo, string $sleutel, int $max, int $vensterSeconden): bool {
    try {
        $pdo->prepare("
            INSERT INTO bb_rate_limit (sleutel, teller, venster_start) VALUES (?, 1, NOW())
            ON DUPLICATE KEY UPDATE
                teller = IF(venster_start < NOW() - INTERVAL ? SECOND, 1, teller + 1),
                venster_start = IF(venster_start < NOW() - INTERVAL ? SECOND, NOW(), venster_start)
        ")->execute([$sleutel, $vensterSeconden, $vensterSeconden]);
        $stmt = $pdo->prepare("SELECT teller FROM bb_rate_limit WHERE sleutel = ?");
        $stmt->execute([$sleutel]);
        return (int)$stmt->fetchColumn() <= $max;
    } catch (\PDOException $e) {
        error_log('Rate-limiting niet beschikbaar: ' . $e->getMessage());
        return true; // fail-open: rate-limiting mag de site nooit breken
    }
}

// Teller resetten (bv. na een succesvolle login) — UPDATE i.p.v. DELETE
function bb_rate_limit_reset(PDO $pdo, string $sleutel): void {
    try {
        $pdo->prepare("UPDATE bb_rate_limit SET teller = 0 WHERE sleutel = ?")->execute([$sleutel]);
    } catch (\PDOException $e) {
        // tabel bestaat (nog) niet -> niets te resetten
    }
}

// IP-adres van de bezoeker (voor rate-limiting). X-Forwarded-For alleen als
// BB_TRUST_PROXY_HEADERS aan staat (anders vervalsbaar).
function bb_client_ip(): string {
    if (BB_TRUST_PROXY_HEADERS && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $eerste = trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
        if (filter_var($eerste, FILTER_VALIDATE_IP)) {
            return $eerste;
        }
    }
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

// ============================================================================
// SOFT-DELETE HELPERS
// De databasegebruiker webshopdb heeft GEEN DELETE-rechten. "Verwijderen" in
// het dashboard zet daarom een vlag (kolom `verwijderd`, zie
// sql/soft_delete_annulatie_migratie.sql). Zolang die migratie nog niet
// uitgevoerd is, vallen de queries netjes terug op het oude gedrag.
// ============================================================================
function bb_kolom_bestaat(PDO $pdo, string $tabel, string $kolom): bool {
    static $cache = [];
    $sleutel = $tabel . '.' . $kolom;
    if (!array_key_exists($sleutel, $cache)) {
        try {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
            $stmt->execute([$tabel, $kolom]);
            $cache[$sleutel] = (int)$stmt->fetchColumn() > 0;
        } catch (\PDOException $e) {
            $cache[$sleutel] = false;
        }
    }
    return $cache[$sleutel];
}

// SQL-voorwaarde "niet verwijderd" voor een tabel (met optionele alias),
// of '1=1' als de kolom verwijderd nog niet bestaat.
function bb_niet_verwijderd(PDO $pdo, string $tabel, string $alias = ''): string {
    if (!bb_kolom_bestaat($pdo, $tabel, 'verwijderd')) {
        return '1=1';
    }
    return ($alias !== '' ? $alias . '.' : '') . 'verwijderd = 0';
}

// ============================================================================
// HERO-ACHTERGROND: VIDEO'S EN FOTO'S (homepagina, beheer via dashboard > Foto's)
// Tabel hero_videos uit sql/hero_videos_migratie.sql (kolom `soort` = video/foto).
// Bestaat die nog niet, dan geven deze helpers niets terug en toont de
// homepagina gewoon de standaardfoto.
// ============================================================================
const BB_HERO_VIDEO_MAP = 'uploads/videos/';
const BB_HERO_FOTO_MAP = 'uploads/hero/';
const BB_HERO_VIDEO_MAX_MB = 60;
const BB_HERO_FOTO_MAX_MB = 15;

function bb_hero_videos_beschikbaar(PDO $pdo): bool {
    return bb_kolom_bestaat($pdo, 'hero_videos', 'id');
}

// Kunnen er ook foto's in? (kolom soort uit de tweede versie van de migratie)
function bb_hero_fotos_beschikbaar(PDO $pdo): bool {
    return bb_kolom_bestaat($pdo, 'hero_videos', 'soort');
}

// Alle (niet-verwijderde) hero-items, optioneel alleen de actieve. Elk item krijgt
// altijd 'soort' en 'duur_sec' (ook als die kolommen nog niet bestaan).
// Rijen waarvan het bestand ontbreekt of buiten de uploadmappen ligt worden overgeslagen.
function bb_hero_videos(PDO $pdo, bool $alleenActief): array {
    if (!bb_hero_videos_beschikbaar($pdo)) {
        return [];
    }
    try {
        $sql = "SELECT * FROM hero_videos WHERE verwijderd = 0" . ($alleenActief ? " AND actief = 1" : "")
             . " ORDER BY volgorde ASC, id ASC";
        $rijen = $pdo->query($sql)->fetchAll();
    } catch (\PDOException $e) {
        return [];
    }
    $uit = [];
    foreach ($rijen as $v) {
        $v['soort'] = ($v['soort'] ?? 'video') === 'foto' ? 'foto' : 'video';
        $v['duur_sec'] = max(2, min(60, (int)($v['duur_sec'] ?? 6)));
        $map = $v['soort'] === 'foto' ? BB_HERO_FOTO_MAP : BB_HERO_VIDEO_MAP;
        if (strpos((string)$v['file_path'], $map) === 0 && is_file(__DIR__ . '/' . $v['file_path'])) {
            $uit[] = $v;
        }
    }
    return $uit;
}

// SQL-voorwaarde "bestelling niet geannuleerd" (orders.geannuleerd)
function bb_order_actief(PDO $pdo, string $alias = 'o'): string {
    if (!bb_kolom_bestaat($pdo, 'orders', 'geannuleerd')) {
        return '1=1';
    }
    return ($alias !== '' ? $alias . '.' : '') . 'geannuleerd = 0';
}

// ============================================================================
// VISUALISATIEROLLEN — één centrale lijst voor beide dropdowns in het
// dashboard én de server-side validatie (moet overeenkomen met ROLE_CONFIG
// in js/visualizer.js).
// ============================================================================
const BB_VISUAL_ROLES = [
    'top'              => 'Top (Speaker)',
    'big_speaker'      => 'Grote Speaker 15"',
    'small_speaker'    => 'Kleine Speaker 12"',
    'battery_speaker'  => 'Batterijspeaker (EON One Compact)',
    'sub'              => 'Sub (Woofer)',
    'monitor'          => 'Monitor (Wedge)',
    'light'            => 'Licht (Statief)',
    'gigbar'           => 'Lichtbar (GigBAR)',
    't_stand'          => 'T-statief',
    'moving_head'      => 'Moving Head',
    'wash_moving_head' => 'Wash Moving Head',
    'washer'           => 'Washer',
    'floor_light'      => 'LED-bar (Vloer)',
    'laser'            => 'Laser',
    'par_light'        => 'Par Spot',
    'pin_pointer'      => 'Pin Pointer',
    'microphone'       => 'Microfoon',
    'dj'               => 'DJ',
    'dj_booth'         => 'DJ-booth',
    'effect'           => 'Effect (Rook/Haze)',
    'smoke_vertical'   => 'Verticale Rookmachine',
    'smoke_horizontal' => 'Horizontale Rookmachine',
    'low_fogger'       => 'Low Fogger',
    'co2_jet'          => 'CO² Jet',
    'hazer'            => 'Hazer',
    'cold_spark'       => 'Cold Spark (vonkfontein)',
];

// Tekst inkorten op een maximum aantal tekens zonder een multibyte-teken te breken
function bb_kort_in($tekst, int $max): string {
    $tekst = trim((string)$tekst);
    return function_exists('mb_substr') ? mb_substr($tekst, 0, $max, 'UTF-8') : substr($tekst, 0, $max);
}

// ============================================================================
// WACHTLIJST: iedereen op de wachtlijst van een product mailen zodra het
// terug op voorraad is. Elke inschrijving wordt maar één keer verwittigd
// (kolom stock_waitlist.notified). Geeft het aantal verstuurde mails terug.
// ============================================================================
function bb_waitlist_verwittig(PDO $pdo, int $productId): int {
    if (!bb_kolom_bestaat($pdo, 'stock_waitlist', 'notified')) {
        return 0; // migratie nog niet uitgevoerd: niet mailen (anders elke keer opnieuw)
    }
    try {
        $stmtP = $pdo->prepare("SELECT naam FROM products WHERE id = ?");
        $stmtP->execute([$productId]);
        $productNaam = $stmtP->fetchColumn();
        if ($productNaam === false) {
            return 0;
        }
        // Alleen bevestigde inschrijvingen (double opt-in, kolom bevestigd)
        $bevestigd = bb_kolom_bestaat($pdo, 'stock_waitlist', 'bevestigd') ? ' AND bevestigd = 1' : '';
        $stmt = $pdo->prepare("SELECT id, email FROM stock_waitlist WHERE product_id = ? AND notified = 0" . $bevestigd);
        $stmt->execute([$productId]);
        $markeer = $pdo->prepare("UPDATE stock_waitlist SET notified = 1 WHERE id = ?");
        $verstuurd = 0;
        foreach ($stmt->fetchAll() as $rij) {
            $body = "Hallo,\n\n"
                . "Goed nieuws: \"$productNaam\" is terug beschikbaar bij Beam & Bass.\n"
                . "Reserveer het meteen via " . BB_BASE_URL . "index.php#huren\n\n"
                . "Je ontvangt deze mail eenmalig omdat je je op de wachtlijst voor dit product zette.\n\n"
                . "Met vriendelijke groet,\nBeam & Bass";
            if (bb_mail($rij['email'], "Terug beschikbaar: $productNaam", $body)) {
                $markeer->execute([(int)$rij['id']]);
                $verstuurd++;
            }
        }
        return $verstuurd;
    } catch (\PDOException $e) {
        error_log('Wachtlijst verwittigen mislukt: ' . $e->getMessage());
        return 0;
    }
}

// ===========================================================================
// MATOMO-ANALYTICS (privacy-vriendelijk / cookieloos).
// Pas MATOMO_URL aan naar de eigen Matomo-installatie. Let op: de host van
// MATOMO_URL moet ook in de Content-Security-Policy in .htaccess staan.
// ===========================================================================
define('MATOMO_ENABLED', true);
define('MATOMO_URL', 'https://analytics.beamandbass.be/');
define('MATOMO_SITE_ID', 1);

// Centrale databaseconfiguratie. De wachtwoorden staan NIET meer in dit
// bestand maar in includes/geheimen.php (afgeschermd via includes/.htaccess),
// of in omgevingsvariabelen van de webserver (die hebben voorrang).
$bbGeheimen = is_file(__DIR__ . '/includes/geheimen.php') ? (array)require __DIR__ . '/includes/geheimen.php' : [];
$bbGeheim = function (string $env, string $sleutel, string $standaard = '') use ($bbGeheimen) {
    $waarde = getenv($env);
    if ($waarde !== false && $waarde !== '') {
        return $waarde;
    }
    return (string)($bbGeheimen[$sleutel] ?? $standaard);
};
$host = $bbGeheim('BB_DB_HOST', 'db_host', '192.168.1.2');
$db   = $bbGeheim('BB_DB_NAAM', 'db_naam', 'webshoptobiah');
$user = $bbGeheim('BB_DB_USER', 'db_user', 'webshopdb');
$pass = $bbGeheim('BB_DB_PASS', 'db_pass');
$dsn  = "mysql:host=$host;dbname=$db;charset=utf8mb4";

// ---------------------------------------------------------------------------
// Afzonderlijke databasegebruiker voor het personeel (admin/medewerker).
// Gewone bezoekers en klanten blijven verbinden als 'webshopdb'; zodra er in
// de sessie een admin of medewerker zit, opent get_pdo() de verbinding met
// dit eigen personeelsaccount.
//
// Aanmaken op de MySQL-server (als root/beheerder):
//   CREATE USER 'webshoppersoneel'@'%' IDENTIFIED BY 'STERK_WACHTWOORD';
//   GRANT SELECT, INSERT, UPDATE ON webshoptobiah.* TO 'webshoppersoneel'@'%';
//   FLUSH PRIVILEGES;
//
// DELETE is nergens nodig: de website verwijdert nooit rijen (soft-delete).
// Gebruikersnaam en wachtwoord van dit account vul je in includes/geheimen.php in.
// Zolang die leeg blijven, valt de code netjes terug op webshopdb.
// ---------------------------------------------------------------------------
$userPersoneel = $bbGeheim('BB_DB_USER_PERSONEEL', 'db_user_personeel');   // in includes/geheimen.php
$passPersoneel = $bbGeheim('BB_DB_PASS_PERSONEEL', 'db_pass_personeel');
unset($bbGeheimen, $bbGeheim);

// Hoever vooruit klanten een huurperiode kunnen boeken / de kalender beschikbaarheid toont
define('CART_AVAILABILITY_WINDOW_DAYS', 120);

function get_pdo() {
    global $dsn, $user, $pass, $userPersoneel, $passPersoneel;

    // Rol op basis van de sessie bepalen:
    // - admin of medewerker -> eigen personeels-DB-gebruiker (als die geconfigureerd is)
    // - bezoeker of klant   -> de gewone, beperkte webshopdb-gebruiker
    if (is_personeel() && $userPersoneel !== '' && $passPersoneel !== '') {
        $dbUser = $userPersoneel;
        $dbPass = $passPersoneel;
    } else {
        $dbUser = $user;
        $dbPass = $pass;
    }

    return new PDO($dsn, $dbUser, $dbPass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}

// CSRF-bescherming: 1 token per sessie, te controleren bij elke schrijvende POST.
function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field() {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token()) . '">';
}

function csrf_verify($token) {
    return isset($_SESSION['csrf_token']) && is_string($token) && hash_equals($_SESSION['csrf_token'], $token);
}

// ---------------------------------------------------------------------------
// ROLLEN & RECHTEN
// users.rol kent drie waarden:
//   'klant'      -> gewone websitegebruiker: GEEN toegang tot het dashboard
//   'medewerker' -> dashboard-toegang met beperkte rechten (bestellingen
//                   verwerken/factureren, blokkeringen, foto's en reviews)
//   'admin'      -> volledige dashboard-toegang (ook producten, pakketten
//                   en klanten beheren)
// Een rol toewijzen doe je via SQL op de database (als beheerder), bv.:
//   UPDATE users SET rol = 'medewerker' WHERE email = 'naam@voorbeeld.be';
//   UPDATE users SET rol = 'admin'      WHERE email = 'naam@voorbeeld.be';
// Registraties via de website krijgen altijd automatisch rol 'klant'.
// ---------------------------------------------------------------------------
function rol_is($rol) {
    return ($_SESSION['user_rol'] ?? '') === $rol;
}

function is_admin() {
    return rol_is('admin');
}

// Personeel = admin of medewerker (mogen beiden in het dashboard)
function is_personeel() {
    return is_admin() || rol_is('medewerker');
}

// Winkelwagen: items ouder dan een week (sinds laatste wijziging) verlopen automatisch.
// Zonder DELETE-rechten: een "verwijderd" winkelwagenitem is een rij met aantal = 0.
function cart_purge_expired(PDO $pdo, int $klantId) {
    $pdo->prepare("UPDATE cart_items SET aantal = 0 WHERE klant_id = ? AND aantal > 0 AND updated_at < (NOW() - INTERVAL 7 DAY)")
        ->execute([$klantId]);
}

// Item uit de winkelwagen halen (aantal op 0; zie cart_purge_expired)
function cart_remove_item(PDO $pdo, int $klantId, int $productId) {
    $pdo->prepare("UPDATE cart_items SET aantal = 0 WHERE klant_id = ? AND product_id = ?")
        ->execute([$klantId, $productId]);
}

// Volledige winkelwagen leegmaken
function cart_clear(PDO $pdo, int $klantId) {
    $pdo->prepare("UPDATE cart_items SET aantal = 0 WHERE klant_id = ? AND aantal > 0")
        ->execute([$klantId]);
}

function cart_get_items(PDO $pdo, int $klantId) {
    cart_purge_expired($pdo, $klantId);
    $nietVerwijderd = bb_niet_verwijderd($pdo, 'products', 'p');
    $stmt = $pdo->prepare("
        SELECT c.product_id, c.aantal, p.naam, p.prijs,
               COALESCE(SUM(s.aantal), 0) AS voorraad,
               COALESCE(p.visual_role, t.visual_role) AS role
        FROM cart_items c
        JOIN products p ON p.id = c.product_id
        LEFT JOIN product_types t ON p.type_id = t.id
        LEFT JOIN product_stock s ON s.product_id = p.id
        WHERE c.klant_id = ? AND c.aantal > 0 AND $nietVerwijderd
        GROUP BY c.product_id, c.aantal, p.naam, p.prijs, t.visual_role, p.visual_role
        ORDER BY p.naam ASC
    ");
    $stmt->execute([$klantId]);
    return $stmt->fetchAll();
}

// HUURPRIJS-STAFFEL: dag 1 = 100%, elke extra huurdag = 25% van de dagprijs.
// 1 dag -> factor 1.0 | 2 dagen -> 1.25 | 3 dagen -> 1.5 | 4 dagen -> 1.75
// Let op: js/visualizer.js (STAFFEL_EXTRA_DAG) moet hetzelfde percentage gebruiken.
define('BB_STAFFEL_EXTRA_DAG', 0.25);
// Tot dit moment gold 50% per extra dag. Facturen van oudere bestellingen
// worden daarmee herberekend, zodat ze blijven kloppen met het betaalde bedrag.
define('BB_STAFFEL_VORIG_EXTRA_DAG', 0.5);
define('BB_STAFFEL_GELDIG_VANAF', '2026-12-10 20:15:00');

// Toeslag per extra huurdag (als fractie van de dagprijs), eventueel voor een
// bestelling die op $besteldOp geplaatst werd
function rental_staffel_extra_dag(?string $besteldOp = null): float {
    if ($besteldOp !== null && $besteldOp !== '' && strtotime($besteldOp) < strtotime(BB_STAFFEL_GELDIG_VANAF)) {
        return BB_STAFFEL_VORIG_EXTRA_DAG;
    }
    return BB_STAFFEL_EXTRA_DAG;
}

function rental_staffel_factor(int $days, ?string $besteldOp = null) {
    if ($days < 1) $days = 1;
    return 1 + rental_staffel_extra_dag($besteldOp) * ($days - 1);
}

// Aantal huurdagen tussen start- en einddatum (inclusief), minimaal 1 dag.
// Met Tijd_Van/Tijd_Tot (type="time" waarden, bv. "18:00") werken we met
// 24-uursblokken op basis van datum én tijd samen: tot en met 24 uur telt
// als 1 huurdag (100%), elk aangebroken extra blok van 24 uur telt als
// extra huurdag (+25% via rental_staffel_factor).
function rental_days($startdatum, $einddatum, $tijdVan = null, $tijdTot = null) {
    try {
        $from = new DateTime($startdatum);
        $to = new DateTime($einddatum);
    } catch (\Exception $e) {
        return 1;
    }
    if ($tijdVan !== null && $tijdTot !== null && $tijdVan !== '' && $tijdTot !== '') {
        try {
            $from = new DateTime("$startdatum $tijdVan");
            $to = new DateTime("$einddatum $tijdTot");
        } catch (\Exception $e) {
            return 1;
        }
        return (int)max(1, ceil(($to->getTimestamp() - $from->getTimestamp()) / 86400));
    }
    if ($to < $from) {
        return 1;
    }
    return (int)$from->diff($to)->days + 1;
}

function cart_total(array $items, int $days = 1) {
    $dagenFactor = rental_staffel_factor($days);
    $total = 0;
    foreach ($items as $item) {
        $total += $item['prijs'] * $item['aantal'] * $dagenFactor;
    }
    return round($total, 2);
}

// Factuurdatum (timestamp): de vastgelegde factuurdatum, anders de besteldatum
function bb_factuur_ts(array $order): int {
    return strtotime($order['factuur_datum'] ?? '') ?: strtotime((string)$order['created_at']);
}

// Factuurnummer, gelijk op de klant- en de admin-factuur (bv. 2026-0012)
function bb_factuurnummer(array $order): string {
    return date('Y', bb_factuur_ts($order)) . '-' . str_pad((string)$order['id'], 4, '0', STR_PAD_LEFT);
}

// Regels tussen de artikelen en het totaal: [omschrijving, bedrag]
function bb_factuur_regels(array $order, array $items): array {
    $besteldOp = $order['created_at'] ?? null;
    $dagen = rental_days($order['startdatum'], $order['einddatum'], $order['tijd_van'] ?? null, $order['tijd_tot'] ?? null);
    $factor = rental_staffel_factor($dagen, $besteldOp);
    $dagprijs = array_sum(array_map(fn($i) => (float)$i['prijs_per_stuk'] * (int)$i['aantal'], $items));
    $huur = round($dagprijs * $factor, 2);
    $korting = (float)($order['korting_bedrag'] ?? 0);
    $totaal = (float)$order['totaalprijs'];
    $pakket = round($totaal + $korting - $huur, 2);
    $excl = round($totaal / 1.21, 2);

    $regels = [["Huur voor $dagen dag" . ($dagen === 1 ? '' : 'en') . ' (dag 1 = 100%, extra dag = ' . (int)round(rental_staffel_extra_dag($besteldOp) * 100) . '%; factor ' . number_format($factor, 2, ',', '.') . ')', $huur]];
    if ($pakket != 0) $regels[] = ['Verrekening pakketprijs', $pakket];
    if ($korting > 0) $regels[] = ['Kortingscode ' . ($order['kortingscode'] ?? ''), -$korting];
    $regels[] = ['Totaal excl. btw', $excl];
    $regels[] = ['Btw 21%', round($totaal - $excl, 2)];
    return $regels;
}

function cart_count(array $items) {
    $count = 0;
    foreach ($items as $item) {
        $count += (int)$item['aantal'];
    }
    return $count;
}

// Geeft de datums (Y-m-d) tussen $fromDate en $toDate terug waarop minstens 1 product
// uit de winkelwagen niet voldoende voorraad heeft (bestaande bestellingen meegerekend)
// of manueel geblokkeerd is via het admin-dashboard (tabel product_blocks).
// ============================================================================
// GOOGLE AGENDA: bouwt een directe "evenement aanmaken"-link voor Google Agenda.
// Data/tijden worden als LOKALE tijd (België) doorgegeven: bewust zonder 'Z'
// achteraan, zodat Google Agenda de lokale tijdzone van de gebruiker aanhoudt.
// ============================================================================
function build_google_calendar_url($titel, $startdatum, $einddatum, $tijdVan = null, $tijdTot = null, $locatie = '', $details = '') {
    $startTijd = (is_string($tijdVan) && strlen(trim($tijdVan)) >= 5) ? substr(trim($tijdVan), 0, 5) : '09:00';
    $eindTijd  = (is_string($tijdTot) && strlen(trim($tijdTot)) >= 5) ? substr(trim($tijdTot), 0, 5) : '23:59';
    try {
        $start = new DateTime(trim((string)$startdatum) . ' ' . $startTijd);
        $eind  = new DateTime(trim((string)$einddatum) . ' ' . $eindTijd);
    } catch (\Exception $e) {
        return '';
    }
    if ($eind < $start) {
        $eind = $start;
    }
    $fmt = 'Ymd\THis'; // bv. 20260301T090000 (zonder Z -> lokale tijd)
    $params = [
        'action'   => 'TEMPLATE',
        'text'     => $titel,
        'dates'    => $start->format($fmt) . '/' . $eind->format($fmt),
        'location' => $locatie,
        'details'  => $details,
    ];
    return 'https://calendar.google.com/calendar/render?' . http_build_query($params);
}

// ============================================================================
// KORTINGSCODES: opzoeken van een geldige code en het kortingsbedrag berekenen.
// Een code is geldig als ze bestaat, actief is en CURDATE() binnen de
// actieve periode (geldig_van - geldig_tot) ligt.
// ============================================================================
function discount_zoek_geldige(PDO $pdo, string $code) {
    $code = strtoupper(preg_replace('/\s+/', '', $code));
    if ($code === '') {
        return null;
    }
    try {
        $stmt = $pdo->prepare("
            SELECT id, code, korting_type, korting_waarde
            FROM discount_codes
            WHERE code = ? AND actief = 1 AND geldig_van <= CURDATE() AND geldig_tot >= CURDATE()
            LIMIT 1
        ");
        $stmt->execute([$code]);
        $row = $stmt->fetch();
    } catch (\PDOException $e) {
        // Tabel bestaat (nog) niet -> graceful fallback: geen korting
        return null;
    }
    return $row ?: null;
}

// Berekent het kortingsbedrag op een subtotaal. Percentage -> % van het
// subtotaal; 'bedrag' -> vast bedrag. Het eindtotaal blijft minimaal €0,00.
function discount_bereken($codeData, $subtotaal) {
    if (!$codeData) {
        return 0.0;
    }
    $subtotaal = (float)$subtotaal;
    if ($codeData['korting_type'] === 'percentage') {
        $korting = round($subtotaal * ((float)$codeData['korting_waarde'] / 100), 2);
    } else {
        $korting = round((float)$codeData['korting_waarde'], 2);
    }
    return min(max(0.0, $korting), $subtotaal);
}

// Geeft de datums (Y-m-d) terug waarop minstens 1 product uit de winkelwagen
// niet voldoende voorraad heeft of manueel geblokkeerd is (product_blocks).
function cart_unavailable_dates(PDO $pdo, array $cartItems, string $fromDate, string $toDate) {
    $unavailable = [];
    try {
        $from = new DateTime($fromDate);
        $to = new DateTime($toDate);
    } catch (\Exception $e) {
        return [];
    }
    if ($from > $to) {
        return [];
    }
    $numDays = (int)$from->diff($to)->days + 1;

    // Geannuleerde bestellingen en verwijderde blokkeringen tellen niet mee
    $orderActief = bb_order_actief($pdo, 'o');
    $blokActief = bb_niet_verwijderd($pdo, 'product_blocks');
    $stmt = $pdo->prepare("
        SELECT o.startdatum, o.einddatum, oi.aantal
        FROM order_items oi
        JOIN orders o ON o.id = oi.order_id
        WHERE oi.product_id = ? AND o.einddatum >= ? AND o.startdatum <= ? AND $orderActief
    ");
    $stmtBlocks = $pdo->prepare("
        SELECT startdatum, einddatum
        FROM product_blocks
        WHERE product_id = ? AND einddatum >= ? AND startdatum <= ? AND $blokActief
    ");

    foreach ($cartItems as $item) {
        $productId = (int)$item['product_id'];
        $neededQty = (int)$item['aantal'];
        $stock = (int)$item['voorraad'];

        $stmt->execute([$productId, $fromDate, $toDate]);
        $reservations = $stmt->fetchAll();

        $stmtBlocks->execute([$productId, $fromDate, $toDate]);
        $blocks = $stmtBlocks->fetchAll();

        for ($i = 0; $i < $numDays; $i++) {
            $day = (clone $from)->modify("+$i day");
            $dayStr = $day->format('Y-m-d');
            if (in_array($dayStr, $unavailable, true)) {
                continue;
            }

            foreach ($blocks as $block) {
                if ($block['startdatum'] <= $dayStr && $block['einddatum'] >= $dayStr) {
                    $unavailable[] = $dayStr;
                    continue 2;
                }
            }

            $reservedQty = 0;
            foreach ($reservations as $res) {
                if ($res['startdatum'] <= $dayStr && $res['einddatum'] >= $dayStr) {
                    $reservedQty += (int)$res['aantal'];
                }
            }
            if ($stock - $reservedQty < $neededQty) {
                $unavailable[] = $dayStr;
            }
        }
    }

    return $unavailable;
}

// ===========================================================================
// WEBP-HELPERS: evenementfoto's (uploads/events/) worden als .webp geserveerd.
// Bij upload zet admin/dashboard.php automatisch een .webp-kopie naast het
// origineel (PHP GD, bb_convert_to_webp); bij weergave wordt de .webp
// gebruikt als die bestaat, met fallback naar het originele jpg/png/gif.
// ===========================================================================

// Geeft het .webp-pad naast een afbeeldingsbestand terug (alleen voor
// converteerbare extensies), anders null.
function bb_webp_sibling_pad($path) {
    $webp = preg_replace('/\.(jpe?g|png|gif|webp)$/i', '.webp', (string)$path, 1, $count);
    return $count ? $webp : null;
}

// Geeft het te gebruiken afbeeldingsadres terug (pad relatief t.o.v. de
// webroot): de .webp-variant als die bestaat, anders het origineel.
function bb_image_src($filePath) {
    $webp = bb_webp_sibling_pad($filePath);
    if ($webp !== null && is_file(__DIR__ . '/' . $webp)) {
        return $webp;
    }
    return $filePath;
}

// Verkleint een afbeelding (in-place) zodat de langste zijde maximaal $maxZijde
// pixels is. Productfoto's van 2+ MB worden zo enkele honderden kB.
// Geeft true terug als er verkleind werd. Vereist PHP GD; zonder GD blijft het origineel.
// EXIF-oriëntatie van een JPEG (gsm-foto's staan vaak "gedraaid" opgeslagen
// met een oriëntatievlag). GD negeert die vlag en bij opnieuw opslaan valt de
// EXIF weg, dus de pixels moeten zelf rechtgezet worden.
function bb_jpeg_orientatie($absPad): int {
    if (!function_exists('exif_read_data')) {
        return 1;
    }
    $exif = @exif_read_data($absPad);
    return (int)($exif['Orientation'] ?? 1);
}

function bb_gd_orientatie_toepassen($img, int $orientatie) {
    if (in_array($orientatie, [2, 4, 5, 7], true) && function_exists('imageflip')) {
        imageflip($img, IMG_FLIP_HORIZONTAL);
    }
    $hoek = [3 => 180, 4 => 180, 5 => 90, 6 => 270, 7 => 270, 8 => 90][$orientatie] ?? 0;
    if ($hoek !== 0) {
        $gedraaid = imagerotate($img, $hoek, 0);
        if ($gedraaid) {
            imagedestroy($img);
            return $gedraaid;
        }
    }
    return $img;
}

function bb_verklein_afbeelding($absPad, int $maxZijde = 1200): bool {
    if (!function_exists('imagecreatetruecolor') || !is_file($absPad)) {
        return false;
    }
    $info = @getimagesize($absPad);
    if ($info === false) {
        return false;
    }
    $orientatie = $info[2] === IMAGETYPE_JPEG ? bb_jpeg_orientatie($absPad) : 1;
    if (max($info[0], $info[1]) <= $maxZijde && $orientatie === 1) {
        return false; // klein genoeg en recht: origineel ongemoeid laten
    }
    switch ($info[2]) {
        case IMAGETYPE_JPEG: $bron = @imagecreatefromjpeg($absPad); break;
        case IMAGETYPE_PNG:  $bron = @imagecreatefrompng($absPad); break;
        case IMAGETYPE_WEBP: $bron = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($absPad) : false; break;
        default: return false; // GIF (mogelijk geanimeerd) ongemoeid laten
    }
    if (!$bron) {
        return false;
    }
    $bron = bb_gd_orientatie_toepassen($bron, $orientatie);
    $bronB = imagesx($bron);
    $bronH = imagesy($bron);
    $schaal = min(1, $maxZijde / max($bronB, $bronH));
    $b = max(1, (int)round($bronB * $schaal));
    $h = max(1, (int)round($bronH * $schaal));
    $doel = imagecreatetruecolor($b, $h);
    if ($info[2] !== IMAGETYPE_JPEG) {
        imagealphablending($doel, false);
        imagesavealpha($doel, true);
    }
    imagecopyresampled($doel, $bron, 0, 0, 0, 0, $b, $h, $bronB, $bronH);
    $ok = false;
    if ($info[2] === IMAGETYPE_JPEG) {
        $ok = @imagejpeg($doel, $absPad, 82);
    } elseif ($info[2] === IMAGETYPE_PNG) {
        $ok = @imagepng($doel, $absPad, 7);
    } elseif ($info[2] === IMAGETYPE_WEBP) {
        $ok = @imagewebp($doel, $absPad, 82);
    }
    imagedestroy($bron);
    imagedestroy($doel);
    return (bool)$ok;
}

// Converteert een geüpload afbeeldingsbestand naar .webp met PHP GD.
// $absSrcPath = absoluut pad van het origineel. Geeft het absolute .webp-pad
// terug, of null als conversie niet lukt (dan blijft het origineel werken).
function bb_convert_to_webp($absSrcPath) {
    if (!function_exists('imagewebp') || !is_file($absSrcPath)) {
        return null;
    }
    $info = @getimagesize($absSrcPath);
    if ($info === false) {
        return null;
    }
    switch ($info[2]) {
        case IMAGETYPE_JPEG:
            $img = @imagecreatefromjpeg($absSrcPath);
            if ($img) {
                // webp heeft geen EXIF-oriëntatie: pixels rechtzetten
                $img = bb_gd_orientatie_toepassen($img, bb_jpeg_orientatie($absSrcPath));
            }
            break;
        case IMAGETYPE_PNG:
            $img = @imagecreatefrompng($absSrcPath);
            if ($img) {
                imagealphablending($img, false);
                imagesavealpha($img, true);
            }
            break;
        case IMAGETYPE_GIF:
            $img = @imagecreatefromgif($absSrcPath);
            break;
        case IMAGETYPE_WEBP:
            $img = @imagecreatefromwebp($absSrcPath);
            break;
        default:
            return null;
    }
    if (!$img) {
        return null;
    }
    imagepalettetotruecolor($img); // GIF's en palet-PNG's: imagewebp() kan geen paletafbeelding aan
    $webpAbs = preg_replace('/\.(jpe?g|png|gif|webp)$/i', '.webp', $absSrcPath, 1, $count);
    if (!$count) {
        imagedestroy($img);
        return null;
    }
    $ok = @imagewebp($img, $webpAbs, 82);
    imagedestroy($img);
    return $ok ? $webpAbs : null;
}

// Beveiligingshelpers (2FA, sessie-vingerafdruk, tokens, Sec-Fetch-Site)
require_once __DIR__ . '/includes/beveiliging.php';
