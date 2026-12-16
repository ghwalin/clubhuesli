-- Sprint 4: helper assignments (tables helper_*) and the role helper_coordinator.
-- Run once, as DB administrator, on an existing database (after migrate_invitation.sql
-- and migrate_events.sql, which create person_role with the role coach and team_event):
--
--   mysql -u root -p clubhuesli < database/migrate_helpers.sql
SET NAMES utf8mb4;
USE clubhuesli;

ALTER TABLE person_role MODIFY role ENUM ('admin','office','coach','helper_coordinator') NOT NULL;

-- ---------------------------------------------------------------------------
-- Helper assignments (sprint 4). Templates: assignment type (Einsatzart) and
-- event type (Anlassart); an event (Anlass) has shifts and copied assignments.
-- Times are local (Europe/Zurich), like team_event; timestamps of the
-- application (signed_up_at, sent_at, changed_at) are UTC.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS helper_assignment_type
(
    id                   BINARY(16) PRIMARY KEY COMMENT 'UUIDv7',
    label                VARCHAR(100)               NOT NULL UNIQUE,
    start_offset_minutes INT                        NOT NULL COMMENT 'against the start of the shift; negative = before',
    duration_hours       DECIMAL(4, 1)              NOT NULL COMMENT 'hours, greater than 0, one decimal',
    description          VARCHAR(500) NULL COMMENT 'plain text',
    info_url             VARCHAR(255) NULL,
    minimum_age          TINYINT UNSIGNED NULL COMMENT '6..99; only a warning, no block',
    status               ENUM ('aktiv','inaktiv')   NOT NULL DEFAULT 'aktiv',
    created_at           TIMESTAMP                  NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at           TIMESTAMP                  NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT chk_helper_type_duration CHECK (duration_hours > 0)
) ENGINE = InnoDB;

