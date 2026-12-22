-- ============================================================
-- Alle bestellingen (en dus alle facturen) wissen
-- ============================================================
-- Facturen worden live opgebouwd uit orders + order_items, dus
-- deze twee tabellen leegmaken verwijdert ook alle facturen.
--
-- UITVOEREN ALS ROOT (webshopdb heeft geen DELETE op orders).
-- Eerst worden volledige kopieën gemaakt in backup-tabellen,
-- daarna worden de tabellen leeggemaakt en de nummering
-- (en dus de factuurnummers) opnieuw op 1 gezet.
--
-- Terugzetten (als het toch nodig is):
-- (vervang <tijd> door het tijdstip in de naam van de backup-tabellen)
--   INSERT INTO orders      SELECT * FROM orders_backup_<tijd>;
--   INSERT INTO order_items SELECT * FROM order_items_backup_<tijd>;
-- Backup-tabellen later opruimen:
--   DROP TABLE orders_backup_<tijd>, order_items_backup_<tijd>;
-- ============================================================

USE webshoptobiah;

-- 1. Backup (elke uitvoering maakt nieuwe tabellen, met het tijdstip in de naam)
SET @tijd = DATE_FORMAT(NOW(), '%Y%m%d_%H%i%s');
EXECUTE IMMEDIATE CONCAT('CREATE TABLE orders_backup_', @tijd, ' AS SELECT * FROM orders');
EXECUTE IMMEDIATE CONCAT('CREATE TABLE order_items_backup_', @tijd, ' AS SELECT * FROM order_items');

-- Controle: de aantallen moeten gelijk zijn vóór je verdergaat
EXECUTE IMMEDIATE CONCAT('SELECT
  (SELECT COUNT(*) FROM orders)                          AS orders_nu,
  (SELECT COUNT(*) FROM orders_backup_', @tijd, ')       AS orders_backup,
  (SELECT COUNT(*) FROM order_items)                     AS items_nu,
  (SELECT COUNT(*) FROM order_items_backup_', @tijd, ')  AS items_backup');

-- 2. Wissen (eerst de regels, dan de bestellingen)
START TRANSACTION;
DELETE FROM order_items;
DELETE FROM orders;
COMMIT;

-- 3. Nummering opnieuw starten (factuurnummers beginnen weer bij 1)
ALTER TABLE order_items AUTO_INCREMENT = 1;
ALTER TABLE orders      AUTO_INCREMENT = 1;

-- Controle: beide moeten 0 zijn
SELECT
  (SELECT COUNT(*) FROM orders)      AS orders_over,
  (SELECT COUNT(*) FROM order_items) AS items_over;
