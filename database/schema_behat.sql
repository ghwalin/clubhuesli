-- Clubadmin schema, sprint 1 (MariaDB, utf8mb4)
-- Scope: persons (natural / team member / legal), addresses, guardianships,
--        seasons, groups with their hierarchy and group memberships
--        (accounts: columns of `person` and the table `person_role`).
-- Inheritance is mapped table-per-type: the common table `person` holds the
-- attributes of AbstractPerson, the specialised tables share its primary key.
-- Primary keys of persons and groups are UUIDv7 values stored as BINARY(16).
-- The application generates them (src/Uuid.php); seasons and memberships keep
-- their auto-increment integer keys. Every person can be a user: the account
-- (password, Microsoft id) lives in the columns of `person`, the roles in `person_role`
-- (a person may have several roles; a password or Microsoft link makes the account, a role is not needed).
-- Run this with an administrative connection, after database/bootstrap.sql:
--
--   mysql -u root -p < database/schema_behat.sql
--
-- This script DROPS all tables of the test schema and creates them again.
--
-- The application's database user has only SELECT/INSERT/UPDATE/DELETE, so it
-- cannot create these tables itself.
SET NAMES utf8mb4;
USE clubhuesli_behat;

-- Start from scratch: drop every table (children before parents).
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS absence;
DROP TABLE IF EXISTS participation;
DROP TABLE IF EXISTS team_event;
DROP TABLE IF EXISTS membership;
DROP TABLE IF EXISTS group_hierarchy;
DROP TABLE IF EXISTS club_group;
DROP TABLE IF EXISTS season;
DROP TABLE IF EXISTS guardianship;
DROP TABLE IF EXISTS legal_person;
DROP TABLE IF EXISTS person_notification;
DROP TABLE IF EXISTS team_member;
DROP TABLE IF EXISTS natural_person;
DROP TABLE IF EXISTS passkey;
DROP TABLE IF EXISTS account_token;
DROP TABLE IF EXISTS person_role;
DROP TABLE IF EXISTS person;
SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------------
-- AbstractPerson
-- ---------------------------------------------------------------------------
CREATE TABLE person
(
    id               BINARY(16) PRIMARY KEY COMMENT 'UUIDv7',
    person_type      ENUM ('NATURAL','LEGAL')                                      NOT NULL,
    person_number    VARCHAR(20) NULL COMMENT 'matched with the accounting later; optional, unique when set',
    email            VARCHAR(190) NULL COMMENT 'not unique: families share an address',
    contact_email    VARCHAR(190) NULL COMMENT 'optional separate address for group mails; not used for the login',
    phone            VARCHAR(40) NULL,
    street           VARCHAR(150) NULL,
    house_number     VARCHAR(20) NULL,
    address_addition VARCHAR(100) NULL,
    zip              VARCHAR(10) NULL,
    city             VARCHAR(100) NULL,
    country          CHAR(2)                                   NOT NULL DEFAULT 'CH',
    note             TEXT NULL,
    password_hash    VARCHAR(255) NULL COMMENT 'NULL = no password login (e.g. Microsoft only)',
    active           TINYINT(1)                                NOT NULL DEFAULT 1 COMMENT 'account active; only relevant when the person has a password or Microsoft link',
    external_id      VARCHAR(64) NULL COMMENT 'object id (oid) of the Microsoft account, set on the first Microsoft login',
    credentials_changed_at BIGINT UNSIGNED NULL COMMENT 'ms since 1970 of the last change of password or passkeys; older sessions are ended',
    failed_attempts  TINYINT UNSIGNED                          NOT NULL DEFAULT 0 COMMENT 'failed password logins in a row',
    locked_until     BIGINT UNSIGNED NULL COMMENT 'seconds since 1970: the password login is locked until then',
    lockout_level    TINYINT UNSIGNED                          NOT NULL DEFAULT 0 COMMENT 'number of locks so far; sets the next waiting time (5 min * 2^level, max 24 h)',
    privileged_since BIGINT UNSIGNED NULL COMMENT 'seconds since 1970: since when the person has the role admin or office (grace period for the password login)',
    created_at       TIMESTAMP                                 NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP                                 NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_person_number (person_number),
    UNIQUE KEY uq_person_external_id (external_id),
    INDEX idx_person_email (email),
    INDEX idx_person_type (person_type)
) ENGINE = InnoDB;

-- ---------------------------------------------------------------------------
-- Roles of a person (accounts): several roles per person are possible
-- ---------------------------------------------------------------------------
CREATE TABLE person_role
(
    person_id BINARY(16)              NOT NULL,
    role      ENUM ('admin','office','coach') NOT NULL,
    PRIMARY KEY (person_id, role),
    CONSTRAINT fk_person_role_person FOREIGN KEY (person_id) REFERENCES person (id) ON DELETE CASCADE
) ENGINE = InnoDB COMMENT 'roles of a person (several possible); not needed for the basic access';

