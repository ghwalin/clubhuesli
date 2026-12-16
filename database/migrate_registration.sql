-- Helfer selbst registrieren (Helfer_selbst_registrieren): Registrierungen, die auf die Bestätigung der E-Mail-Adresse
-- warten, und Kennzeichnung der selbst registrierten Personen. Run once, as DB administrator, on an existing database:
--
--   mysql -u root -p clubhuesli < database/migrate_registration.sql
SET NAMES utf8mb4;
USE clubhuesli;

CREATE TABLE IF NOT EXISTS registration
(
    id          BINARY(16) PRIMARY KEY COMMENT 'UUIDv7',
    token_hash  CHAR(64)     NOT NULL COMMENT 'SHA-256 of the token; the token itself is never stored',
    first_name  VARCHAR(50)  NOT NULL,
    last_name   VARCHAR(50)  NOT NULL,
    email       VARCHAR(190) NOT NULL,
    phone       VARCHAR(40)  NOT NULL,
    valid_until DATETIME     NOT NULL COMMENT 'UTC; creation + 48 hours',
    created_at  DATETIME     NOT NULL COMMENT 'UTC',
    used_at     DATETIME NULL COMMENT 'UTC; set when the e-mail address was confirmed',
    person_id   BINARY(16) NULL COMMENT 'the person that was created; marks it as self-registered',
    UNIQUE KEY uq_registration_hash (token_hash),
    INDEX idx_registration_email (email),
    INDEX idx_registration_person (person_id),
    CONSTRAINT fk_registration_person FOREIGN KEY (person_id) REFERENCES person (id) ON DELETE SET NULL
) ENGINE = InnoDB;
