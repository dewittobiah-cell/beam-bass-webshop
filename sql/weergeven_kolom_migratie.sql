-- ============================================================================
-- Migratie: kolom 'weergeven' op products.
-- 0 (default) = uitverkocht product NIET tonen op de huurpagina
-- 1          = uitverkocht product WEL tonen (met wachtlijst-UI)
-- Producten MET voorraad worden altijd getoond, ongeacht deze vlag.
--
-- Veilig om meerdere keren uit te voeren, op MySQL én MariaDB
-- (ADD COLUMN IF NOT EXISTS bestaat enkel in MariaDB).
-- ============================================================================
SET @bb_sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE products ADD COLUMN weergeven TINYINT(1) NOT NULL DEFAULT 0',
        'SELECT ''kolom weergeven bestaat al''')
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'weergeven'
);
PREPARE bb_stmt FROM @bb_sql;
EXECUTE bb_stmt;
DEALLOCATE PREPARE bb_stmt;
