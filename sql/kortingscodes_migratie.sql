-- ============================================================================
-- MIGRATIE: KORTINGSCODES (Beam & Bass verhuurwebshop)
-- Uit te voeren op de database "webshoptobiah" (bv. via phpMyAdmin):
--   mysql -h 192.168.1.2 -u webshopdb -p webshoptobiah < kortingscodes_migratie.sql
-- ============================================================================

-- 1. Nieuwe tabel voor kortingscodes
CREATE TABLE IF NOT EXISTS discount_codes (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    code           VARCHAR(50) UNIQUE NOT NULL,
    korting_type   ENUM('percentage', 'bedrag') NOT NULL DEFAULT 'percentage',
    korting_waarde DECIMAL(10,2) NOT NULL,
    geldig_van     DATE NOT NULL,
    geldig_tot     DATE NOT NULL,
    actief         TINYINT(1) NOT NULL DEFAULT 1,
    created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Bestellingen uitbreiden met de gebruikte kortingscode en het kortingsbedrag
--    (beide kolommen zijn optioneel / hebben een veilige default).
--    Elke kolom wordt enkel toegevoegd als ze nog niet bestaat, dus geen
--    "#1060 Dubbele kolomnaam" meer bij opnieuw uitvoeren (MySQL én MariaDB).
SET @bb_sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE orders ADD COLUMN kortingscode VARCHAR(50) NULL AFTER opmerkingen',
        'SELECT ''kolom kortingscode bestaat al''')
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'kortingscode'
);
PREPARE bb_stmt FROM @bb_sql;
EXECUTE bb_stmt;
DEALLOCATE PREPARE bb_stmt;

SET @bb_sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE orders ADD COLUMN korting_bedrag DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER kortingscode',
        'SELECT ''kolom korting_bedrag bestaat al''')
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'korting_bedrag'
);
PREPARE bb_stmt FROM @bb_sql;
EXECUTE bb_stmt;
DEALLOCATE PREPARE bb_stmt;

-- 3. (Optioneel) Voorbeeldcodes om direct te testen:
-- INSERT INTO discount_codes (code, korting_type, korting_waarde, geldig_van, geldig_tot, actief)
-- VALUES ('FUIF20', 'percentage', 20.00, '2026-01-01', '2026-12-31', 1),
--        ('LIMBURG15', 'percentage', 15.00, '2026-01-01', '2026-12-31', 1);
