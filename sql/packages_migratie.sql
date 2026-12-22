-- ============================================================
-- Pakketten ("Populaire sets") beheerbaar maken
--
-- Wat doet dit script?
-- 1. Maakt de tabellen `packages` en `package_items` aan:
--    - packages.vaste_prijs: NULL = dagprijs wordt automatisch de som
--      van de gekoppelde producten; ingevuld = vaste pakketdagprijs.
--    - package_items: koppelt producten met een aan het pakket.
-- 2. Migreert de 3 huidige hardcoded sets (Huisfeest, Fuif en
--    Lichtshow) uit index.php naar de database.
--
-- Belangrijk bij de migratie:
-- De oude sets werkten met visual_roles (sub, top, monitor, ...) in
-- plaats van concrete producten. Voor elke rol kiest dit script het
-- product mét die rol met de laagste weergavevolgorde (dan de laagste
-- id). Meerdere producten met dezelfde rol? Controleer daarna in
-- admin/dashboard.php (sectie "Pakketten") of de samenstelling klopt.
-- Verwijderde of onzichtbare producten hebben geen rol en worden
-- overgeslagen; die regel verschijnt dan niet in het pakket.
--
-- Na het uitvoeren verschijnen de actieve pakketten meteen in de
-- sectie "Populaire sets" op index.php en zijn ze beheerbaar via
-- admin/dashboard.php.
-- ============================================================

CREATE TABLE IF NOT EXISTS packages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    naam VARCHAR(150) NOT NULL,
    icoon VARCHAR(20) DEFAULT '🎉',
    beschrijving TEXT,
    vaste_prijs DECIMAL(10,2) DEFAULT NULL,
    volgorde INT DEFAULT 0,
    actief TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS package_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    package_id INT NOT NULL,
    product_id INT NOT NULL,
    aantal INT NOT NULL DEFAULT 1,
    CONSTRAINT fk_package_items_package FOREIGN KEY (package_id)
        REFERENCES packages (id) ON DELETE CASCADE,
    CONSTRAINT fk_package_items_product FOREIGN KEY (product_id)
        REFERENCES products (id) ON DELETE CASCADE,
    KEY idx_package_items_package (package_id),
    KEY idx_package_items_product (product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- MIGRATIE: de 3 huidige hardcoded sets
-- (herhaalbaar: bestaande pakketten en hun inhoud blijven ongemoeid)
-- ------------------------------------------------------------

-- Huisfeest Pakket
INSERT INTO packages (naam, icoon, beschrijving, vaste_prijs, volgorde, actief)
SELECT 'Huisfeest Pakket', '🏠', 'Volledige basis voor een feestje tot ±50 personen.', NULL, 1, 1
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM packages WHERE naam = 'Huisfeest Pakket');

