-- ============================================================================
-- Migratie: tabel voor DB-rate-limiting (login, wachtwoord-reset, reviews).
-- Wordt gebruikt door bb_rate_limit() / bb_rate_limit_reset() in config.php.
-- Fail-open: als de tabel niet bestaat, werkt de site gewoon door zonder limiet.
-- Werkt zonder DELETE-rechten: één rij per sleutel die met
-- INSERT ... ON DUPLICATE KEY UPDATE opgehoogd of teruggezet wordt.
-- ============================================================================
CREATE TABLE IF NOT EXISTS bb_rate_limit (
    sleutel      VARCHAR(191) NOT NULL PRIMARY KEY,
    teller       INT          NOT NULL DEFAULT 1,
    venster_start DATETIME    NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
