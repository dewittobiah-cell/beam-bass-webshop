-- ============================================================
-- FAQ-vragen van bezoekers + "geschikt tot X personen" per pakket
--
-- 1. Tabel `faq_vragen`: bezoekers stellen een vraag onderaan de FAQ
--    (pagina Huren). Beantwoorden en publiceren in dashboard > FAQ.
-- 2. Kolom `packages.max_personen`: in dashboard > Pakketten in te vullen,
--    op de website getoond als "Geschikt tot X personen".
--
-- Uitvoeren als root, net als de andere migraties. Idempotent: opnieuw
-- uitvoeren kan geen kwaad. Zolang dit script niet gedraaid is, werkt de
-- site gewoon verder zonder deze onderdelen.
-- ============================================================

USE webshoptobiah;

CREATE TABLE IF NOT EXISTS faq_vragen (
    id INT AUTO_INCREMENT PRIMARY KEY,
    naam VARCHAR(100) DEFAULT NULL,           -- niet verplicht
    vraag VARCHAR(500) NOT NULL,
    antwoord TEXT DEFAULT NULL,               -- NULL = nog niet beantwoord
    zichtbaar TINYINT(1) NOT NULL DEFAULT 0,  -- 1 = in de FAQ op de website
    verwijderd TINYINT(1) NOT NULL DEFAULT 0, -- soft delete: de site verwijdert nooit rijen
    aangemaakt_op TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    beantwoord_op DATETIME DEFAULT NULL,
    KEY idx_faq_publiek (verwijderd, zichtbaar)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE packages ADD COLUMN IF NOT EXISTS max_personen SMALLINT UNSIGNED DEFAULT NULL AFTER vaste_prijs;

-- ============================================================
-- DATABASE-RECHTEN (geen DELETE nodig)
-- Na sql/db_rechten_aanscherpen.sql heeft de site alleen rechten per tabel
-- via webshop_rol, dus de nieuwe tabel moet er expliciet bij.
-- ============================================================
CREATE ROLE IF NOT EXISTS webshop_rol;
GRANT SELECT, INSERT, UPDATE ON webshoptobiah.faq_vragen TO webshop_rol;
FLUSH PRIVILEGES;

-- Controle
SHOW COLUMNS FROM packages LIKE 'max_personen';
SELECT COUNT(*) AS faq_vragen FROM faq_vragen;