INSERT INTO package_items (package_id, product_id, aantal)
SELECT n.package_id, n.product_id, n.aantal FROM (
SELECT (SELECT id FROM packages WHERE naam = 'Huisfeest Pakket' LIMIT 1) AS package_id,
       (SELECT p.id FROM products p LEFT JOIN product_types t ON t.id = p.type_id
        WHERE COALESCE(p.visual_role, t.visual_role) = 'sub'
        ORDER BY p.weergave_volgorde ASC, p.id ASC LIMIT 1) AS product_id, 1 AS aantal
UNION ALL
SELECT (SELECT id FROM packages WHERE naam = 'Huisfeest Pakket' LIMIT 1),
       (SELECT p.id FROM products p LEFT JOIN product_types t ON t.id = p.type_id
        WHERE COALESCE(p.visual_role, t.visual_role) = 'top'
        ORDER BY p.weergave_volgorde ASC, p.id ASC LIMIT 1), 1
UNION ALL
SELECT (SELECT id FROM packages WHERE naam = 'Huisfeest Pakket' LIMIT 1),
       (SELECT p.id FROM products p LEFT JOIN product_types t ON t.id = p.type_id
        WHERE COALESCE(p.visual_role, t.visual_role) = 'monitor'
        ORDER BY p.weergave_volgorde ASC, p.id ASC LIMIT 1), 1
UNION ALL
SELECT (SELECT id FROM packages WHERE naam = 'Huisfeest Pakket' LIMIT 1),
       (SELECT p.id FROM products p LEFT JOIN product_types t ON t.id = p.type_id
        WHERE COALESCE(p.visual_role, t.visual_role) = 't_stand'
        ORDER BY p.weergave_volgorde ASC, p.id ASC LIMIT 1), 1
UNION ALL
SELECT (SELECT id FROM packages WHERE naam = 'Huisfeest Pakket' LIMIT 1),
       (SELECT p.id FROM products p LEFT JOIN product_types t ON t.id = p.type_id
        WHERE COALESCE(p.visual_role, t.visual_role) = 'moving_head'
        ORDER BY p.weergave_volgorde ASC, p.id ASC LIMIT 1), 2
UNION ALL
SELECT (SELECT id FROM packages WHERE naam = 'Huisfeest Pakket' LIMIT 1),
       (SELECT p.id FROM products p LEFT JOIN product_types t ON t.id = p.type_id
        WHERE COALESCE(p.visual_role, t.visual_role) = 'laser'
        ORDER BY p.weergave_volgorde ASC, p.id ASC LIMIT 1), 1
UNION ALL
SELECT (SELECT id FROM packages WHERE naam = 'Huisfeest Pakket' LIMIT 1),
       (SELECT p.id FROM products p LEFT JOIN product_types t ON t.id = p.type_id
        WHERE COALESCE(p.visual_role, t.visual_role) = 'effect'
        ORDER BY p.weergave_volgorde ASC, p.id ASC LIMIT 1), 1
) n
WHERE n.product_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM package_items b WHERE b.package_id = n.package_id);

-- Fuif Pakket
INSERT INTO packages (naam, icoon, beschrijving, vaste_prijs, volgorde, actief)
SELECT 'Fuif Pakket', '🎉', 'Grote klank en volle lichtshow tot ±150 personen.', NULL, 2, 1
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM packages WHERE naam = 'Fuif Pakket');

