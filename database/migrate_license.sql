-- Lizenz-Story (Geschaeftsstelle_ueber_neue_Person_informieren): licence of a player and the queue of the
-- mails to the office. Run once, as DB administrator, on an existing database:
--
--   mysql -u root -p clubhuesli < database/migrate_license.sql
SET NAMES utf8mb4;
USE clubhuesli;

ALTER TABLE team_member
    ADD COLUMN lizenz ENUM ('neue_lizenz','transfer','doppelte_spielberechtigung','keine_lizenz') NULL AFTER photo_consent,
    ADD COLUMN lizenz_erfasst_von BINARY(16) NULL AFTER lizenz,
    ADD COLUMN lizenz_erfasst_am DATETIME NULL AFTER lizenz_erfasst_von,
    ADD COLUMN lizenz_beantragt_am DATETIME NULL AFTER lizenz_erfasst_am,
    ADD COLUMN lizenz_bearbeitet_von BINARY(16) NULL AFTER lizenz_beantragt_am;


-- ---------------------------------------------------------------------------
-- Mails to the office about newly captured persons (sent once, retried by bin/notify.php)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS person_notification
(
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    person_id  BINARY(16)  NOT NULL,
    kind       VARCHAR(30) NOT NULL,
    created_by BINARY(16)  NOT NULL,
    created_at TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP,
    sent_at    DATETIME NULL,
    attempts   INT UNSIGNED NOT NULL DEFAULT 0,
    last_error VARCHAR(250) NULL,
    UNIQUE KEY uq_person_notification (person_id, kind),
    CONSTRAINT fk_person_notification_person FOREIGN KEY (person_id) REFERENCES person (id) ON DELETE CASCADE
) ENGINE = InnoDB;
