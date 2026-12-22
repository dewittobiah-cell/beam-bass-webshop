-- ============================================================================
-- DATABASERECHTEN AANSCHERPEN (Beam & Bass, december 2026)
-- Uitvoeren als root op MariaDB (192.168.1.2), NA sql/beveiliging_migratie.sql
-- (de kolommen hieronder moeten al bestaan). Geen procedures/DELIMITER nodig.
-- Vervang eerst de twee WACHTWOORD-placeholders.
--
-- Wat dit doet:
--   1. Eén rol (webshop_rol) met precies de rechten die de website nodig heeft:
--      - SELECT/INSERT/UPDATE per tabel, GEEN DELETE (overal soft delete)
--      - users: schrijven alleen in de kolommen die de site gebruikt, NOOIT `rol`
--        (zelfs een SQL-injectie kan dan geen admin aanmaken)
--   2. webshopdb (bezoekers/klanten) en webshoppersoneel (admin/medewerker)
--      mogen alleen nog verbinden vanaf de webserver zelf (192.168.1.2 / localhost).
--   3. Nieuw wachtwoord voor webshopdb (het oude is ooit gedeeld).KK
--
-- !! LET OP: zodra 'webshopdb'@'192.168.1.2' bestaat, kiest MariaDB dat account
-- !! (specifieker dan '%') voor de webserver. Vanaf dat moment werkt de site
-- !! alleen met het NIEUWE wachtwoord: zet het meteen in includes/geheimen.php.
--
-- Daarna: wachtwoorden in includes/geheimen.php zetten (db_pass, en
-- db_user_personeel = 'webshoppersoneel' + db_pass_personeel) en de site testen.
-- Controleer ook dat poort 3306 NIET open staat naar het internet.
-- ============================================================================

USE webshoptobiah;

-- ---------------------------------------------------------------------------
-- 1. Rol met de rechten
-- ---------------------------------------------------------------------------
CREATE ROLE IF NOT EXISTS webshop_rol;

GRANT SELECT, INSERT, UPDATE ON webshoptobiah.bb_rate_limit          TO webshop_rol;
GRANT SELECT, INSERT, UPDATE ON webshoptobiah.cart_items             TO webshop_rol;
GRANT SELECT, INSERT, UPDATE ON webshoptobiah.discount_codes         TO webshop_rol;
GRANT SELECT, INSERT, UPDATE ON webshoptobiah.events_photos          TO webshop_rol;GRANT SELECT, INSERT, UPDATE ON webshoptobiah.hero_videos            TO webshop_rol;
GRANT SELECT, INSERT, UPDATE ON webshoptobiah.newsletter_subscribers TO webshop_rol;
GRANT SELECT, INSERT, UPDATE ON webshoptobiah.order_items            TO webshop_rol;
GRANT SELECT, INSERT, UPDATE ON webshoptobiah.orders                 TO webshop_rol;
GRANT SELECT, INSERT, UPDATE ON webshoptobiah.package_items          TO webshop_rol;
GRANT SELECT, INSERT, UPDATE ON webshoptobiah.packages               TO webshop_rol;
GRANT SELECT, INSERT, UPDATE ON webshoptobiah.product_blocks         TO webshop_rol;
GRANT SELECT, INSERT, UPDATE ON webshoptobiah.product_stock          TO webshop_rol;
GRANT SELECT, INSERT, UPDATE ON webshoptobiah.product_types          TO webshop_rol;
GRANT SELECT, INSERT, UPDATE ON webshoptobiah.products               TO webshop_rol;
GRANT SELECT, INSERT, UPDATE ON webshoptobiah.reviews                TO webshop_rol;
GRANT SELECT, INSERT, UPDATE ON webshoptobiah.stock_waitlist         TO webshop_rol;

-- users: lezen volledig, schrijven per kolom (NIET rol)
GRANT SELECT ON webshoptobiah.users TO webshop_rol;
GRANT INSERT (naam, email, wachtwoord, telefoon, straatnaam, straatnummer, postcode, gemeente,
              email_geverifieerd, verificatie_token, verificatie_vervaltijd)
      ON webshoptobiah.users TO webshop_rol;
GRANT UPDATE (naam, email, wachtwoord, telefoon, straatnaam, straatnummer, postcode, gemeente,
              token_reset, token_vervaltijd, email_geverifieerd, verificatie_token, verificatie_vervaltijd,
              totp_secret, totp_laatste_stap)
      ON webshoptobiah.users TO webshop_rol;

-- ---------------------------------------------------------------------------
-- 2. Accounts per host (vervang de wachtwoorden!) + rol als standaard
-- ---------------------------------------------------------------------------
CREATE USER IF NOT EXISTS 'webshopdb'@'192.168.1.2'        IDENTIFIED BY 'NIEUW_STERK_WACHTWOORD_WEBSHOP';
CREATE USER IF NOT EXISTS 'webshopdb'@'localhost'          IDENTIFIED BY 'NIEUW_STERK_WACHTWOORD_WEBSHOP';
CREATE USER IF NOT EXISTS 'webshoppersoneel'@'192.168.1.2' IDENTIFIED BY 'NIEUW_STERK_WACHTWOORD_PERSONEEL';
CREATE USER IF NOT EXISTS 'webshoppersoneel'@'localhost'   IDENTIFIED BY 'NIEUW_STERK_WACHTWOORD_PERSONEEL';

GRANT webshop_rol TO 'webshopdb'@'192.168.1.2';
GRANT webshop_rol TO 'webshopdb'@'localhost';
GRANT webshop_rol TO 'webshoppersoneel'@'192.168.1.2';
GRANT webshop_rol TO 'webshoppersoneel'@'localhost';

SET DEFAULT ROLE webshop_rol FOR 'webshopdb'@'192.168.1.2';
SET DEFAULT ROLE webshop_rol FOR 'webshopdb'@'localhost';
SET DEFAULT ROLE webshop_rol FOR 'webshoppersoneel'@'192.168.1.2';
SET DEFAULT ROLE webshop_rol FOR 'webshoppersoneel'@'localhost';

-- ---------------------------------------------------------------------------
-- 3. Het oude account voor elk IP ('%') verwijderen.
--    Pas doen NADAT het nieuwe wachtwoord in includes/geheimen.php staat en
--    je gecontroleerd hebt dat de site werkt. Haal dan de -- weg:
-- ---------------------------------------------------------------------------
-- DROP USER 'webshopdb'@'%';

FLUSH PRIVILEGES;

-- Controle:
SHOW GRANTS FOR webshop_rol;
SHOW GRANTS FOR 'webshopdb'@'192.168.1.2';

-- Rollen toewijzen blijft iets voor root, bv.:
--   UPDATE webshoptobiah.users SET rol = 'admin' WHERE email = 'naam@voorbeeld.be';
--
-- OPGELET: users.rol is nu enum('klant','admin'): de rol 'medewerker' uit de
-- code bestaat in de database nog niet. Wil je medewerkers gebruiken:
--   ALTER TABLE webshoptobiah.users MODIFY rol ENUM('klant','medewerker','admin') NULL DEFAULT 'klant';
