-- Zugang vergessen (Passkey_und_Passwort_verwalten, Szenario 8): Zähler für das Rate-Limit. Run once, as DB
-- administrator, on an existing database:
--
--   mysql -u root -p clubhuesli < database/migrate_recovery.sql
SET NAMES utf8mb4;
USE clubhuesli;

CREATE TABLE IF NOT EXISTS recovery_request
(
    id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    bucket     CHAR(64) NOT NULL COMMENT 'SHA-256 of the IP address or of the account id; never the clear text',
    created_at DATETIME NOT NULL COMMENT 'UTC',
    INDEX idx_recovery_request_bucket (bucket, created_at)
) ENGINE = InnoDB;
