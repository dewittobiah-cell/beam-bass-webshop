---
name: beam-bass-webshop
description: Load this skill when working on the Beam & Bass verhuurwebshop (\\mc-media01\web\webshop) — index.php, config.php, factuur.php, admin/dashboard.php, de podium-visualizer, prijzen/pakketten of de database webshoptobiah. Bevat de projectconventies, DB-structuur, UI-palette, werkomgeving-valkuilen en verificatiewerkwijze opgebouwd uit eerdere chats.
---

# Beam & Bass webshop

## Projectcontext

- Verhuurwebshop voor licht & geluid ("Beam & Bass"),staat op `\\mc-media01\web\webshop\`.
- Kernbestanden: `index.php` (webshop + winkelwagen + visualizer + JS, ±3750+ regels), `config.php` (DB + helpers), `factuur.php`, `login.php`, `admin/dashboard.php` (beheer), `admin/auth_check.php`, `sql/` (migraties), `stylesheet.css`.
- Er staan backup-kopieën in de root (`index copy.php`, `index_original_20261026.php`, `index - kopie (2/3/5).php`) — nuttig als referentie wanneer iets kapot lijkt; overschrijf ze niet.
- Alles wordt in het Nederlands geschreven (UI-teksten en comments), `lang="nl-BE"`.

## Werkomgeving en valkuilen

- Shell is PowerShell 5.1 op Windows: gebruik **enkele quotes** voor UNC-paden (`'\\mc-media01\web\webshop\index.php'`), en `Get-Content -Encoding UTF8` / `Select-String -SimpleMatch` voor correcte lezing van UTF-8 bestanden.
- Geen PHP CLI en geen browser op deze machine. Verificatie gebeurt structureel: `php -l` indien er een portable PHP beschikbaar is (eerdere download staat in `%TEMP%\php-lint\php\`), daarnaast accoladebalans in JS tellen, `Select-String` op ankers, en gewijzigde regels teruglezen.
- Let op: schrijven naar productiebestanden via tmp-file + rename op de UNC-share kan `WinError 5 Toegang geweigerd` geven; bij een mislukte edit het bestand opnieuw lezen en opnieuw proberen.
- Database: MySQL op `192.168.1.2`, db `webshoptobiah`, gebruiker `webshopdb` (credentials bovenaan `config.php`). **Deze gebruiker heeft GEEN DELETE-rechten** (SQLSTATE 42000/1142). Vermijd dus DELETE-flows of schrijf UPDATE-only logica; anders GRANT DELETE nodig. DB-wachtwoord is gedeeld geweest — gebruiker heeft gewaarschuwd dat het ververst moet worden na testen.
- SQL-migraties: lever aparte scripts in `sql/`, maak kolommen optioneel (NULL / DEFAULT) en geef graceful fallback in PHP als een kolom nog niet bestaat. Check eerst of kolommen al bestaan — `#1060 Dubbele kolomnaam` kwam al voor bij `orders.kortingscode`.

## Beveiliging en rollen

