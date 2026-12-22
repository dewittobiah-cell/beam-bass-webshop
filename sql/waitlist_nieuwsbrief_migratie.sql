-- ============================================================================
-- Migratie: wachtlijst (uitverkocht) + nieuwsbriefinschrijvingen.
-- Fail-open: als de tabellen niet bestaan, werken de functies gewoon door
-- zonder data op te slaan (zie index.php try/catch).
-- ============================================================================

-- Wachtlijst: klanten die verwittigd willen worden zodra een product terug
-- op voorraad is. Per product + e-mailadres één rij (unieke sleutel).
CREATE TABLE IF NOT EXISTS stock_waitlist (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    product_id  INT          NOT NULL,
    email       VARCHAR(255) NOT NULL,
    aangemaakt_op DATETIME   NOT NULL DEFAULT CURRENT_TIMESTAMP,
    notified    TINYINT(1)   NOT NULL DEFAULT 0,
    UNIQUE KEY uq_waitlist_product_email (product_id, email),
    INDEX idx_waitlist_product (product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Nieuwsbrief: e-mailadressen voor periodieke updates (GDPR: bewaar enkel
-- e-mail + timestamp + expliciete toestemming).
CREATE TABLE IF NOT EXISTS newsletter_subscribers (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    email       VARCHAR(255) NOT NULL UNIQUE,
    aangemeld_op DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actief      TINYINT(1)   NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
