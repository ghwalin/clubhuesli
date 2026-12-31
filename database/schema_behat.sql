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
DROP TABLE IF EXISTS cash_expense;
DROP TABLE IF EXISTS fine_payment;
DROP TABLE IF EXISTS fine;
DROP TABLE IF EXISTS fine_type;
DROP TABLE IF EXISTS team_cash;
DROP TABLE IF EXISTS team_treasurer;
DROP TABLE IF EXISTS data_check;
DROP TABLE IF EXISTS invalid_email;
DROP TABLE IF EXISTS mail_queue;
DROP TABLE IF EXISTS group_mail_attachment;
DROP TABLE IF EXISTS group_mail;
DROP TABLE IF EXISTS helper_callout_recipient;
DROP TABLE IF EXISTS helper_callout;
DROP TABLE IF EXISTS helper_quota_override;
DROP TABLE IF EXISTS helper_quota;
DROP TABLE IF EXISTS helper_assignment_log;
DROP TABLE IF EXISTS helper_assignment_group;
DROP TABLE IF EXISTS helper_assignment;
DROP TABLE IF EXISTS helper_shift;
DROP TABLE IF EXISTS helper_event_game;
DROP TABLE IF EXISTS helper_event;
DROP TABLE IF EXISTS helper_event_type_position;
DROP TABLE IF EXISTS helper_event_type;
DROP TABLE IF EXISTS helper_assignment_type_group;
DROP TABLE IF EXISTS helper_assignment_type;
DROP TABLE IF EXISTS absence;
DROP TABLE IF EXISTS participation;
DROP TABLE IF EXISTS event_notification;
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
DROP TABLE IF EXISTS audit_log;
DROP TABLE IF EXISTS calendar_feed;
DROP TABLE IF EXISTS passkey;
DROP TABLE IF EXISTS refresh_token;
DROP TABLE IF EXISTS auth_challenge;
DROP TABLE IF EXISTS registration;
DROP TABLE IF EXISTS recovery_request;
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
    address          VARCHAR(250) NULL COMMENT 'street, number and additions; one line per line break',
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
    role      ENUM ('admin','office','coach','helper_coordinator','finance','js_coordinator','sports_manager','communication') NOT NULL,
    PRIMARY KEY (person_id, role),
    CONSTRAINT fk_person_role_person FOREIGN KEY (person_id) REFERENCES person (id) ON DELETE CASCADE
) ENGINE = InnoDB COMMENT 'roles of a person (several possible); not needed for the basic access';

-- ---------------------------------------------------------------------------
-- Tokens of an account: invitation link (48 hours), later also «forgot access»
-- ---------------------------------------------------------------------------
CREATE TABLE account_token
(
    id           BINARY(16) PRIMARY KEY COMMENT 'UUIDv7',
    person_id    BINARY(16)                        NOT NULL COMMENT 'invited person',
    purpose      ENUM ('invitation','reset') NOT NULL,
    token_hash   CHAR(64)                          NOT NULL COMMENT 'SHA-256 of the token; the token itself is never stored',
    valid_until  DATETIME                          NOT NULL COMMENT 'UTC; invitation: creation + 48 hours',
    created_at   DATETIME                          NOT NULL COMMENT 'UTC',
    created_by   BINARY(16) NULL COMMENT 'person that triggered it (admin, office or coach)',
    used_at      DATETIME NULL COMMENT 'UTC; set when redeemed, the token is then used up',
    UNIQUE KEY uq_account_token_hash (token_hash),
    INDEX idx_account_token_person (person_id, purpose),
    CONSTRAINT fk_account_token_person FOREIGN KEY (person_id) REFERENCES person (id) ON DELETE CASCADE,
    CONSTRAINT fk_account_token_creator FOREIGN KEY (created_by) REFERENCES person (id) ON DELETE SET NULL
) ENGINE = InnoDB;

-- ---------------------------------------------------------------------------
-- «forgot access»: requests per IP address and per account (rate limit)
-- ---------------------------------------------------------------------------
CREATE TABLE recovery_request
(
    id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    bucket     CHAR(64) NOT NULL COMMENT 'SHA-256 of the IP address or of the account id; never the clear text',
    created_at DATETIME NOT NULL COMMENT 'UTC',
    INDEX idx_recovery_request_bucket (bucket, created_at)
) ENGINE = InnoDB;