INSERT INTO package_items (package_id, product_id, aantal)
SELECT n.package_id, n.product_id, n.aantal FROM (
SELECT (SELECT id FROM packages WHERE naam = 'Fuif Pakket' LIMIT 1) AS package_id,
       (SELECT p.id FROM products p LEFT JOIN product_types t ON t.id = p.type_id
        WHERE COALESCE(p.visual_role, t.visual_role) = 'sub'
        ORDER BY p.weergave_volgorde ASC, p.id ASC LIMIT 1) AS product_id, 2 AS aantal
UNION ALL
SELECT (SELECT id FROM packages WHERE naam = 'Fuif Pakket' LIMIT 1),
       (SELECT p.id FROM products p LEFT JOIN product_types t ON t.id = p.type_id
        WHERE COALESCE(p.visual_role, t.visual_role) = 'top'
        ORDER BY p.weergave_volgorde ASC, p.id ASC LIMIT 1), 2
UNION ALL
SELECT (SELECT id FROM packages WHERE naam = 'Fuif Pakket' LIMIT 1),
       (SELECT p.id FROM products p LEFT JOIN product_types t ON t.id = p.type_id
        WHERE COALESCE(p.visual_role, t.visual_role) = 'monitor'
        ORDER BY p.weergave_volgorde ASC, p.id ASC LIMIT 1), 2
UNION ALL
SELECT (SELECT id FROM packages WHERE naam = 'Fuif Pakket' LIMIT 1),
       (SELECT p.id FROM products p LEFT JOIN product_types t ON t.id = p.type_id
        WHERE COALESCE(p.visual_role, t.visual_role) = 't_stand'
        ORDER BY p.weergave_volgorde ASC, p.id ASC LIMIT 1), 2
UNION ALL
SELECT (SELECT id FROM packages WHERE naam = 'Fuif Pakket' LIMIT 1),
       (SELECT p.id FROM products p LEFT JOIN product_types t ON t.id = p.type_id
        WHERE COALESCE(p.visual_role, t.visual_role) = 'moving_head'
        ORDER BY p.weergave_volgorde ASC, p.id ASC LIMIT 1), 2
UNION ALL
SELECT (SELECT id FROM packages WHERE naam = 'Fuif Pakket' LIMIT 1),
       (SELECT p.id FROM products p LEFT JOIN product_types t ON t.id = p.type_id
        WHERE COALESCE(p.visual_role, t.visual_role) = 'par_light'
        ORDER BY p.weergave_volgorde ASC, p.id ASC LIMIT 1), 2
UNION ALL
SELECT (SELECT id FROM packages WHERE naam = 'Fuif Pakket' LIMIT 1),
       (SELECT p.id FROM products p LEFT JOIN product_types t ON t.id = p.type_id
        WHERE COALESCE(p.visual_role, t.visual_role) = 'washer'
        ORDER BY p.weergave_volgorde ASC, p.id ASC LIMIT 1), 2
UNION ALL
SELECT (SELECT id FROM packages WHERE naam = 'Fuif Pakket' LIMIT 1),
       (SELECT p.id FROM products p LEFT JOIN product_types t ON t.id = p.type_id
        WHERE COALESCE(p.visual_role, t.visual_role) = 'laser'
        ORDER BY p.weergave_volgorde ASC, p.id ASC LIMIT 1), 1
UNION ALL
SELECT (SELECT id FROM packages WHERE naam = 'Fuif Pakket' LIMIT 1),
       (SELECT p.id FROM products p LEFT JOIN product_types t ON t.id = p.type_id
        WHERE COALESCE(p.visual_role, t.visual_role) = 'effect'
        ORDER BY p.weergave_volgorde ASC, p.id ASC LIMIT 1), 2
) n
WHERE n.product_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM package_items b WHERE b.package_id = n.package_id);

-- Lichtshow Pakket
INSERT INTO packages (naam, icoon, beschrijving, vaste_prijs, volgorde, actief)
SELECT 'Lichtshow Pakket', '✨', 'Volledig lichtspektakel om je podiumpunt om te toveren.', NULL, 3, 1
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM packages WHERE naam = 'Lichtshow Pakket');

