-- ============================================================================
-- MIGRATIE: beveiliging (Beam & Bass, december 2026)
--   1. E-mailbevestiging bij registratie         (users.email_geverifieerd, ...)
--   2. Tweestapsverificatie (TOTP) voor personeel  (users.totp_secret, ...)
--   3. Double opt-in nieuwsbrief + uitschrijflink (newsletter_subscribers.bevestigd, token)
--   4. Double opt-in wachtlijst                    (stock_waitlist.bevestigd, token)
--
-- Bestaande rijen krijgen bevestigd/geverifieerd = 1 (DEFAULT 1), zodat
-- huidige klanten en inschrijvers niets merken. De website zet bij NIEUWE
-- registraties en inschrijvingen zelf 0 tot de link in de mail is aangeklikt.
--
-- Uitvoeren als root (of een gebruiker met ALTER- en INDEX-rechten), bv. in
-- phpMyAdmin > tabblad SQL, of: mysql -u root -p < beveiliging_migratie.sql
-- Veilig om meerdere keren uit te voeren (IF NOT EXISTS, MariaDB 10.11).
-- Geen procedures en geen DELIMITER nodig.
-- Zolang dit script niet gedraaid is, werkt de website zoals voorheen.
-- ============================================================================

USE webshoptobiah;

-- 1. E-mailbevestiging (token = SHA-256-hash van de link, nooit het token zelf)
-- 2. Tweestapsverificatie (base32-geheim + laatst gebruikte tijdstap tegen hergebruik van een code)
ALTER TABLE users
    ADD COLUMN IF NOT EXISTS email_geverifieerd     TINYINT(1)  NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS verificatie_token      CHAR(64)    NULL DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS verificatie_vervaltijd DATETIME    NULL DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS totp_secret            VARCHAR(64) NULL DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS totp_laatste_stap      BIGINT      NULL DEFAULT NULL;

-- 3. Nieuwsbrief: double opt-in + persoonlijke uitschrijflink
ALTER TABLE newsletter_subscribers
    ADD COLUMN IF NOT EXISTS bevestigd TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS token     CHAR(64)   NULL DEFAULT NULL;

-- 4. Wachtlijst: double opt-in
ALTER TABLE stock_waitlist
    ADD COLUMN IF NOT EXISTS bevestigd TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS token     CHAR(64)   NULL DEFAULT NULL;

-- Indexen voor het opzoeken van tokens
CREATE INDEX IF NOT EXISTS idx_users_verificatie_token ON users (verificatie_token);
CREATE INDEX IF NOT EXISTS idx_nl_token ON newsletter_subscribers (token);
CREATE INDEX IF NOT EXISTS idx_wl_token ON stock_waitlist (token);

-- Controle achteraf (niet elk account mag INFORMATION_SCHEMA lezen, daarom als commentaar):
--   SHOW COLUMNS FROM users;
--   SHOW COLUMNS FROM newsletter_subscribers;
--   SHOW COLUMNS FROM stock_waitlist;

-- Noodgeval: telefoon met de authenticator-app kwijt? Schakel 2FA voor dat
-- account uit (als root) en stel het daarna opnieuw in via admin/beveiliging.php:
--   UPDATE webshoptobiah.users SET totp_secret = NULL, totp_laatste_stap = NULL WHERE email = 'naam@voorbeeld.be';
