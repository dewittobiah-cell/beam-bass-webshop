-- ============================================================================
-- MIGRATIE: soft-delete, annuleren, Spotify-playlist en vaste factuurdatum
-- (Beam & Bass, december 2026)
--
-- Waarom: de databasegebruiker webshopdb heeft GEEN DELETE-rechten. In plaats
-- van rijen te verwijderen zet de website nu een vlag (verwijderd = 1). Dat
-- heeft ook een voordeel: oude facturen en bestellingen verliezen nooit meer
-- hun productregels wanneer een product "verwijderd" wordt.
--
-- Veilig om meerdere keren uit te voeren: elke kolom wordt enkel toegevoegd als
-- ze nog niet bestaat (werkt op MySQL én MariaDB, zonder ADD COLUMN IF NOT EXISTS).
-- Voer uit als een gebruiker met ALTER-rechten (bv. via phpMyAdmin), op de
-- database webshoptobiah.
--
-- Zolang dit script niet uitgevoerd is, blijft de website werken; alleen
-- "verwijderen" van producten en annuleren van bestellingen tonen dan een
-- melding dat deze migratie nodig is.
-- ============================================================================

DROP PROCEDURE IF EXISTS bb_kolom_toevoegen;
DELIMITER //
CREATE PROCEDURE bb_kolom_toevoegen(IN p_tabel VARCHAR(64), IN p_kolom VARCHAR(64), IN p_definitie VARCHAR(255))
BEGIN
    IF EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = p_tabel)
       AND NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = p_tabel AND COLUMN_NAME = p_kolom) THEN
        SET @bb_sql = CONCAT('ALTER TABLE `', p_tabel, '` ADD COLUMN `', p_kolom, '` ', p_definitie);
        PREPARE bb_stmt FROM @bb_sql;
        EXECUTE bb_stmt;
        DEALLOCATE PREPARE bb_stmt;
    END IF;
END //
DELIMITER ;

-- 1. Soft-delete ("verwijderd") op alle tabellen die in het dashboard verwijderd kunnen worden
CALL bb_kolom_toevoegen('products',               'verwijderd', 'TINYINT(1) NOT NULL DEFAULT 0');
CALL bb_kolom_toevoegen('product_blocks',         'verwijderd', 'TINYINT(1) NOT NULL DEFAULT 0');
CALL bb_kolom_toevoegen('reviews',                'verwijderd', 'TINYINT(1) NOT NULL DEFAULT 0');
CALL bb_kolom_toevoegen('packages',               'verwijderd', 'TINYINT(1) NOT NULL DEFAULT 0');
CALL bb_kolom_toevoegen('discount_codes',         'verwijderd', 'TINYINT(1) NOT NULL DEFAULT 0');
CALL bb_kolom_toevoegen('events_photos',          'verwijderd', 'TINYINT(1) NOT NULL DEFAULT 0');
CALL bb_kolom_toevoegen('newsletter_subscribers', 'verwijderd', 'TINYINT(1) NOT NULL DEFAULT 0');

-- 2. Bestellingen: annuleren, Spotify-playlist en een vaste factuurdatum
CALL bb_kolom_toevoegen('orders', 'geannuleerd',      'TINYINT(1) NOT NULL DEFAULT 0');
CALL bb_kolom_toevoegen('orders', 'spotify_playlist', 'VARCHAR(500) NULL DEFAULT NULL');
CALL bb_kolom_toevoegen('orders', 'factuur_datum',    'DATE NULL DEFAULT NULL');

-- 3. Wachtlijst: kolom notified (bestaat al als sql/waitlist_nieuwsbrief_migratie.sql gebruikt werd)
CALL bb_kolom_toevoegen('stock_waitlist', 'notified', 'TINYINT(1) NOT NULL DEFAULT 0');

-- 4. Bestaande gefactureerde bestellingen krijgen hun besteldatum als factuurdatum
--    (zodat hun factuurnummer/-datum vanaf nu niet meer verandert)
UPDATE orders SET factuur_datum = DATE(created_at) WHERE gefactureerd = 1 AND factuur_datum IS NULL;

DROP PROCEDURE IF EXISTS bb_kolom_toevoegen;

-- ============================================================================
-- OPTIONEEL (enkel als beheerder/root): een apart personeelsaccount, zodat het
-- dashboard niet met dezelfde beperkte gebruiker als de website werkt.
-- Vul daarna db_user_personeel / db_pass_personeel in includes/geheimen.php in.
--   CREATE USER 'webshoppersoneel'@'%' IDENTIFIED BY 'STERK_WACHTWOORD';
--   GRANT SELECT, INSERT, UPDATE ON webshoptobiah.* TO 'webshoppersoneel'@'%';
--   FLUSH PRIVILEGES;
-- DELETE-rechten zijn NIET meer nodig: de website verwijdert nooit rijen.
-- ============================================================================
