-- Sprint 3: registration and cancellation for trainings and matches (tables
-- participation and absence). Run once, as DB administrator, on an existing
-- database (after migrate_events.sql):
--
--   mysql -u root -p clubhuesli < database/migrate_participation.sql
SET NAMES utf8mb4;
USE clubhuesli;

-- One row per player and event once the player answered; no row means «offen».
CREATE TABLE IF NOT EXISTS participation
(
    event_id     BINARY(16)                                                        NOT NULL,
    person_id    BINARY(16)                                                        NOT NULL,
    status       ENUM ('angemeldet','abgemeldet')                                  NOT NULL,
    reason       ENUM ('krank','verletzt','schule_arbeit','ferien','anderes') NULL COMMENT 'required when abgemeldet',
    comment      VARCHAR(250) NULL,
    short_notice TINYINT(1)                                                        NOT NULL DEFAULT 0 COMMENT 'cancelled after the registration deadline',
    answered_at  DATETIME                                                          NOT NULL COMMENT 'UTC',
    changed_by   BINARY(16) NULL COMMENT 'person that answered (the player itself)',
    PRIMARY KEY (event_id, person_id),
    INDEX idx_participation_person (person_id),
    CONSTRAINT fk_participation_event FOREIGN KEY (event_id) REFERENCES team_event (id) ON DELETE CASCADE,
    CONSTRAINT fk_participation_person FOREIGN KEY (person_id) REFERENCES person (id) ON DELETE CASCADE,
    CONSTRAINT fk_participation_changed_by FOREIGN KEY (changed_by) REFERENCES person (id) ON DELETE SET NULL
) ENGINE = InnoDB;

-- Absence for a period: applies to existing events and to events created later.
CREATE TABLE IF NOT EXISTS absence
(
    id        BINARY(16) PRIMARY KEY COMMENT 'UUIDv7',
    person_id BINARY(16)                                                        NOT NULL,
    date_from DATE                                                              NOT NULL,
    date_to   DATE                                                              NOT NULL,
    reason    ENUM ('krank','verletzt','schule_arbeit','ferien','anderes')      NOT NULL,
    comment   VARCHAR(250) NULL,
    INDEX idx_absence_person (person_id, date_from, date_to),
    CONSTRAINT fk_absence_person FOREIGN KEY (person_id) REFERENCES person (id) ON DELETE CASCADE,
    CONSTRAINT chk_absence_dates CHECK (date_to >= date_from)
) ENGINE = InnoDB;
