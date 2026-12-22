-- Verzorgde productteksten, categorie "Effecten" en onderschriften bij evenementfoto's.
-- Eén keer uitvoeren als root (bv. in phpMyAdmin); opnieuw uitvoeren kan geen kwaad,
-- maar zet de productteksten hieronder dan terug.
USE webshoptobiah;

-- 1. Onderschrift per evenementfoto (invullen via dashboard > Foto's)
ALTER TABLE events_photos ADD COLUMN IF NOT EXISTS omschrijving VARCHAR(150) NULL DEFAULT NULL;

-- 2. Categorienaam in het Nederlands
UPDATE product_types SET type_naam = 'Effecten' WHERE type_naam = 'Effects';

-- 3. Productnamen en -beschrijvingen
UPDATE products SET naam = 'Kleine speaker 12"',
    beschrijving = 'Actieve 12 inch speaker met een helder en krachtig geluid. Geschikt voor muziek én spraak, los te gebruiken of samen met een subwoofer. Model: dB Technologies Opera 12.'
WHERE id = 4;

UPDATE products SET naam = 'Batterijspeaker',
    beschrijving = 'Compacte speaker op batterij, ideaal waar geen stopcontact in de buurt is. Perfect voor recepties, toespraken, ceremonies en akoestische optredens. Model: JBL EON One Compact.'
WHERE id = 11;

UPDATE products SET naam = 'Subwoofer 18"',
    beschrijving = 'Actieve 18 inch subwoofer voor diepe, voelbare bassen op de dansvloer. Combineer hem met onze speakers voor een vol geluid. Model: dB Technologies Sub 618.'
WHERE id = 5;

UPDATE products SET naam = 'Draadloze microfoon',
    beschrijving = 'Professionele draadloze handmicrofoon met ontvanger, voor toespraken, presentaties en zang. Model: Sennheiser EW-DX 835-S.'
WHERE id = 13;

UPDATE products SET naam = 'DJ (incl. DJ-booth)',
    beschrijving = 'Onze eigen DJ draait live op jouw evenement en stemt de muziek af op je publiek. Inclusief volledige DJ-booth met mengtafel, controllers en koptelefoon.'
WHERE id = 16;

UPDATE products SET naam = 'LED-bar',
    beschrijving = 'Langwerpige LED-lichtbalk die een muur, podium of dansvloer over de volle breedte in kleur zet. Model: Varytec Blitz Bar 240.'
WHERE id = 14;

UPDATE products SET naam = 'Lichtbar',
    beschrijving = 'Complete lichtset op één statief, met verschillende lichteffecten samen. In één keer sfeer op de dansvloer. Model: Chauvet DJ GigBAR 2.'
WHERE id = 8;

UPDATE products SET naam = 'Verticale rookmachine',
    beschrijving = 'Spuit een rookzuil recht omhoog: een opvallend effect bij een openingsdans of het hoogtepunt van je feest. Model: DJ Power DF-V6C.'
WHERE id = 2;

UPDATE products SET naam = 'Horizontale rookmachine',
    beschrijving = 'Klassieke rookmachine die rook over de dansvloer verspreidt en je lichtstralen zichtbaar maakt. Model: Stairville AF-250.'
WHERE id = 19;

-- Controle
SELECT id, naam, beschrijving FROM products WHERE id IN (2, 4, 5, 8, 11, 13, 14, 16, 19);