-- ---------------------------------------------------------------------------
-- Refresh tokens of the stateless authentication (rotating, 10 days sliding)
-- ---------------------------------------------------------------------------
CREATE TABLE refresh_token
(
    token_hash CHAR(64) PRIMARY KEY COMMENT 'SHA-256 of the token; the clear text is only in the cookie of the browser',
    family_id  CHAR(32) NOT NULL COMMENT 'All tokens of one sign-in; revoked together',
    person_id  BINARY(16) NOT NULL,
    method     VARCHAR(20) NOT NULL COMMENT 'password, passkey or microsoft (copied to the access token)',
    login_at   INT UNSIGNED NOT NULL COMMENT 'Unix time of the sign-in',
    auth_ms    BIGINT UNSIGNED NOT NULL COMMENT 'Milliseconds of the sign-in; older than a change of the credentials = invalid',
    created_at DATETIME NOT NULL COMMENT 'UTC',
    expires_at DATETIME NOT NULL COMMENT 'UTC; 10 days after the last use (sliding)',
    rotated_at DATETIME NULL COMMENT 'UTC; set when it was exchanged for a new token',
    revoked_at DATETIME NULL COMMENT 'UTC; sign-out, reuse or deactivated account',
    INDEX idx_refresh_token_family (family_id),
    INDEX idx_refresh_token_person (person_id),
    INDEX idx_refresh_token_expires (expires_at),
    CONSTRAINT fk_refresh_token_person FOREIGN KEY (person_id) REFERENCES person (id) ON DELETE CASCADE
) ENGINE = InnoDB;

-- ---------------------------------------------------------------------------
-- Challenges of passkey sign-in and registration: single use, 5 minutes (stateless authentication, no session)
-- ---------------------------------------------------------------------------
CREATE TABLE auth_challenge
(
    challenge  CHAR(43) PRIMARY KEY COMMENT 'WebAuthn challenge (base64url); the device returns it in clientDataJSON',
    purpose    VARCHAR(20) NOT NULL COMMENT 'login or register',
    person_id  BINARY(16) NULL COMMENT 'Account that registers a passkey; NULL for the login',
    ip_hash    CHAR(64) NULL COMMENT 'SHA-256 of the IP address, for the limit of open challenges',
    expires_at DATETIME NOT NULL COMMENT 'UTC',
    INDEX idx_auth_challenge_ip (ip_hash),
    INDEX idx_auth_challenge_expires (expires_at),
    CONSTRAINT fk_auth_challenge_person FOREIGN KEY (person_id) REFERENCES person (id) ON DELETE CASCADE
) ENGINE = InnoDB;

-- ---------------------------------------------------------------------------
-- Self-registration of helpers: pending registrations (until the e-mail address is confirmed); a row with
-- person_id marks the person as self-registered
-- ---------------------------------------------------------------------------
CREATE TABLE registration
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
    consent_at       DATETIME NULL COMMENT 'UTC; when the person agreed to the processing of the data',
    consent_version  VARCHAR(20) NULL COMMENT 'version of the consent text',
    last_activity_at DATETIME NULL COMMENT 'UTC; last sign-in of the self-registered person (retention)',
    warned_at        DATETIME NULL COMMENT 'UTC; when the warning about the expiring account was mailed',
    anonymized_at    DATETIME NULL COMMENT 'UTC; personal data deleted after the retention time',
    UNIQUE KEY uq_registration_hash (token_hash),
    INDEX idx_registration_email (email),
    INDEX idx_registration_person (person_id),
    CONSTRAINT fk_registration_person FOREIGN KEY (person_id) REFERENCES person (id) ON DELETE SET NULL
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
-- Calendar subscription: secret link of a person (ICS feed). Only the hash of the token is stored;
-- revoking or renewing the link replaces or deletes the row, so the old link answers with 404.
-- ---------------------------------------------------------------------------
CREATE TABLE calendar_feed
(
    person_id  BINARY(16) PRIMARY KEY,
    token_hash CHAR(64)   NOT NULL COMMENT 'SHA-256 of the token',
    created_at TIMESTAMP  NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_calendar_feed_token (token_hash),
    CONSTRAINT fk_calendar_feed_person FOREIGN KEY (person_id) REFERENCES person (id) ON DELETE CASCADE
) ENGINE = InnoDB;

