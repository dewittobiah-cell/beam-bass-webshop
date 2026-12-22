-- Zet de batterijspeaker (product 11, JBL EON One Compact) terug in de webshop.
-- Uitvoeren in phpMyAdmin op database webshoptobiah. Mag gerust meermaals.

-- 1. Alleen als het product echt uit de tabel weg is: opnieuw aanmaken met het
--    oude id (zo klopt foto 11.jpg), in dezelfde categorie als de 12" (product 4)
INSERT INTO products (id, type_id, naam, prijs, beschrijving, visual_role, foto, favoriet, weergeven)
SELECT 11, p.type_id, 'Batterijspeaker', 30.00,
       'Compacte speaker op batterij, ideaal waar geen stopcontact in de buurt is. Perfect voor recepties, toespraken, ceremonies en akoestische optredens. Model: JBL EON One Compact.',
       'battery_speaker', '', 0, 1
FROM products p
WHERE p.id = 4 AND NOT EXISTS (SELECT 1 FROM products b WHERE b.id = 11);

-- 2. Alleen als er geen voorraad meer geregistreerd staat: 2 stuks
INSERT INTO product_stock (product_id, aantal, reden)
SELECT 11, 2, 'aankoop' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM product_stock s WHERE s.product_id = 11);

-- 3. Verwijderd via het dashboard: terugzetten en tonen
UPDATE products SET verwijderd = 0, weergeven = 1 WHERE id = 11;
