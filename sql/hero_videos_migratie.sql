-- ============================================================
-- Hero-achtergrond op de homepagina: video's én foto's
-- (beheer: dashboard > Foto's > Achtergrond bovenaan de homepagina)
--
-- Wat doet dit script?
-- Maakt de tabel `hero_videos` aan. Elke rij is één video of foto die als
-- achtergrond bovenaan de homepagina getoond wordt. Video's spelen zonder
-- geluid; foto's krijgen een trage zoom en staan `duur_sec` seconden in beeld.
-- Meerdere actieve items wisselen elkaar af in de volgorde van `volgorde`.
-- (De tabelnaam is historisch: ze bevat sinds de kolom `soort` ook foto's.)
--
-- Uitvoeren als root (CREATE-rechten), net als de andere migraties.
-- Het script is idempotent: opnieuw uitvoeren kan geen kwaad.
--
-- Zolang de tabel niet bestaat, toont de homepagina gewoon de foto
-- en toont het dashboard een melding om dit script uit te voeren.
-- ============================================================

CREATE TABLE IF NOT EXISTS hero_videos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    soort ENUM('video','foto') NOT NULL DEFAULT 'video',
    file_path VARCHAR(255) NOT NULL,          -- relatief t.o.v. de webshop-map: uploads/videos/... of uploads/hero/...
    duur_sec TINYINT UNSIGNED NOT NULL DEFAULT 6, -- alleen voor foto's: hoe lang in beeld (bij meerdere items)
    originele_naam VARCHAR(255) DEFAULT NULL, -- bestandsnaam zoals geüpload (alleen ter info in het dashboard)
    grootte_bytes INT UNSIGNED DEFAULT NULL,
    volgorde INT NOT NULL DEFAULT 0,
    actief TINYINT(1) NOT NULL DEFAULT 1,
    verwijderd TINYINT(1) NOT NULL DEFAULT 0, -- soft delete: het dashboard verwijdert nooit rijen
    uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_hero_videos_lijst (verwijderd, actief, volgorde)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Was de tabel al aangemaakt met de eerste versie van dit script (alleen video's)?
-- Dan komen de foto-kolommen er hier bij. MariaDB: IF NOT EXISTS = veilig om te herhalen.
ALTER TABLE hero_videos ADD COLUMN IF NOT EXISTS soort ENUM('video','foto') NOT NULL DEFAULT 'video' AFTER id;
ALTER TABLE hero_videos ADD COLUMN IF NOT EXISTS duur_sec TINYINT UNSIGNED NOT NULL DEFAULT 6 AFTER file_path;

-- ============================================================
-- DATABASE-RECHTEN
-- ============================================================
-- Het dashboard heeft alleen SELECT, INSERT en UPDATE nodig (geen DELETE).
-- Heeft `webshopdb` (en eventueel de personeelsgebruiker) die rechten al op
-- de hele database, dan hoeft er niets te gebeuren. Anders, met de juiste host:
--
-- GRANT SELECT, INSERT, UPDATE ON webshoptobiah.hero_videos TO 'webshopdb'@'<host>';
-- ============================================================

-- Controle
SELECT id, soort, file_path, duur_sec, volgorde, actief, verwijderd, uploaded_at FROM hero_videos ORDER BY volgorde, id;