-- ---------------------------------------------------------------------------
-- Tokens of an account: invitation link (48 hours), later also «Zugang vergessen»
-- ---------------------------------------------------------------------------
CREATE TABLE account_token
(
    id           BINARY(16) PRIMARY KEY COMMENT 'UUIDv7',
    person_id    BINARY(16)                        NOT NULL COMMENT 'invited person',
    zweck        ENUM ('einladung','zuruecksetzen') NOT NULL,
    token_hash   CHAR(64)                          NOT NULL COMMENT 'SHA-256 of the token; the token itself is never stored',
    gueltig_bis  DATETIME                          NOT NULL COMMENT 'UTC; invitation: creation + 48 hours',
    erstellt_am  DATETIME                          NOT NULL COMMENT 'UTC',
    erstellt_von BINARY(16) NULL COMMENT 'person that triggered it (admin, office or coach)',
    verwendet_am DATETIME NULL COMMENT 'UTC; set when redeemed, the token is then used up',
    UNIQUE KEY uq_account_token_hash (token_hash),
    INDEX idx_account_token_person (person_id, zweck),
    CONSTRAINT fk_account_token_person FOREIGN KEY (person_id) REFERENCES person (id) ON DELETE CASCADE,
    CONSTRAINT fk_account_token_creator FOREIGN KEY (erstellt_von) REFERENCES person (id) ON DELETE SET NULL
) ENGINE = InnoDB;

-- ---------------------------------------------------------------------------
-- Passkeys (WebAuthn) of a person
-- ---------------------------------------------------------------------------
CREATE TABLE passkey
(
    id            BINARY(16) PRIMARY KEY COMMENT 'UUIDv7',
    person_id     BINARY(16)       NOT NULL,
    credential_id VARBINARY(1023)  NOT NULL COMMENT 'WebAuthn credential id',
    public_key    TEXT             NOT NULL COMMENT 'public key in PEM format',
    sign_count    INT UNSIGNED     NOT NULL DEFAULT 0,
    label         VARCHAR(50) NULL COMMENT 'e.g. iPhone von Anna',
    created_at    TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_used_at  TIMESTAMP NULL,
    UNIQUE KEY uq_passkey_credential (credential_id),
    INDEX idx_passkey_person (person_id),
    CONSTRAINT fk_passkey_person FOREIGN KEY (person_id) REFERENCES person (id) ON DELETE CASCADE
) ENGINE = InnoDB;

-- ---------------------------------------------------------------------------
-- NaturalPerson (1:0..1 with person)
-- ---------------------------------------------------------------------------
CREATE TABLE natural_person
(
    person_id  BINARY(16) PRIMARY KEY,
    first_name VARCHAR(50) NOT NULL,
    last_name  VARCHAR(50) NOT NULL,
    birth_date DATE NULL COMMENT 'mandatory for team members and helpers',
    INDEX idx_natural_person_name (last_name, first_name),
    CONSTRAINT fk_natural_person_person FOREIGN KEY (person_id) REFERENCES person (id) ON DELETE CASCADE
) ENGINE = InnoDB;

-- ---------------------------------------------------------------------------
-- TeamMember (1:0..1 with natural_person)
-- ---------------------------------------------------------------------------
CREATE TABLE team_member
(
    person_id     BINARY(16) PRIMARY KEY,
    ahv_number    VARCHAR(16) NULL COMMENT 'format 756.XXXX.XXXX.XX',
    js_number     VARCHAR(30) NULL,
    photo_consent TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'minors only, default no',
    lizenz        ENUM ('neue_lizenz','transfer','doppelte_spielberechtigung','keine_lizenz') NULL COMMENT 'licence of a player; NULL = nicht angegeben',
    lizenz_erfasst_von BINARY(16) NULL COMMENT 'person who stated the licence when capturing',
    lizenz_erfasst_am  DATETIME NULL,
    lizenz_beantragt_am DATETIME NULL COMMENT 'set when the office marked the application as done; NULL = open',
    lizenz_bearbeitet_von BINARY(16) NULL COMMENT 'person who marked it as done',
    CONSTRAINT fk_team_member_natural_person FOREIGN KEY (person_id) REFERENCES natural_person (person_id) ON DELETE CASCADE
) ENGINE = InnoDB;

-- ---------------------------------------------------------------------------
-- LegalPerson (1:0..1 with person)
-- ---------------------------------------------------------------------------
CREATE TABLE legal_person
(
    person_id          BINARY(16) PRIMARY KEY,
    name               VARCHAR(200) NOT NULL,
    contact_first_name VARCHAR(50)  NOT NULL,
    contact_last_name  VARCHAR(50)  NOT NULL,
    support            TEXT NULL,
    INDEX idx_legal_person_name (name),
    CONSTRAINT fk_legal_person_person FOREIGN KEY (person_id) REFERENCES person (id) ON DELETE CASCADE
) ENGINE = InnoDB;

