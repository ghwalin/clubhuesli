-- Sprint 3: trainings and matches of a team (table team_event). Run once, as DB
-- administrator, on an existing database:
--
--   mysql -u root -p clubhuesli < database/migrate_events.sql
SET NAMES utf8mb4;
USE clubhuesli;

CREATE TABLE IF NOT EXISTS team_event
(
    id                BINARY(16) PRIMARY KEY COMMENT 'UUIDv7',
    team_id           BINARY(16)                  NOT NULL,
    art               ENUM ('training','match')   NOT NULL,
    title             VARCHAR(100) NULL,
    event_date        DATE                        NOT NULL COMMENT 'local date (Europe/Zurich)',
    start_time        TIME                        NOT NULL COMMENT 'local time (Europe/Zurich)',
    end_time          TIME                        NOT NULL COMMENT 'local time (Europe/Zurich)',
    location          VARCHAR(150)                NOT NULL,
    description       TEXT NULL,
    opponent          VARCHAR(100) NULL COMMENT 'matches only',
    home              TINYINT(1) NULL COMMENT 'matches only: 1 home, 0 away',
    max_participants  INT UNSIGNED NULL COMMENT 'NULL = unlimited',
    deadline          DATETIME NULL COMMENT 'local time (Europe/Zurich); registration deadline',
    series_id         BINARY(16) NULL COMMENT 'links the trainings of a weekly series',
    status            ENUM ('geplant','abgesagt') NOT NULL DEFAULT 'geplant',
    created_by        BINARY(16) NULL,
    created_at        TIMESTAMP                   NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        TIMESTAMP                   NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_team_event_team_date (team_id, event_date),
    INDEX idx_team_event_series (series_id),
    CONSTRAINT fk_team_event_team FOREIGN KEY (team_id) REFERENCES club_group (id) ON DELETE RESTRICT,
    CONSTRAINT fk_team_event_creator FOREIGN KEY (created_by) REFERENCES person (id) ON DELETE SET NULL,
    CONSTRAINT chk_team_event_times CHECK (end_time > start_time)
) ENGINE = InnoDB;