-- ---------------------------------------------------------------------------
-- Audit log: sign-ins (ok, wrong password, locked, rejected) and role changes. Never stores passwords or tokens.
-- Entries older than 90 days are deleted by bin/notify.php. Only admins read it (GET /api/auth/log).
-- ---------------------------------------------------------------------------
CREATE TABLE audit_log
(
    id        BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    logged_at DATETIME     NOT NULL COMMENT 'UTC',
    kind      ENUM ('login','role_assigned','role_removed','token_reuse','logout_all','js_reopened','sensitive_changed','guardian_linked','guardian_confirmed') NOT NULL,
    person_id BINARY(16) NULL COMMENT 'the person (login: when the account is known; role change: who got or lost the role)',
    email     VARCHAR(150) NULL COMMENT 'entered address of a login that matched no account',
    actor_id  BINARY(16) NULL COMMENT 'role change: who made it',
    method    ENUM ('password','passkey','microsoft') NULL,
    result    ENUM ('ok','wrong','locked','rejected') NULL,
    detail    VARCHAR(100) NULL COMMENT 'role change: the role',
    ip        VARCHAR(45)  NULL,
    INDEX idx_audit_log_time (logged_at),
    INDEX idx_audit_log_person (person_id, logged_at),
    CONSTRAINT fk_audit_log_person FOREIGN KEY (person_id) REFERENCES person (id) ON DELETE SET NULL,
    CONSTRAINT fk_audit_log_actor FOREIGN KEY (actor_id) REFERENCES person (id) ON DELETE SET NULL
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
    person_id            BINARY(16) PRIMARY KEY,
    ahv_number           VARCHAR(16) NULL COMMENT 'format 756.XXXX.XXXX.XX',
    sex                  ENUM ('m','w') NULL,
    nationality          ENUM ('CH','FL','Andere') NULL COMMENT 'values of the NDS person import',
    mother_tongue        ENUM ('DE','FR','IT','Andere') NULL,
    js_number            VARCHAR(30) NULL,
    license_number       VARCHAR(30) NULL COMMENT 'licence number of swiss unihockey; optional',
    photo_consent        TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'minors only, default no',
    license_type         ENUM ('new_license','transfer','double_eligibility','no_license','active') NULL COMMENT 'licence of a player; NULL = not stated',
    license_stated_by    BINARY(16) NULL COMMENT 'person who stated the licence when capturing',
    license_stated_at    DATETIME NULL,
    license_applied_at   DATETIME NULL COMMENT 'set when the office marked the application as done; NULL = open',
    license_applied_by   BINARY(16) NULL COMMENT 'person who marked it as done',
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
    confirmed_at DATETIME  NULL COMMENT 'UTC; NULL = linked by a coach, not yet confirmed: no access to the profile of the child',
    confirmed_by BINARY(16) NULL,
    PRIMARY KEY (child_id, guardian_id),
    CONSTRAINT fk_guardianship_confirmed_by FOREIGN KEY (confirmed_by) REFERENCES person (id) ON DELETE SET NULL,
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
-- Group (`group` is a reserved word in SQL). Groups are set to
-- INACTIVE; only an inactive group that was never used can be deleted.
-- ---------------------------------------------------------------------------
CREATE TABLE club_group
(
    id         BINARY(16) PRIMARY KEY COMMENT 'UUIDv7',
    name       VARCHAR(100)                            NOT NULL UNIQUE,
    group_type ENUM ('TEAM','FUNCTIONARY','OTHER')     NOT NULL,
    status     ENUM ('ACTIVE','INACTIVE')              NOT NULL DEFAULT 'ACTIVE',
    reminder_days VARCHAR(60) NOT NULL DEFAULT '10,5' COMMENT 'teams: days before an event, empty = no reminders',
    reminder_changed_on DATE NULL,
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
    entry_date   DATE NULL COMMENT 'entry during the season; NULL = start of the season',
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
    kind               ENUM ('training','match','event') NOT NULL,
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
    status            ENUM ('planned','cancelled') NOT NULL DEFAULT 'planned',
    reminder          TINYINT(1)                  NOT NULL DEFAULT 0 COMMENT 'events of a group only: remind the members',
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
-- One row per player and event once the player answered; no row means «open».
CREATE TABLE participation
(
    event_id     BINARY(16)                                                        NOT NULL,
    person_id    BINARY(16)                                                        NOT NULL,
    status       ENUM ('attending','absent')                                  NOT NULL,
    reason       ENUM ('sick','injured','school_work','vacation','other') NULL COMMENT 'required when absent',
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
    reason    ENUM ('sick','injured','school_work','vacation','other')      NOT NULL,
    comment   VARCHAR(250) NULL,
    created_by BINARY(16) NULL COMMENT 'who entered it; NULL = the player',
    INDEX idx_absence_person (person_id, date_from, date_to),
    CONSTRAINT fk_absence_person FOREIGN KEY (person_id) REFERENCES person (id) ON DELETE CASCADE,
    CONSTRAINT fk_absence_created_by FOREIGN KEY (created_by) REFERENCES person (id) ON DELETE SET NULL,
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

-- ---------------------------------------------------------------------------
-- Helper assignments (sprint 4). Templates: assignment type and
-- event type; an event has shifts and copied assignments.
-- Times are local (Europe/Zurich), like team_event; timestamps of the
-- application (signed_up_at, sent_at, changed_at) are UTC.
-- ---------------------------------------------------------------------------
CREATE TABLE helper_assignment_type
(
    id                   BINARY(16) PRIMARY KEY COMMENT 'UUIDv7',
    label                VARCHAR(100)               NOT NULL UNIQUE,
    start_offset_minutes INT                        NOT NULL COMMENT 'against the start of the shift; negative = before',
    duration_hours       DECIMAL(4, 1)              NOT NULL COMMENT 'hours, greater than 0, one decimal',
    description          VARCHAR(500) NULL COMMENT 'plain text',
    info_url             VARCHAR(255) NULL,
    minimum_age          TINYINT UNSIGNED NULL COMMENT '6..99; only a warning, no block',
    status               ENUM ('active','inactive')   NOT NULL DEFAULT 'active',
    created_at           TIMESTAMP                  NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at           TIMESTAMP                  NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT chk_helper_type_duration CHECK (duration_hours > 0)
) ENGINE = InnoDB;

-- Groups as a requirement: one of them is enough (OR); none = everybody may.
CREATE TABLE helper_assignment_type_group
(
    assignment_type_id BINARY(16) NOT NULL,
    group_id           BINARY(16) NOT NULL,
    PRIMARY KEY (assignment_type_id, group_id),
    CONSTRAINT fk_helper_type_group_type FOREIGN KEY (assignment_type_id) REFERENCES helper_assignment_type (id) ON DELETE CASCADE,
    CONSTRAINT fk_helper_type_group_group FOREIGN KEY (group_id) REFERENCES club_group (id) ON DELETE RESTRICT
) ENGINE = InnoDB;

CREATE TABLE helper_event_type
(
    id         BINARY(16) PRIMARY KEY COMMENT 'UUIDv7',
    label      VARCHAR(100)             NOT NULL UNIQUE,
    status     ENUM ('active','inactive') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP                NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP                NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE = InnoDB;

-- quantity = target staffing; there is no separate minimum.
CREATE TABLE helper_event_type_position
(
    event_type_id      BINARY(16)       NOT NULL,
    assignment_type_id BINARY(16)       NOT NULL,
    quantity           SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (event_type_id, assignment_type_id),
    CONSTRAINT fk_helper_position_event_type FOREIGN KEY (event_type_id) REFERENCES helper_event_type (id) ON DELETE CASCADE,
    CONSTRAINT fk_helper_position_type FOREIGN KEY (assignment_type_id) REFERENCES helper_assignment_type (id) ON DELETE RESTRICT,
    CONSTRAINT chk_helper_position_quantity CHECK (quantity >= 1)
) ENGINE = InnoDB;

CREATE TABLE helper_event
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
    status           ENUM ('active','cancelled') NOT NULL DEFAULT 'active',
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
CREATE TABLE helper_event_game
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

CREATE TABLE helper_shift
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
CREATE TABLE helper_assignment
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
    status              ENUM ('open','signed_up','completed','no_show') NOT NULL DEFAULT 'open',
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
CREATE TABLE helper_assignment_group
(
    assignment_id BINARY(16) NOT NULL,
    group_id      BINARY(16) NOT NULL,
    PRIMARY KEY (assignment_id, group_id),
    CONSTRAINT fk_helper_assignment_group_assignment FOREIGN KEY (assignment_id) REFERENCES helper_assignment (id) ON DELETE CASCADE,
    CONSTRAINT fk_helper_assignment_group_group FOREIGN KEY (group_id) REFERENCES club_group (id) ON DELETE RESTRICT
) ENGINE = InnoDB;

-- Changes of the credit, the status or the helper after the event.
CREATE TABLE helper_assignment_log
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
CREATE TABLE helper_quota
(
    season_id            INT UNSIGNED      NOT NULL,
    group_id             BINARY(16)        NOT NULL COMMENT 'group of the type team',
    required_assignments SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (season_id, group_id),
    CONSTRAINT fk_helper_quota_season FOREIGN KEY (season_id) REFERENCES season (id) ON DELETE RESTRICT,
    CONSTRAINT fk_helper_quota_group FOREIGN KEY (group_id) REFERENCES club_group (id) ON DELETE RESTRICT
) ENGINE = InnoDB;

CREATE TABLE helper_quota_override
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
CREATE TABLE helper_callout
(
    purged_sent INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'sent mails already deleted from mail_queue',
    purged_failed INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'failed mails already deleted from mail_queue',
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

CREATE TABLE helper_callout_recipient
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

-- ---------------------------------------------------------------------------
-- Group mails
-- ---------------------------------------------------------------------------
CREATE TABLE group_mail
(
    purged_sent INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'sent mails already deleted from mail_queue',
    purged_failed INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'failed mails already deleted from mail_queue',
    id          BINARY(16) PRIMARY KEY COMMENT 'UUIDv7',
    group_id    BINARY(16) NULL,
    group_name  TEXT         NOT NULL COMMENT 'names of the chosen groups, kept when a group is deleted',
    sent_by     BINARY(16) NULL,
    sender_name VARCHAR(200) NOT NULL,
    reply_to    VARCHAR(190) NULL,
    subject     VARCHAR(150) NOT NULL,
    body_html   MEDIUMTEXT   NOT NULL,
    sent_at     DATETIME     NOT NULL,
    INDEX idx_group_mail_sent (sent_at),
    INDEX idx_group_mail_sender (sent_by),
    CONSTRAINT fk_group_mail_group FOREIGN KEY (group_id) REFERENCES club_group (id) ON DELETE SET NULL,
    CONSTRAINT fk_group_mail_sender FOREIGN KEY (sent_by) REFERENCES person (id) ON DELETE SET NULL
) ENGINE = InnoDB;

CREATE TABLE group_mail_attachment
(
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    group_mail_id BINARY(16)   NOT NULL,
    name          VARCHAR(150) NOT NULL,
    mime          VARCHAR(100) NOT NULL,
    size          INT UNSIGNED NOT NULL,
    content       MEDIUMBLOB   NOT NULL,
    INDEX idx_group_mail_attachment (group_mail_id),
    CONSTRAINT fk_group_mail_attachment FOREIGN KEY (group_mail_id) REFERENCES group_mail (id) ON DELETE CASCADE
) ENGINE = InnoDB;

-- Outgoing mails (callouts); bin/send_mails.php sends them in packages (config `mail_batch_size`)
CREATE TABLE mail_queue
(
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    callout_id BINARY(16) NULL,
    group_mail_id BINARY(16) NULL,
    recipient  VARCHAR(255) NOT NULL,
    subject    VARCHAR(255) NOT NULL,
    body       TEXT         NOT NULL,
    html       MEDIUMTEXT NULL COMMENT 'formatted text, body is its plain alternative',
    status     VARCHAR(10)  NOT NULL DEFAULT 'pending' COMMENT 'pending, sent, failed',
    attempts   INT UNSIGNED NOT NULL DEFAULT 0,
    last_error VARCHAR(250) NULL,
    created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    sent_at    DATETIME NULL,
    INDEX idx_mail_queue_pending (status, id),
    INDEX idx_mail_queue_callout (callout_id),
    INDEX idx_mail_queue_group_mail (group_mail_id),
    CONSTRAINT fk_mail_queue_callout FOREIGN KEY (callout_id) REFERENCES helper_callout (id) ON DELETE CASCADE,
    CONSTRAINT fk_mail_queue_group_mail FOREIGN KEY (group_mail_id) REFERENCES group_mail (id) ON DELETE CASCADE
) ENGINE = InnoDB;

CREATE TABLE event_notification
(
    event_id        BINARY(16)        NOT NULL,
    person_id       BINARY(16)        NOT NULL,
    kind            ENUM ('REMINDER') NOT NULL,
    days_before     SMALLINT UNSIGNED NOT NULL,
    event_start     DATETIME          NOT NULL COMMENT 'start when sent; a moved event is reminded of again',
    sent_at         DATETIME          NOT NULL,
    rsvp_token_hash CHAR(64)          NULL COMMENT 'SHA-256 of the token of the answer links',
    PRIMARY KEY (event_id, person_id, kind, days_before, event_start),
    UNIQUE KEY uq_event_notification_token (rsvp_token_hash),
    CONSTRAINT fk_event_notification_event FOREIGN KEY (event_id) REFERENCES team_event (id) ON DELETE CASCADE,
    CONSTRAINT fk_event_notification_person FOREIGN KEY (person_id) REFERENCES person (id) ON DELETE CASCADE
) ENGINE = InnoDB;

-- ---------------------------------------------------------------------------
-- Team cash (sprint 5): treasurers, catalogue of fines, fines, payments and
-- expenses. Amounts are CHF. Entries of a deleted person are kept (person NULL),
-- so that the balance does not change.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS team_treasurer
(
    team_id   BINARY(16)   NOT NULL,
    season_id INT UNSIGNED NOT NULL,
    person_id BINARY(16)   NOT NULL,
    PRIMARY KEY (team_id, season_id, person_id),
    CONSTRAINT fk_team_treasurer_team FOREIGN KEY (team_id) REFERENCES club_group (id) ON DELETE CASCADE,
    CONSTRAINT fk_team_treasurer_season FOREIGN KEY (season_id) REFERENCES season (id) ON DELETE CASCADE,
    CONSTRAINT fk_team_treasurer_person FOREIGN KEY (person_id) REFERENCES person (id) ON DELETE CASCADE
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS team_cash
(
    team_id      BINARY(16)   PRIMARY KEY,
    payment_info VARCHAR(500) NULL,
    opening_balance DECIMAL(8, 2) NOT NULL DEFAULT 0 COMMENT 'balance taken over from SpielerPlus',
    opening_date    DATE         NULL,
    CONSTRAINT fk_team_cash_team FOREIGN KEY (team_id) REFERENCES club_group (id) ON DELETE CASCADE
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS fine_type
(
    id      BINARY(16)                 PRIMARY KEY COMMENT 'UUIDv7',
    team_id BINARY(16)                 NOT NULL,
    label   VARCHAR(100)               NOT NULL,
    amount  DECIMAL(8, 2)              NOT NULL,
    status  ENUM ('active','inactive') NOT NULL DEFAULT 'active',
    UNIQUE KEY uq_fine_type (team_id, label),
    CONSTRAINT fk_fine_type_team FOREIGN KEY (team_id) REFERENCES club_group (id) ON DELETE CASCADE,
    CONSTRAINT chk_fine_type_amount CHECK (amount > 0)
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS fine
(
    id           BINARY(16)    PRIMARY KEY COMMENT 'UUIDv7',
    team_id      BINARY(16)    NOT NULL,
    person_id    BINARY(16)    NULL COMMENT 'NULL = person deleted',
    fine_type_id BINARY(16)    NULL COMMENT 'NULL = free fine',
    reason       VARCHAR(100)  NOT NULL,
    amount       DECIMAL(8, 2) NOT NULL,
    fine_date    DATE          NOT NULL,
    event_id     BINARY(16)    NULL,
    comment      VARCHAR(250)  NULL,
    carried_over TINYINT(1)    NOT NULL DEFAULT 0 COMMENT 'open amount taken over from SpielerPlus',
    created_by   BINARY(16)    NULL,
    created_at   TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_fine_team (team_id, fine_date),
    INDEX idx_fine_person (person_id),
    cancelled_by  BINARY(16)    NULL,
    cancelled_at  DATETIME      NULL COMMENT 'UTC',
    cancel_reason VARCHAR(250)  NULL,
    CONSTRAINT fk_fine_canceller FOREIGN KEY (cancelled_by) REFERENCES person (id) ON DELETE SET NULL,
    CONSTRAINT fk_fine_team FOREIGN KEY (team_id) REFERENCES club_group (id) ON DELETE RESTRICT,
    CONSTRAINT fk_fine_person FOREIGN KEY (person_id) REFERENCES person (id) ON DELETE SET NULL,
    CONSTRAINT fk_fine_fine_type FOREIGN KEY (fine_type_id) REFERENCES fine_type (id) ON DELETE SET NULL,
    CONSTRAINT fk_fine_event FOREIGN KEY (event_id) REFERENCES team_event (id) ON DELETE SET NULL,
    CONSTRAINT fk_fine_creator FOREIGN KEY (created_by) REFERENCES person (id) ON DELETE SET NULL,
    CONSTRAINT chk_fine_amount CHECK (amount > 0)
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS fine_payment
(
    id         BINARY(16)                            PRIMARY KEY COMMENT 'UUIDv7',
    team_id    BINARY(16)                            NOT NULL,
    person_id  BINARY(16)                            NULL COMMENT 'NULL = person deleted',
    amount     DECIMAL(8, 2)                         NOT NULL,
    paid_on    DATE                                  NOT NULL,
    method     ENUM ('cash','twint','bank_transfer') NULL COMMENT 'NULL = carried over',
    carried_over TINYINT(1)                          NOT NULL DEFAULT 0 COMMENT 'credit taken over, not in the balance',
    created_by BINARY(16)                            NULL,
    created_at TIMESTAMP                             NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_fine_payment_team (team_id, paid_on),
    INDEX idx_fine_payment_person (person_id),
    cancelled_by  BINARY(16)    NULL,
    cancelled_at  DATETIME      NULL COMMENT 'UTC',
    cancel_reason VARCHAR(250)  NULL,
    CONSTRAINT fk_fine_payment_canceller FOREIGN KEY (cancelled_by) REFERENCES person (id) ON DELETE SET NULL,
    CONSTRAINT fk_fine_payment_team FOREIGN KEY (team_id) REFERENCES club_group (id) ON DELETE RESTRICT,
    CONSTRAINT fk_fine_payment_person FOREIGN KEY (person_id) REFERENCES person (id) ON DELETE SET NULL,
    CONSTRAINT fk_fine_payment_creator FOREIGN KEY (created_by) REFERENCES person (id) ON DELETE SET NULL,
    CONSTRAINT chk_fine_payment_amount CHECK (amount > 0)
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS cash_expense
(
    id         BINARY(16)                            PRIMARY KEY COMMENT 'UUIDv7',
    team_id    BINARY(16)                            NOT NULL,
    purpose    VARCHAR(100)                          NOT NULL,
    amount     DECIMAL(8, 2)                         NOT NULL,
    spent_on   DATE                                  NOT NULL,
    method     ENUM ('cash','twint','bank_transfer') NOT NULL,
    comment    VARCHAR(250)                          NULL,
    created_by BINARY(16)                            NULL,
    created_at TIMESTAMP                             NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_cash_expense_team (team_id, spent_on),
    cancelled_by  BINARY(16)    NULL,
    cancelled_at  DATETIME      NULL COMMENT 'UTC',
    cancel_reason VARCHAR(250)  NULL,
    CONSTRAINT fk_cash_expense_canceller FOREIGN KEY (cancelled_by) REFERENCES person (id) ON DELETE SET NULL,
    CONSTRAINT fk_cash_expense_team FOREIGN KEY (team_id) REFERENCES club_group (id) ON DELETE RESTRICT,
    CONSTRAINT fk_cash_expense_creator FOREIGN KEY (created_by) REFERENCES person (id) ON DELETE SET NULL,
    CONSTRAINT chk_cash_expense_amount CHECK (amount > 0)
) ENGINE = InnoDB;

-- ---------------------------------------------------------------------------
-- Links between persons and CashCtrl contacts. No foreign key on purpose: the
-- link of a deleted person stays until its contact is marked inactive.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS cashctrl_link
(
    person_id   BINARY(16)   PRIMARY KEY,
    cashctrl_id INT UNSIGNED NOT NULL COMMENT 'id of the contact in CashCtrl',
    synced_at   DATETIME     NOT NULL COMMENT 'UTC; last confirmed synchronisation',
    UNIQUE KEY uq_cashctrl_link_contact (cashctrl_id)
) ENGINE = InnoDB;

-- ---------------------------------------------------------------------------
-- Settings maintained by the admin (mail server, CashCtrl).
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS setting
(
    name       VARCHAR(30) PRIMARY KEY COMMENT 'section: mail or cashctrl',
    value      TEXT        NOT NULL COMMENT 'JSON; secrets are encrypted',
    updated_at DATETIME    NOT NULL COMMENT 'UTC',
    updated_by BINARY(16)  NULL
) ENGINE = InnoDB;

-- ---------------------------------------------------------------------------
-- «Jugend+Sport»: offers, their courses (teams) and the persons left out of a course
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS js_offer
(
    id            BINARY(16) PRIMARY KEY COMMENT 'UUIDv7',
    name          VARCHAR(100)                                 NOT NULL,
    season_id     INT UNSIGNED                                 NOT NULL,
    start_date    DATE                                         NOT NULL,
    end_date      DATE                                         NOT NULL,
    offer_number  VARCHAR(30)                                  NULL COMMENT 'given by the NDS',
    status        ENUM ('preparation','registered','closed')   NOT NULL DEFAULT 'preparation',
    registered_at DATETIME                                     NULL COMMENT 'UTC',
    registered_by BINARY(16)                                   NULL,
    closed_at     DATETIME                                     NULL COMMENT 'UTC',
    closed_by     BINARY(16)                                   NULL,
    CONSTRAINT fk_js_offer_season FOREIGN KEY (season_id) REFERENCES season (id),
    CONSTRAINT fk_js_offer_registered_by FOREIGN KEY (registered_by) REFERENCES person (id) ON DELETE SET NULL,
    CONSTRAINT fk_js_offer_closed_by FOREIGN KEY (closed_by) REFERENCES person (id) ON DELETE SET NULL
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS js_course
(
    offer_id BINARY(16) NOT NULL,
    group_id BINARY(16) NOT NULL COMMENT 'the team',
    PRIMARY KEY (offer_id, group_id),
    CONSTRAINT fk_js_course_offer FOREIGN KEY (offer_id) REFERENCES js_offer (id) ON DELETE CASCADE,
    CONSTRAINT fk_js_course_group FOREIGN KEY (group_id) REFERENCES club_group (id) ON DELETE CASCADE
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS js_exclusion
(
    offer_id  BINARY(16) NOT NULL,
    group_id  BINARY(16) NOT NULL,
    person_id BINARY(16) NOT NULL,
    PRIMARY KEY (offer_id, group_id, person_id),
    CONSTRAINT fk_js_exclusion_course FOREIGN KEY (offer_id, group_id) REFERENCES js_course (offer_id, group_id) ON DELETE CASCADE,
    CONSTRAINT fk_js_exclusion_person FOREIGN KEY (person_id) REFERENCES person (id) ON DELETE CASCADE
) ENGINE = InnoDB;

-- What J+S needs to know about a training, match or training day beyond the attendance itself
-- (who was there is the answer in «participation»).
CREATE TABLE IF NOT EXISTS js_attendance
(
    event_id         BINARY(16) PRIMARY KEY,
    training_day     TINYINT(1)        NOT NULL DEFAULT 0 COMMENT 'event of a team that counts as J+S training day',
    confirmed_at     DATETIME          NULL COMMENT 'UTC; NULL = attendance not confirmed yet',
    confirmed_by     BINARY(16)        NULL,
    start_time       CHAR(5)           NULL COMMENT 'HH:MM, trainings only',
    duration_minutes SMALLINT UNSIGNED NULL,
    location         VARCHAR(150)      NULL COMMENT 'trainings only',
    CONSTRAINT fk_js_attendance_event FOREIGN KEY (event_id) REFERENCES team_event (id) ON DELETE CASCADE,
    CONSTRAINT fk_js_attendance_person FOREIGN KEY (confirmed_by) REFERENCES person (id) ON DELETE SET NULL
) ENGINE = InnoDB;

-- E-mail addresses marked as invalid
CREATE TABLE invalid_email
(
    address   VARCHAR(190) NOT NULL PRIMARY KEY COMMENT 'lower case; gets no mails',
    marked_by BINARY(16)   NULL,
    marked_at DATETIME     NOT NULL,
    CONSTRAINT fk_invalid_email_person FOREIGN KEY (marked_by) REFERENCES person (id) ON DELETE SET NULL
) ENGINE = InnoDB;

-- Yearly data check
CREATE TABLE data_check
(
    id             BINARY(16)        NOT NULL PRIMARY KEY COMMENT 'UUIDv7',
    person_id      BINARY(16)        NOT NULL,
    check_year     SMALLINT UNSIGNED NOT NULL,
    token_hash     CHAR(64)          NULL COMMENT 'SHA-256 of the token of the link',
    recipients     TEXT              NULL COMMENT 'addresses of the last mail, one per line',
    expires_at     DATETIME          NULL COMMENT 'all times in UTC',
    sent_at        DATETIME          NOT NULL,
    reminded_at    DATETIME          NULL,
    closed_at      DATETIME          NULL COMMENT 'unanswered after the reminder',
    answered_at    DATETIME          NULL,
    answer         ENUM ('confirmed','corrected','delete') NULL,
    interrupted_at DATETIME          NULL COMMENT 'does not count as unanswered any more',
    announced_at   DATETIME          NULL COMMENT 'notice of the anonymization',
    rejected_at    DATETIME          NULL COMMENT 'the office kept the data',
    anonymized_at  DATETIME          NULL,
    anonymized_by  BINARY(16)        NULL,
    undeliverable_at DATETIME        NULL COMMENT 'no mail of the check could be delivered',
    UNIQUE KEY uq_data_check_year (person_id, check_year),
    UNIQUE KEY uq_data_check_token (token_hash),
    CONSTRAINT fk_data_check_person FOREIGN KEY (person_id) REFERENCES person (id) ON DELETE CASCADE,
    CONSTRAINT fk_data_check_actor FOREIGN KEY (anonymized_by) REFERENCES person (id) ON DELETE SET NULL
) ENGINE = InnoDB;
