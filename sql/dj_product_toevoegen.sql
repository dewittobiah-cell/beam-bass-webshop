-- ============================================================
-- Nieuw product: DJ (incl. DJ-booth)
--
-- Wat doet dit script?
-- 1. Zoekt een geschikt producttype op (liefst het type van de subwoofers,
--    dus "geluid"). Vindt het dat niet, dan wordt het eerste type gebruikt.
-- 2. Maakt het product aan met visual_role 'dj'.
-- 3. Zet 2 stuks in voorraad, want producten zonder voorraad verschijnen
--    niet op de website (HAVING aantal_in_stock > 0).
--
-- Werkt dit product op de visualisatie?
-- Zodra een klant dit product in de lijst op 1 (of meer) zet, verschijnen
-- de DJ én de DJ-booth op het podium. Zonder selectie staat er enkel een
-- subtiele placeholder-omlijning.
--
-- Wil je liever het label "DJ-booth" (aparte rol), gebruik dan 'dj_booth'
-- als visual_role; beide rollen werken in de visualisatie.
-- ============================================================

INSERT INTO products
    (type_id, naam, beschrijving, prijs, favoriet, weergave_volgorde, foto, visual_role, visual_max_display)
SELECT
    t.id,
    'DJ (incl. DJ-booth)',
    'Onze eigen DJ draait live aan de DJ-booth op jouw evenement. Inclusief complete DJ-booth opbouw: mengtafel, controllers, koptelefoon en verlichte gevel. De DJ past de muziek aan op jouw publiek.',
    150.00,
    1,
    90,
    'website-icon.jpg',
    'dj',
    1
FROM product_types t
ORDER BY
    (t.visual_role = 'sub') DESC,
    t.type_volgorde ASC
LIMIT 1;

-- Voorraad aanmaken zodat het product zichtbaar wordt
INSERT INTO product_stock (product_id, aantal)
SELECT id, 2
FROM products
WHERE naam = 'DJ (incl. DJ-booth)'
  AND NOT EXISTS (
    SELECT 1 FROM product_stock s WHERE s.product_id = products.id
);