- Altijd PDO prepared statements. CSRF via `csrf_field()` / `csrf_verify()` op elk POST-formulier (producten, reviews, pakketten, evenementfoto's — verwijderen nooit via GET-link).
- Rollen: `klant` / `medewerker` / `admin` in `$_SESSION['user_rol']`. Helpers in `config.php`: `rol_is()`, `is_admin()`, `is_personeel()`. `admin/auth_check.php` laat admin+medewerker toe, definieert `IS_FULL_ADMIN` en `admin_mag_sectie()`.
- `admin/dashboard.php`: server-side POST-gates — producten/pakketten = admin-only; bestellingen/blokkeringen/foto's/reviews = personeel. Klanten-sectie alleen voor admin.
- DB-toegang per rol: `config.php` heeft `$userPersoneel`/`$passPersoneel` (val-back op `webshopdb` indien leeg); `get_pdo()` kiest de personeelsuser als `is_personeel()` en de credentials gevuld zijn. Bezoekers/klanten verbinden als `webshopdb`.
- Meldingen in de UI nooit als pre-DOCTYPE `echo`, maar via `$toastNotification` + `showToast()` (toast-container onderaan `index.php`).

## Prijslogica

- Huurdagen in 24-uursblokken op basis van datum én tijd: combineer `startdatum` + `Tijd_Van` en `einddatum` + `Tijd_Tot`. `rental_days($startdatum, $einddatum, $tijdVan = null, $tijdTot = null)` in `config.php` retourneert `(int) max(1, ceil($seconden / 86400))`.
- Staffel: dag 1 = 100%, elke extra dag +25%: `staffelFactor = 1 + 0.25 * (huurdagen - 1)` (sinds 2026-12-10; `BB_STAFFEL_EXTRA_DAG` in config.php, JS via `BB_CONFIG.staffelExtraDag`; oudere bestellingen 50% via `BB_STAFFEL_GELDIG_VANAF`).
- Frontend: `getSelectedRentalDays()` combineert `calSelectStart`/`calSelectEnd` met `input[name="Tijd_Van"]`/`input[name="Tijd_Tot"]`; live herberekening via `renderCart(lastCartData)` op change/input-events. Validatie op `#checkoutForm`: bij gelijke datums moet `Tijd_Tot` later zijn dan `Tijd_Van`, ook backend in `confirm_order`.
- Vaste pakketprijs: `packages.vaste_prijs` (NULL = som van producten). JS `getFixedPriceSetForCart()` + PHP `detect_fixed_package_dayprice()` in `confirm_order`.

## Database-structuur (relevant)

- `orders`: o.a. `tijd_van`, `tijd_tot`, `kortingscode`, `korting_bedrag`.
- `packages` (naam, icoon, beschrijving, vaste_prijs NULLABLE, volgorde, actief) + `package_items` (FK's CASCADE). "Populaire sets" op `index.php` komen dynamisch uit deze tabellen (`POPULAR_SETS` via `json_encode`), niet meer hardcoded.
- `discount_codes`: code UNIQUE, korting_type ENUM('percentage','bedrag'), korting_waarde, geldig_van/tot, actief.
- Migratievoorbeeld: `sql/packages_migratie.sql`.

## UI-conventies

- Donker palet: achtergronden `#0f172a`, `#1e293b`, `#334155`; accenten `#38bdf8` en `#1D4ED8`. Tekst `#f8fafc`/`#cbd5e1`. Mobiel: `@media 640px`.
- `#RentForm` is accordion per categorie (`cat-accordion`, header `toggleCatHeader(this)`, badge met aantal geselecteerd via `updateCatBadges()`, live zoekveld `#productZoekveld`, "Alles openen/sluiten"). Alleen de eerste categorie staat standaard open; `applySet()` klapt betrokken categorieën open.
- Productnamen in JS-rendering altijd escappen met `escSet()` (XSS).
- Gasten: `#productModal` staat buiten het login-blok; gast-opstellingen worden bewaard in `sessionStorage` (key `bb_setup_na_login`) en hersteld na login via `restoreSetupFromSessionStorage()`.
- Productfoto's: pad `images/products/` op basis van product-id; uploadveld voor foto's staat in `admin/dashboard.php`.

## Podium-visualizer (canvas in index.php)

- `ROLE_CONFIG` (±regel 1780-1805) koppelt `visual_role` → gedrag; machine-rollen (`smoke_vertical`, `hazer`, `cold_spark`) zijn kind 'machine'.
- Belangrijke functies: `syncVisualizer()` (telt kaarten, roept `updateSetupPriceBox()` + `updateCatBadges()` aan), `animateStage()`, draw-functies per rol (`drawVerticalSmoke`, `drawHazer`, `drawColdSpark`, `drawTStand`, DJ/dj-booth via draw-function indien klant een DJ wil), klik-dispatch op canvas (cold_spark → `triggerColdSparks`, anders → `triggerExtraSmoke`).
- Deeltjes: `sparkParticles` (limiet 420), `machineBursts` decay 0.012/frame voor smoke/hazer, 0.008 voor cold spark; klik zet burst op 1.0. Machines op x = centerX ± 320.
- T-statief: max 4 lichten per statief; bij toevoegen mag de klant alleen lichten kiezen die al op de visualisatie staan; hangende lichten schijnen naar beneden.
- Nieuwe rollen (t_stand, laser, par_light, pin_pointer, cold_spark) moeten in **beide** visual_role-dropdowns van `admin/dashboard.php` terechtkomen, niet alleen in de visualizer.

## Aanpak bij bugfixes

1. Lees eerst het relevante blok in het actuele bestand en vergelijk eventueel met een backup-kopie; zoek met `Select-String` naar functieankers.
2. Vermoed bij "iets verdwijnt in de visualizer" een runtime-JS-fout die `animateStage` crasht vóór het tekenen, of een count van 0 doordat een rol niet herkend wordt — controleer `ROLE_CONFIG`, `syncVisualizer()` en het tekenblok in die volgorde.
3. Verifieer na elke wijziging: accoladebalans JS, `php -l` (indien beschikbaar), gewijzigde regels teruglezen, en meld aan de gebruiker wat de oorzaak was en wat er veranderd is.
4. Lever SQL-scripts apart en uitvoerbaar; verifieer tegen de echte DB waar mogelijk (connect via credentials uit `config.php`).