INSERT INTO package_items (package_id, product_id, aantal)
SELECT n.package_id, n.product_id, n.aantal FROM (
SELECT (SELECT id FROM packages WHERE naam = 'Lichtshow Pakket' LIMIT 1) AS package_id,
       (SELECT p.id FROM products p LEFT JOIN product_types t ON t.id = p.type_id
        WHERE COALESCE(p.visual_role, t.visual_role) = 't_stand'
        ORDER BY p.weergave_volgorde ASC, p.id ASC LIMIT 1) AS product_id, 2 AS aantal
UNION ALL
SELECT (SELECT id FROM packages WHERE naam = 'Lichtshow Pakket' LIMIT 1),
       (SELECT p.id FROM products p LEFT JOIN product_types t ON t.id = p.type_id
        WHERE COALESCE(p.visual_role, t.visual_role) = 'moving_head'
        ORDER BY p.weergave_volgorde ASC, p.id ASC LIMIT 1), 2
UNION ALL
SELECT (SELECT id FROM packages WHERE naam = 'Lichtshow Pakket' LIMIT 1),
       (SELECT p.id FROM products p LEFT JOIN product_types t ON t.id = p.type_id
        WHERE COALESCE(p.visual_role, t.visual_role) = 'washer'
        ORDER BY p.weergave_volgorde ASC, p.id ASC LIMIT 1), 2
UNION ALL
SELECT (SELECT id FROM packages WHERE naam = 'Lichtshow Pakket' LIMIT 1),
       (SELECT p.id FROM products p LEFT JOIN product_types t ON t.id = p.type_id
        WHERE COALESCE(p.visual_role, t.visual_role) = 'par_light'
        ORDER BY p.weergave_volgorde ASC, p.id ASC LIMIT 1), 2
UNION ALL
SELECT (SELECT id FROM packages WHERE naam = 'Lichtshow Pakket' LIMIT 1),
       (SELECT p.id FROM products p LEFT JOIN product_types t ON t.id = p.type_id
        WHERE COALESCE(p.visual_role, t.visual_role) = 'pin_pointer'
        ORDER BY p.weergave_volgorde ASC, p.id ASC LIMIT 1), 1
UNION ALL
SELECT (SELECT id FROM packages WHERE naam = 'Lichtshow Pakket' LIMIT 1),
       (SELECT p.id FROM products p LEFT JOIN product_types t ON t.id = p.type_id
        WHERE COALESCE(p.visual_role, t.visual_role) = 'laser'
        ORDER BY p.weergave_volgorde ASC, p.id ASC LIMIT 1), 1
UNION ALL
SELECT (SELECT id FROM packages WHERE naam = 'Lichtshow Pakket' LIMIT 1),
       (SELECT p.id FROM products p LEFT JOIN product_types t ON t.id = p.type_id
        WHERE COALESCE(p.visual_role, t.visual_role) = 'floor_light'
        ORDER BY p.weergave_volgorde ASC, p.id ASC LIMIT 1), 2
UNION ALL
SELECT (SELECT id FROM packages WHERE naam = 'Lichtshow Pakket' LIMIT 1),
       (SELECT p.id FROM products p LEFT JOIN product_types t ON t.id = p.type_id
        WHERE COALESCE(p.visual_role, t.visual_role) = 'effect'
        ORDER BY p.weergave_volgorde ASC, p.id ASC LIMIT 1), 1
) n
WHERE n.product_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM package_items b WHERE b.package_id = n.package_id);

-- ------------------------------------------------------------
-- Controle: toon de gemigreerde pakketten met inhoud en dagprijs
-- (per pakket: de inhoud en daaronder de verwachte dagprijs)
-- ------------------------------------------------------------
-- 1) De inhoud per pakket
SELECT pk.volgorde, pk.naam AS pakket, pk.icoon, pk.actief,
       p.naam AS product, pi.aantal, p.prijs AS prijs_per_stuk
FROM packages pk
LEFT JOIN package_items pi ON pi.package_id = pk.id
LEFT JOIN products p ON p.id = pi.product_id
ORDER BY pk.volgorde ASC, pk.id ASC, pi.id ASC;

-- 2) De dagprijs per pakket (vergelijk vaste_prijs met de som van de producten)

SELECT pk.id, pk.naam AS pakket, pk.icoon, pk.vaste_prijs AS vaste_dagprijs,
       SUM(p.prijs * pi.aantal) AS berekende_dagprijs
FROM packages pk
LEFT JOIN package_items pi ON pi.package_id = pk.id
LEFT JOIN products p ON p.id = pi.product_id
GROUP BY pk.id, pk.naam, pk.icoon, pk.vaste_prijs, pk.volgorde
ORDER BY pk.volgorde ASC, pk.id ASC;

-- ============================================================
-- DATABASE-RECHTEN
-- ============================================================
-- Er zijn GEEN DELETE-rechten nodig. Het dashboard verwijdert nooit
-- rijen: een product uit een pakket halen zet package_items.aantal op 0,
-- en een pakket verwijderen zet actief = 0 en verwijderd = 1
-- (zie sql/soft_delete_annulatie_migratie.sql). De ON DELETE CASCADE
-- hierboven treedt daardoor in de praktijk nooit meer in werking.
-- ============================================================