-- ---------------------------------------------------------------------------
-- Guardianship: n:n between a minor team member (child) and natural persons
-- ---------------------------------------------------------------------------
CREATE TABLE guardianship
(
    child_id    BINARY(16) NOT NULL,
    guardian_id BINARY(16) NOT NULL,
    PRIMARY KEY (child_id, guardian_id),
    CONSTRAINT fk_guardianship_child FOREIGN KEY (child_id) REFERENCES team_member (person_id) ON DELETE CASCADE,
    CONSTRAINT fk_guardianship_guardian FOREIGN KEY (guardian_id) REFERENCES natural_person (person_id) ON DELETE CASCADE,
    CONSTRAINT chk_guardianship_not_self CHECK (child_id <> guardian_id)
) ENGINE = InnoDB;

-- ---------------------------------------------------------------------------
-- Season: a membership always refers to exactly one season.
-- Names are unique; non-overlapping date ranges are checked by the application.
-- ---------------------------------------------------------------------------
CREATE TABLE season
(
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(20) NOT NULL UNIQUE COMMENT 'e.g. 2026/27',
    start_date DATE        NOT NULL,
    end_date   DATE        NOT NULL,
    created_at TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_season_dates CHECK (end_date >= start_date)
) ENGINE = InnoDB;

-- ---------------------------------------------------------------------------
-- Group (`group` is a reserved word in SQL). Groups are never deleted, only
-- set to INACTIVE.
-- ---------------------------------------------------------------------------
CREATE TABLE club_group
(
    id         BINARY(16) PRIMARY KEY COMMENT 'UUIDv7',
    name       VARCHAR(100)                            NOT NULL UNIQUE,
    group_type ENUM ('TEAM','FUNCTIONARY','OTHER')     NOT NULL,
    status     ENUM ('ACTIVE','INACTIVE')              NOT NULL DEFAULT 'ACTIVE',
    created_at TIMESTAMP                               NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP                               NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE = InnoDB;

-- ---------------------------------------------------------------------------
-- Group hierarchy: n:n between parent and child groups. The application
-- guarantees that the hierarchy has no cycles.
-- ---------------------------------------------------------------------------
CREATE TABLE group_hierarchy
(
    parent_id BINARY(16) NOT NULL,
    child_id  BINARY(16) NOT NULL,
    PRIMARY KEY (parent_id, child_id),
    CONSTRAINT fk_group_hierarchy_parent FOREIGN KEY (parent_id) REFERENCES club_group (id) ON DELETE RESTRICT,
    CONSTRAINT fk_group_hierarchy_child FOREIGN KEY (child_id) REFERENCES club_group (id) ON DELETE RESTRICT,
    CONSTRAINT chk_group_hierarchy_not_self CHECK (parent_id <> child_id)
) ENGINE = InnoDB;

-- ---------------------------------------------------------------------------
-- Membership: person (natural or legal) in a group for one season.
-- `role` is PLAYER or COACH in teams and MEMBER in all other groups (never
-- NULL, so that the unique key also applies outside of teams).
-- Deleting a person removes its memberships; seasons with memberships cannot
-- be deleted.
-- ---------------------------------------------------------------------------
CREATE TABLE membership
(
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    group_id     BINARY(16)                           NOT NULL,
    person_id    BINARY(16)                           NOT NULL,
    season_id    INT UNSIGNED                         NOT NULL,
    role         ENUM ('PLAYER','COACH','MEMBER')     NOT NULL DEFAULT 'MEMBER',
    `function`   VARCHAR(100) NULL COMMENT 'free text, e.g. head coach',
    shirt_number SMALLINT UNSIGNED NULL COMMENT 'players in teams only; uniqueness is not checked',
    exit_date    DATE NULL COMMENT 'exit during the season; the membership is kept',
    created_at   TIMESTAMP                            NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP                            NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_membership (group_id, person_id, season_id, role),
    INDEX idx_membership_person (person_id),
    INDEX idx_membership_season (season_id),
    CONSTRAINT fk_membership_group FOREIGN KEY (group_id) REFERENCES club_group (id) ON DELETE RESTRICT,
    CONSTRAINT fk_membership_person FOREIGN KEY (person_id) REFERENCES person (id) ON DELETE CASCADE,
    CONSTRAINT fk_membership_season FOREIGN KEY (season_id) REFERENCES season (id) ON DELETE RESTRICT
) ENGINE = InnoDB;

-- ---------------------------------------------------------------------------
-- Trainings and matches of a team (sprint 3)
-- ---------------------------------------------------------------------------
CREATE TABLE team_event
(
    id                BINARY(16) PRIMARY KEY COMMENT 'UUIDv7',
    team_id           BINARY(16)                  NOT NULL,
    art               ENUM ('training','match','anlass') NOT NULL,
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

-- ---------------------------------------------------------------------------
-- Registration and cancellation (sprint 3)
-- ---------------------------------------------------------------------------
-- One row per player and event once the player answered; no row means «offen».
CREATE TABLE participation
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
CREATE TABLE absence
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

-- ---------------------------------------------------------------------------
-- Mails to the office about newly captured persons (sent once, retried by bin/notify.php)
-- ---------------------------------------------------------------------------
CREATE TABLE person_notification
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