-- Groups as a requirement: one of them is enough (OR); none = everybody may.
CREATE TABLE IF NOT EXISTS helper_assignment_type_group
(
    assignment_type_id BINARY(16) NOT NULL,
    group_id           BINARY(16) NOT NULL,
    PRIMARY KEY (assignment_type_id, group_id),
    CONSTRAINT fk_helper_type_group_type FOREIGN KEY (assignment_type_id) REFERENCES helper_assignment_type (id) ON DELETE CASCADE,
    CONSTRAINT fk_helper_type_group_group FOREIGN KEY (group_id) REFERENCES club_group (id) ON DELETE RESTRICT
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS helper_event_type
(
    id         BINARY(16) PRIMARY KEY COMMENT 'UUIDv7',
    label      VARCHAR(100)             NOT NULL UNIQUE,
    status     ENUM ('aktiv','inaktiv') NOT NULL DEFAULT 'aktiv',
    created_at TIMESTAMP                NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP                NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE = InnoDB;

-- quantity = target staffing; there is no separate minimum.
CREATE TABLE IF NOT EXISTS helper_event_type_position
(
    event_type_id      BINARY(16)       NOT NULL,
    assignment_type_id BINARY(16)       NOT NULL,
    quantity           SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (event_type_id, assignment_type_id),
    CONSTRAINT fk_helper_position_event_type FOREIGN KEY (event_type_id) REFERENCES helper_event_type (id) ON DELETE CASCADE,
    CONSTRAINT fk_helper_position_type FOREIGN KEY (assignment_type_id) REFERENCES helper_assignment_type (id) ON DELETE RESTRICT,
    CONSTRAINT chk_helper_position_quantity CHECK (quantity >= 1)
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS helper_event
(
    id               BINARY(16) PRIMARY KEY COMMENT 'UUIDv7',
    label            VARCHAR(150)             NOT NULL,
    event_type_id    BINARY(16)               NOT NULL COMMENT 'template; not changeable after the assignments were generated',
    event_date       DATE                     NOT NULL COMMENT 'local date (Europe/Zurich)',
    start_time       TIME                     NOT NULL COMMENT 'local time',
    end_time         TIME                     NOT NULL COMMENT 'local time',
    shift_count      SMALLINT UNSIGNED        NOT NULL DEFAULT 1,
    season_id        INT UNSIGNED NULL COMMENT 'derived from the date; NULL when the date is in no season',
    location         VARCHAR(150) NULL,
    remark           TEXT NULL,
    status           ENUM ('aktiv','abgesagt') NOT NULL DEFAULT 'aktiv',
    reminder_days    SMALLINT UNSIGNED NULL COMMENT 'NULL = system default (7)',
    reminder_sent_at DATETIME NULL COMMENT 'UTC; reminder to the coordinator, at most once',
    created_by       BINARY(16) NULL,
    created_at       TIMESTAMP                NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP                NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_helper_event_date (event_date, status),
    INDEX idx_helper_event_season (season_id),
    CONSTRAINT fk_helper_event_type FOREIGN KEY (event_type_id) REFERENCES helper_event_type (id) ON DELETE RESTRICT,
    CONSTRAINT fk_helper_event_season FOREIGN KEY (season_id) REFERENCES season (id) ON DELETE RESTRICT,
    CONSTRAINT fk_helper_event_created_by FOREIGN KEY (created_by) REFERENCES person (id) ON DELETE SET NULL,
    CONSTRAINT chk_helper_event_times CHECK (end_time > start_time)
) ENGINE = InnoDB;

-- Games of the team plan linked to a helper event; a game belongs to at most one event.
CREATE TABLE IF NOT EXISTS helper_event_game
(
    event_id      BINARY(16) NOT NULL,
    team_event_id BINARY(16) NOT NULL,
    seen_date     DATE        NULL COMMENT 'date of the match when the coordinator last saw it',
    seen_start    TIME        NULL COMMENT 'start of the match when the coordinator last saw it',
    seen_status   VARCHAR(20) NULL COMMENT 'status of the match when the coordinator last saw it',
    PRIMARY KEY (event_id, team_event_id),
    UNIQUE KEY uq_helper_event_game (team_event_id),
    CONSTRAINT fk_helper_event_game_event FOREIGN KEY (event_id) REFERENCES helper_event (id) ON DELETE CASCADE,
    CONSTRAINT fk_helper_event_game_game FOREIGN KEY (team_event_id) REFERENCES team_event (id) ON DELETE CASCADE
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS helper_shift
(
    id         BINARY(16) PRIMARY KEY COMMENT 'UUIDv7',
    event_id   BINARY(16)        NOT NULL,
    number     SMALLINT UNSIGNED NOT NULL,
    start_time TIME              NOT NULL COMMENT 'local time; inside the times of the event',
    end_time   TIME              NOT NULL COMMENT 'local time',
    UNIQUE KEY uq_helper_shift (event_id, number),
    CONSTRAINT fk_helper_shift_event FOREIGN KEY (event_id) REFERENCES helper_event (id) ON DELETE CASCADE,
    CONSTRAINT chk_helper_shift_times CHECK (end_time > start_time)
) ENGINE = InnoDB;

-- One place in a shift: a copy of the assignment type at the time of the generation.
CREATE TABLE IF NOT EXISTS helper_assignment
(
    id                  BINARY(16) PRIMARY KEY COMMENT 'UUIDv7',
    shift_id            BINARY(16)   NOT NULL,
    assignment_type_id  BINARY(16) NULL COMMENT 'origin only',
    label               VARCHAR(100) NOT NULL,
    start_at            DATETIME     NOT NULL COMMENT 'local time; shift start + offset, may be overridden',
    end_at              DATETIME     NOT NULL COMMENT 'local time; start + duration, may be overridden',
    description         VARCHAR(500) NULL,
    info_url            VARCHAR(255) NULL,
    minimum_age         TINYINT UNSIGNED NULL,
    helper_id           BINARY(16) NULL COMMENT 'NULL = open',
    credited_person_id  BINARY(16) NULL COMMENT 'player who gets the credit; NULL = no credit',
    substitute_name     VARCHAR(100) NULL,
    substitute_phone    VARCHAR(30) NULL,
    age_confirmed       TINYINT(1)   NOT NULL DEFAULT 0,
    substitute_confirmed TINYINT(1)  NOT NULL DEFAULT 0,
    status              ENUM ('offen','angemeldet','geleistet','nicht_erschienen') NOT NULL DEFAULT 'offen',
    remark              VARCHAR(500) NULL,
    signed_up_at        DATETIME NULL COMMENT 'UTC',
    INDEX idx_helper_assignment_shift (shift_id),
    INDEX idx_helper_assignment_helper (helper_id, start_at),
    INDEX idx_helper_assignment_credit (credited_person_id, status),
    INDEX idx_helper_assignment_status (status, end_at),
    CONSTRAINT fk_helper_assignment_shift FOREIGN KEY (shift_id) REFERENCES helper_shift (id) ON DELETE CASCADE,
    CONSTRAINT fk_helper_assignment_type FOREIGN KEY (assignment_type_id) REFERENCES helper_assignment_type (id) ON DELETE SET NULL,
    CONSTRAINT fk_helper_assignment_helper FOREIGN KEY (helper_id) REFERENCES person (id) ON DELETE SET NULL,
    CONSTRAINT fk_helper_assignment_credit FOREIGN KEY (credited_person_id) REFERENCES person (id) ON DELETE SET NULL
) ENGINE = InnoDB;

-- Copy of the group requirement (one of them is enough).
CREATE TABLE IF NOT EXISTS helper_assignment_group
(
    assignment_id BINARY(16) NOT NULL,
    group_id      BINARY(16) NOT NULL,
    PRIMARY KEY (assignment_id, group_id),
    CONSTRAINT fk_helper_assignment_group_assignment FOREIGN KEY (assignment_id) REFERENCES helper_assignment (id) ON DELETE CASCADE,
    CONSTRAINT fk_helper_assignment_group_group FOREIGN KEY (group_id) REFERENCES club_group (id) ON DELETE RESTRICT
) ENGINE = InnoDB;

-- Changes of the credit, the status or the helper after the event.
CREATE TABLE IF NOT EXISTS helper_assignment_log
(
    id            BINARY(16) PRIMARY KEY COMMENT 'UUIDv7',
    assignment_id BINARY(16)  NOT NULL,
    field         VARCHAR(30) NOT NULL COMMENT 'gutschrift, status, helfer',
    old_value     VARCHAR(100) NULL,
    new_value     VARCHAR(100) NULL,
    changed_by    BINARY(16) NULL,
    changed_at    DATETIME    NOT NULL COMMENT 'UTC',
    INDEX idx_helper_assignment_log (assignment_id, changed_at),
    CONSTRAINT fk_helper_log_assignment FOREIGN KEY (assignment_id) REFERENCES helper_assignment (id) ON DELETE CASCADE,
    CONSTRAINT fk_helper_log_person FOREIGN KEY (changed_by) REFERENCES person (id) ON DELETE SET NULL
) ENGINE = InnoDB;

-- Mandatory assignments: per season and team; override per player (0 = exempt).
CREATE TABLE IF NOT EXISTS helper_quota
(
    season_id            INT UNSIGNED      NOT NULL,
    group_id             BINARY(16)        NOT NULL COMMENT 'group of the type team',
    required_assignments SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (season_id, group_id),
    CONSTRAINT fk_helper_quota_season FOREIGN KEY (season_id) REFERENCES season (id) ON DELETE RESTRICT,
    CONSTRAINT fk_helper_quota_group FOREIGN KEY (group_id) REFERENCES club_group (id) ON DELETE RESTRICT
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS helper_quota_override
(
    season_id            INT UNSIGNED      NOT NULL,
    person_id            BINARY(16)        NOT NULL COMMENT 'player',
    required_assignments SMALLINT UNSIGNED NOT NULL COMMENT '0 = exempt, a value and not a missing row',
    reason               VARCHAR(200) NULL,
    PRIMARY KEY (season_id, person_id),
    CONSTRAINT fk_helper_override_season FOREIGN KEY (season_id) REFERENCES season (id) ON DELETE RESTRICT,
    CONSTRAINT fk_helper_override_person FOREIGN KEY (person_id) REFERENCES person (id) ON DELETE CASCADE
) ENGINE = InnoDB;

-- Callouts (Ausschreibungen): protocol of the mail with the open assignments of an event.
CREATE TABLE IF NOT EXISTS helper_callout
(
    id                    BINARY(16) PRIMARY KEY COMMENT 'UUIDv7',
    event_id              BINARY(16)        NOT NULL,
    include_satisfied     TINYINT(1)        NOT NULL DEFAULT 0 COMMENT 'also players with enough assignments',
    include_coaches       TINYINT(1)        NOT NULL DEFAULT 0 COMMENT 'also the coaches',
    include_others        TINYINT(1)        NOT NULL DEFAULT 0 COMMENT 'also other persons with assignments this season',
    include_conflicts     TINYINT(1)        NOT NULL DEFAULT 0,
    override_min_interval TINYINT(1)        NOT NULL DEFAULT 0,
    message               TEXT NULL,
    sent_at               DATETIME          NOT NULL COMMENT 'UTC',
    sent_by               BINARY(16) NULL,
    recipient_count       INT UNSIGNED      NOT NULL DEFAULT 0,
    INDEX idx_helper_callout_event (event_id, sent_at),
    CONSTRAINT fk_helper_callout_event FOREIGN KEY (event_id) REFERENCES helper_event (id) ON DELETE CASCADE,
    CONSTRAINT fk_helper_callout_sent_by FOREIGN KEY (sent_by) REFERENCES person (id) ON DELETE SET NULL
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS helper_callout_recipient
(
    callout_id       BINARY(16)   NOT NULL,
    person_id        BINARY(16)   NOT NULL,
    email            VARCHAR(255) NULL,
    excluded         TINYINT(1)   NOT NULL DEFAULT 0,
    exclusion_reason VARCHAR(100) NULL COMMENT 'conflict, minimum interval, not reachable, ...',
    PRIMARY KEY (callout_id, person_id),
    INDEX idx_helper_callout_person (person_id),
    CONSTRAINT fk_helper_recipient_callout FOREIGN KEY (callout_id) REFERENCES helper_callout (id) ON DELETE CASCADE,
    CONSTRAINT fk_helper_recipient_person FOREIGN KEY (person_id) REFERENCES person (id) ON DELETE CASCADE
) ENGINE = InnoDB;

-- Outgoing mails (callouts); bin/send_mails.php sends them in packages (config `mail_batch_size`)
CREATE TABLE IF NOT EXISTS mail_queue
(
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    callout_id BINARY(16) NULL,
    recipient  VARCHAR(255) NOT NULL,
    subject    VARCHAR(255) NOT NULL,
    body       TEXT         NOT NULL,
    status     VARCHAR(10)  NOT NULL DEFAULT 'pending' COMMENT 'pending, sent, failed',
    attempts   INT UNSIGNED NOT NULL DEFAULT 0,
    last_error VARCHAR(250) NULL,
    created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    sent_at    DATETIME NULL,
    INDEX idx_mail_queue_pending (status, id),
    INDEX idx_mail_queue_callout (callout_id),
    CONSTRAINT fk_mail_queue_callout FOREIGN KEY (callout_id) REFERENCES helper_callout (id) ON DELETE CASCADE
) ENGINE = InnoDB;
