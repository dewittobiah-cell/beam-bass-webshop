---
name: beam-bass-webshop
description: Load this skill when working on the Beam & Bass verhuurwebshop (\\mc-media01\web\webshop) — index.php (pagina's/?pagina=, footer), config.php, includes/, js/visualizer.js, js/bb-events.js (data-bb-action, CSP), factuur.php, admin/dashboard.php + admin/sections/, de podium-visualizer, prijzen/pakketten of de database webshoptobiah. Bevat de projectconventies, DB-structuur en -rechten, soft-delete-aanpak, UI-palette, werkomgeving-valkuilen en verificatiewerkwijze opgebouwd uit eerdere chats.
---

# Beam & Bass webshop

## Projectcontext

- Verhuurwebshop voor licht & geluid ("Beam & Bass") op `\\mc-media01\web\webshop\`, publiek via `http://tobiah.home.dewitjes.net/webshop/` (HTTPS-certificaat is ongeldig → `BB_BASE_URL` blijft http, geen HTTPS-redirect).
- Publiek e-mailadres: constante `BB_PUBLIEK_EMAIL` (webshop@dewitjes.net) — nooit hardcoded gmail-adressen.
- Structuur:
  - `index.php` — pagina-opbouw, product/pakket/review-queries, formulierafhandeling (reviews, wachtlijst, nieuwsbrief).
  - `config.php` — DB-verbinding, timezone `Europe/Brussels`, helpers (rate limit, soft delete, cart, afbeeldingen, mail, `BB_VISUAL_ROLES`).
  - `includes/` — `head.php` (meta/SEO/JSON-LD), `cart.php` (o.a. `confirm_order`), `auth.php` (login/registratie/account), `geheimen.php` (DB-credentials; map geblokkeerd via `.htaccess`).
  - `js/visualizer.js` — alle front-end JS (visualizer, kalender, winkelwagen, modals, toasts). `js/bb-config.php` levert config aan JS. `js/bb-events.js` — centrale event-delegatie (zie "Pagina's, events en CSP").
  - `css/stylesheet.css`, `image/` (productfoto's in `image/products/`, headerlogo `image/logo-header.png` = bijgesneden `website-icon.jpg` (amber logo, ook favicon/og:image); `logo-nav.jpg` is het oude paarse logo).
  - `factuur.php` (klant), `admin/factuur.php`, `admin/bestellingen_klant.php`.
  - `admin/dashboard.php` = controller (POST-acties, helpers, flash-meldingen via `?melding=`) die views uit `admin/sections/*.php` include (`overzicht`, `bestellingen`, `producten`, `pakketten`, `klanten`, `kortingscodes`, `nieuwsbrief`, `blokkeringen`, `reviews`, `fotos`, `wachtlijst`). Views vereisen `defined('BB_DASHBOARD')`. `admin/admin.css` gebruikt het amber palet.
  - `sql/` — migraties, `404.php`, `sitemap.php`, `robots.txt` (werkt pas echt op de domeinroot).
- Backups/archief staan in `_archief/` (o.a. `backup-20261207/`, `image-origineel/`, `image-ongebruikt/`, `documenten/`), afgeschermd met `Require all denied`. Gebruik ze als referentie, overschrijf ze niet.
- Alles in het Nederlands (UI-teksten en comments), `lang="nl-BE"`, aanspreekvorm je/jij.

## Werkomgeving en valkuilen

- PowerShell 5.1 op Windows: **enkele quotes** voor UNC-paden, `Get-Content -Encoding UTF8`, `Select-String -SimpleMatch`.
- Portable PHP 8.1: `C:\Users\tobiah.dewit\AppData\Local\Temp\php-lint\php\php.exe` — gebruik het lange pad (de `~`-korte vorm breekt ini-parsing) en laad extensies expliciet: `-n -d extension_dir=<php>\ext -d extension=pdo_mysql -d extension=mbstring -d extension=openssl` (+ `gd`, `exif` voor afbeeldingen).
- Smoke test: `php -S 127.0.0.1:8765 -t \\mc-media01\web` en enkel GET-requests (index, sitemap, 404, voorwaarden, js/bb-config.php, robots.txt). Geen POSTs tegen de echte DB.
- Edit op de UNC-share kan "file changed since read" of `WinError 5` geven → opnieuw lezen en opnieuw proberen.

## Database en rechten

- MariaDB 10.11 op `192.168.1.2`, db `webshoptobiah`, gebruiker `webshopdb`. Credentials in `includes/geheimen.php` (env-vars `BB_DB_*` hebben voorrang). Het wachtwoord is ooit gedeeld en moet geroteerd worden — nooit in output herhalen.
- Werkelijke rechten `webshopdb`: SELECT/INSERT/UPDATE op alles; DELETE **alleen** op `cart_items`, `package_items`, `packages`, `reviews`, `product_blocks`, `events_photos`. **Geen DELETE** op `users`, `products`, `orders`, `discount_codes`, `newsletter_subscribers`, `bb_rate_limit`.
- `users.rol` is in de DB `enum('klant','admin')` — 'medewerker' bestaat daar (nog) niet. `users.telefoon` = VARCHAR(20). INSERT in users nooit met `rol` (default 'klant'; na `db_rechten_aanscherpen.sql` heeft de site geen schrijfrecht op `rol`).
- Daarom: **schrijf geen DELETE-flows**. Overal soft delete / UPDATE:
  - `verwijderd`-kolom (products, product_blocks, reviews, packages, discount_codes, events_photos, newsletter_subscribers); filter met `bb_niet_verwijderd($pdo, $tabel, $alias)`.
  - Bestellingen annuleren via `orders.geannuleerd`; filter met `bb_order_actief($pdo, $alias)`.
  - Winkelwagen: `aantal = 0` = verwijderd (`cart_remove_item`, `cart_clear`, `cart_purge_expired`); `cart_get_items` filtert `aantal > 0`.
  - `package_items`: `aantal = 0`. Account verwijderen = anonimiseren (naam "Verwijderde gebruiker", e-mail `verwijderd-<id>@verwijderd.invalid`). Nieuwsbriefinschrijver = anonimiseren.
  - Rate limit: atomaire `INSERT … ON DUPLICATE KEY UPDATE` met `IF()` op `venster_start`; reset = `UPDATE teller = 0`. Sleutel met `bb_client_ip()`.
- Nieuwe kolommen altijd met graceful fallback: `bb_kolom_bestaat($pdo, $tabel, $kolom)` (INFORMATION_SCHEMA, gecachet). Migraties idempotent maken (procedure `bb_kolom_toevoegen` of PREPARE op INFORMATION_SCHEMA) — `#1060 Dubbele kolomnaam` kwam al voor. Migraties met ALTER/CREATE ROUTINE draaien als root (`sql/soft_delete_annulatie_migratie.sql`).
- Relevante kolommen: `orders` (tijd_van, tijd_tot, kortingscode, korting_bedrag, spotify_playlist, factuur_datum, geannuleerd), `stock_waitlist` (notified, aangemaakt_op — melden via `bb_waitlist_verwittig()`), `packages` (naam, icoon, beschrijving, vaste_prijs NULL, volgorde, actief) + `package_items`, `discount_codes` (code UNIQUE, korting_type ENUM('percentage','bedrag'), korting_waarde, geldig_van/tot, actief), `products.foto`, `hero_videos` = hero-achtergrond, video's én foto's (soort ENUM('video','foto'), file_path in `uploads/videos/` resp. `uploads/hero/`, duur_sec voor foto's, originele_naam, grootte_bytes, volgorde, actief, verwijderd — migratie `sql/hero_videos_migratie.sql`, idempotent met `ADD COLUMN IF NOT EXISTS`; helpers `bb_hero_videos()` / `bb_hero_videos_beschikbaar()` / `bb_hero_fotos_beschikbaar()` in config.php; beheer in dashboard > Foto's; homepagina-hero wisselt de actieve items af via `initHeroMedia` in visualizer.js (lagen `.hero-laag`, overvloeier, Ken Burns-zoom op foto's); zonder tabel/items = standaardfoto).
- `confirm_order` lockt productrijen met `SELECT … FOR UPDATE` en bouwt de INSERT dynamisch op uit bestaande optionele kolommen.

## Beveiliging en rollen

- Altijd PDO prepared statements; CSRF via `csrf_field()` / `csrf_verify()` op elk POST-formulier, verwijderen nooit via GET.
- Server-side validatie van alle invoer (lengtes, tijden met regex, Spotify-link moet beginnen met `https://open.spotify.com/`, telefoon-regex). Output escapen; JSON-LD met `JSON_HEX_TAG | JSON_HEX_AMP`; externe links `rel="noopener"`.
- Rollen `klant` / `medewerker` / `admin` (`rol_is()`, `is_admin()`, `is_personeel()`). `admin/auth_check.php` definieert `IS_FULL_ADMIN`, `admin_mag_sectie()` en `MEDEWERKER_SECTIES` (incl. overzicht en wachtlijst). Producten/pakketten/klanten/kortingscodes = admin-only.
- `get_pdo()` kiest de personeelsuser als die in `geheimen.php` ingevuld is, anders `webshopdb`.
- CSP staat in `.htaccess`: `script-src 'self'` (+ Matomo-domein) én `style-src 'self'` (+ Google Fonts), beide **zonder `'unsafe-inline'`** (sinds 2026-12-12) → geen inline `<script>`, geen `onclick=`/`onchange=`/`onsubmit=`, **geen `style="..."` en geen `<style>`** in HTML of in JS-templates (innerHTML). Stijl via klassen in `css/stylesheet.css`, `css/factuur.css`, `admin/admin.css` (`.st-<n>`-klassen = automatisch omgezette oude inline styles), `admin/factuur.css`; dynamisch alleen via `el.style.x = …`/`setProperty` (CSSOM mag) of een `data-*`-attribuut dat JS omzet. Config voor JS via `js/bb-config.php`. Een nieuw extern script-/analyticsdomein moet ook in die CSP. Verder: `Permissions-Policy`, `Cross-Origin-Opener-Policy: same-origin`.
- `includes/beveiliging.php` (geladen door config.php): `bb_token()`, sessie-vingerafdruk (`bb_sessie_vingerafdruk_zetten/_ok`, `bb_sessie_gebruiker($pdo)` voor endpoints zonder eigen user-query, `bb_sessie_beeindigen()`) zodat een wachtwoordwijziging andere sessies uitlogt; TOTP-2FA (`bb_totp_*`, `bb_2fa_beschikbaar`); `bb_is_cross_site_verzoek()` (Sec-Fetch-Site, gebruikt in `js/bb-config.php`/`js/admin-dashboard.php`); `bb_dummy_password_verify()`; constanten `BB_2FA_VERPLICHT_PERSONEEL`, `BB_MAX_OPEN_BESTELLINGEN`, `BB_VERIFICATIE_TTL_SECONDS`.
- Inloggen: na juist wachtwoord eventueel e-mailbevestiging (`users.email_geverifieerd`) en 2FA (`users.totp_secret`, stap in sessie `bb_2fa_user_id`, max 5 min). 2FA instellen in `admin/beveiliging.php` (personeel) of `beveiliging.php` (iedereen, optioneel; link in "Mijn profiel", uitzetten = wachtwoord + code); `auth_check.php` dwingt het af voor personeel zodra de kolommen bestaan, en vraagt daarna één keer per sessie opnieuw een code om het dashboard te ontgrendelen (`admin/ontgrendel.php`, sessievlag `bb_dashboard_ontgrendeld` = user-id, geldt tot uitloggen). Profiel: nieuw e-mailadres of wachtwoord vraagt het huidige wachtwoord. Registreren/nieuwsbrief: generieke meldingen (geen user-enumeration).
- Nieuwsbrief en wachtlijst: double opt-in (`bevestigd`, `token`; links `index.php?nieuwsbrief=bevestig|uit&t=…`, `?wachtlijst=bevestig&t=…`, daarna PRG met `$_SESSION['bb_toast_flash']`); nieuwsbrief met uitschrijflink + `List-Unsubscribe` (`bb_mail()` 5e parameter = extra headers).
- Migraties voor dit alles: `sql/beveiliging_migratie.sql` (als root); rechten: `sql/db_rechten_aanscherpen.sql`. Alle code checkt de kolommen met `bb_kolom_bestaat()`. Proxy: nginx zet `X-Real-IP`, Apache `REMOTE_ADDR` is al het echte IP → `BB_TRUST_PROXY_HEADERS` blijft false.
- Gebruik `bb_post_tekst('veld')` (includes/auth.php) voor tekstvelden: arrays worden ''.
- UI-meldingen via `$toastNotification` + `showToast(msg, type)` — geen `alert()`, geen echo vóór DOCTYPE. In admin: flash-codes via `admin_redirect(...)` en `?melding=`.

## Prijslogica

- Huurdagen in 24-uursblokken (datum + tijd): `rental_days($start, $eind, $tijdVan, $tijdTot)` = `max(1, ceil(sec / 86400))`. JS `getSelectedRentalDays()` idem.
- Staffel: `1 + 0.25 * (huurdagen - 1)` (sinds 2026-12-10; constante `BB_STAFFEL_EXTRA_DAG` in config.php, JS leest `BB_CONFIG.staffelExtraDag`). Bestellingen van vóór `BB_STAFFEL_GELDIG_VANAF` rekenen met 50%: geef `created_at` mee aan `rental_staffel_factor()`. Vaste pakketprijs: `packages.vaste_prijs` (JS `getFixedPriceSetForCart()`, PHP `detect_fixed_package_dayprice()`).
- Factuurnummer/-datum: `orders.factuur_datum` (fallback aanmaakdatum); bij "gefactureerd" wordt `factuur_datum = COALESCE(factuur_datum, CURDATE())`.

## UI-conventies

- Webshop: donker palet `#0f172a`, `#1e293b`, `#334155`; accenten `#38bdf8`/`#1D4ED8`; tekst `#f8fafc`/`#cbd5e1`. Merkaccent (webshop én admin, sinds 2026-12-11): amber `#f59e0b`, hover `#fbbf24`, tekst óp amber donker `#0f172a` (`--on-accent`), nooit wit. Mobiel `@media 640px`.
- Kalender: klassen `cal-day`, `cal-day-past`, `cal-day-unavailable`, `cal-day-selected`. Tonen/verbergen via klasse `bb-hidden`.
- `#RentForm` accordion per categorie (`toggleCatHeader`, `updateCatBadges`, zoekveld `#productZoekveld`); productnamen in JS escapen met `escSet()`.
- Gast-opstellingen in `sessionStorage` (`bb_setup_na_login`), hersteld met `restoreSetupFromSessionStorage()`.
- Productfoto's: eerst `products.foto`, anders `<id>.jpg` in `image/products/`; `bb_image_src()` kiest webp-variant. Uploads via `bb_verklein_afbeelding()` (max ±1200 px, EXIF-oriëntatie) + `bb_convert_to_webp`.

## Pagina's, events en CSP

- Elke sectie van `index.php` heeft een eigen adres `index.php?pagina=<slug>` (slugs `home`, `huren`, `assortiment`, `over-ons`, `contact`; sectie-id's resp. `home`, `huren`, `assortiment`, `over-ons`, `CONTACTEER-ONS`). Definitie in `$bbPaginas` (titel + beschrijving per pagina); onbekende slug = `home`.
  - Helpers in index.php: `bb_sectie_attr($slug)` (id, `active` bij laden, `data-pagina`, `data-titel`), `bb_sectie_kop($slug, $html)` (`<h1>` voor de geladen pagina, anders `<h2>` — precies één h1 per pagina), `bb_pagina_url($slug)`.
  - `includes/head.php` haalt titel/beschrijving/canonical uit `$bbPaginas`; `sitemap.php` lijst dezelfde URL's. Nieuwe pagina = `$bbPaginas` + sectie + sitemap.
  - JS `showSection(id)` wisselt zonder herladen en zet met `history.replaceState` `?pagina=` + `document.title` (andere parameters zoals `?token=` blijven); oude `#`-links werken nog.
- Interne links: echte `href="<?php echo bb_pagina_url(...) ?>"` + `data-bb-action="showSection" data-section="<sectie-id>"`. Ctrl/Cmd/Shift/middelklik laat bb-events.js aan de browser (nieuw tabblad).
- `js/bb-events.js` (index én admin, `defer`): één click-/submit-/change-listener.
  - Klik: `data-bb-action="<actie>"` + args als `data-*` (bv. `data-product-id`, `data-dir`, `data-tab`). Bij `<a>` wordt `href="#"` onderdrukt. Nieuwe actie = case toevoegen in de switch; de functie zelf staat in visualizer.js of `js/admin-dashboard.php`.
  - `showSection` + `data-target="<id>"` scrollt daarna naar dat blok, + `data-top` naar boven (footerlinks). `scrollToId` scrollt binnen een sectie zonder de hash te wijzigen (assortiment-chips `assortiment-cat-<i>`).
  - Bevestigen: `data-bb-action="confirm" data-bb-msg="…"` op een knop, of `data-bb-confirm="…"` op een `<form>`.
  - Change: `data-bb-change` (`requestSubmitOrderStatus`, `setTStandSlot`).
- Footer (`.site-footer` in index.php): merk + `BB_ONDERNEMINGSNUMMER` / `BB_BTW_NUMMER`, contact (`BB_ADRES`, `BB_PUBLIEK_EMAIL`), navigatie, "Huren" per categorie (links naar `assortiment-cat-<i>`), nieuwsbrief en sociale media. Ondernemingsnummer en adres in config.php zijn nog **placeholders** (`0XXX.XXX.XXX`, `Straatnaam 0`) — niet als echte gegevens behandelen.

## Podium-visualizer (js/visualizer.js)

- `ROLE_CONFIG` (±regel 586) koppelt `visual_role` → gedrag; machine-rollen (`smoke_vertical`, `hazer`, `cold_spark`) zijn kind 'machine'.
- Functies: `syncVisualizer()`, `animateStage()`, draw-functies per rol, klik-dispatch (cold_spark → `triggerColdSparks`, anders `triggerExtraSmoke`).
- Deeltjes: `sparkParticles` (limiet 420), `machineBursts` decay 0.012 (smoke/hazer) / 0.008 (cold spark). Machines op centerX ± 320. T-statief max 4 lichten, alleen lichten die al op de visualisatie staan.
- Nieuwe rollen toevoegen in `ROLE_CONFIG` **én** in `BB_VISUAL_ROLES` (config.php) — die array voedt beide admin-dropdowns en de validatie.

## Aanpak bij bugfixes

1. Lees het actuele blok, vergelijk eventueel met `_archief/backup-20261207/`; zoek functieankers met Grep.
2. "Iets verdwijnt in de visualizer" → runtime-JS-fout in `animateStage` of onbekende rol: check `ROLE_CONFIG`, `syncVisualizer()`, tekenblok.
3. Verifieer: `php -l`, accoladebalans JS/CSS, gewijzigde regels teruglezen, eventueel GET-smoke-test; meld oorzaak en wijziging.
4. SQL apart en idempotent in `sql/`; verifieer read-only tegen de echte DB waar mogelijk.
