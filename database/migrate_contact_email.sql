-- Own profile (Eigenes_Profil_bearbeiten, Szenario 20): optional contact e-mail address for
-- group mails. Run once, as DB administrator, on an existing database:
--
--   mysql -u root -p clubhuesli < database/migrate_contact_email.sql
SET NAMES utf8mb4;
USE clubhuesli;

ALTER TABLE person
    ADD COLUMN contact_email VARCHAR(190) NULL COMMENT 'optional separate address for group mails; not used for the login' AFTER email;
