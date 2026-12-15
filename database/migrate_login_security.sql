-- Anmeldung und Sicherheit (Benutzer_authentifizieren, Szenarien 6, 13, 13a): lock after failed
-- password logins and the grace period for admin and office. Run once, as DB administrator, on an
-- existing database:
--
--   mysql -u root -p clubhuesli < database/migrate_login_security.sql
SET NAMES utf8mb4;
USE clubhuesli;

ALTER TABLE person
    ADD COLUMN failed_attempts  TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER credentials_changed_at,
    ADD COLUMN locked_until     BIGINT UNSIGNED NULL AFTER failed_attempts,
    ADD COLUMN lockout_level    TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER locked_until,
    ADD COLUMN privileged_since BIGINT UNSIGNED NULL AFTER lockout_level;

-- Existing admins and office persons get the 14 days of grace from now on.
UPDATE person p
SET p.privileged_since = UNIX_TIMESTAMP()
WHERE EXISTS (SELECT 1 FROM person_role r WHERE r.person_id = p.id AND r.role IN ('admin', 'office'));
