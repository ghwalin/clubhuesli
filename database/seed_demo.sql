-- Demo data for sprint 1 (optional): mysql -u clubhuesli -p clubhuesli < database/seed_demo.sql
-- Creates a minor player with her guardian, an adult coach, a passive member
-- and a sponsor, plus seasons and memberships. Load database/seed_groups.sql first.
-- The birth dates and seasons are relative to the import date.
-- Person ids are UUIDv7 values (BINARY(16)), built by the expression in the SET statements
-- (the application builds them the same way, see src/Uuid.php).
SET NAMES utf8mb4;
USE clubhuesli;

START TRANSACTION;

-- Guardian (parent)
SET @guardian = UNHEX(CONCAT(
    LPAD(HEX(CAST(UNIX_TIMESTAMP(NOW(3)) * 1000 AS UNSIGNED)), 12, '0'), '7',
    LPAD(HEX(FLOOR(RAND() * 4096)), 3, '0'), ELT(1 + FLOOR(RAND() * 4), '8', '9', 'a', 'b'),
    LPAD(HEX(FLOOR(RAND() * 1152921504606846976)), 15, '0')));
INSERT INTO person (id, person_type, email, phone, street, house_number, zip, city, country)
VALUES (@guardian, 'NATURAL', 'familie.muster@example.ch', '+41 79 876 54 32', 'Dorfstrasse', '12a', '8000', 'Zürich', 'CH');
INSERT INTO natural_person (person_id, first_name, last_name, birth_date)
VALUES (@guardian, 'Peter', 'Muster', '1982-03-14');

-- Minor player without her own e-mail address: group e-mails go to the guardian
SET @player = UNHEX(CONCAT(
    LPAD(HEX(CAST(UNIX_TIMESTAMP(NOW(3)) * 1000 AS UNSIGNED)), 12, '0'), '7',
    LPAD(HEX(FLOOR(RAND() * 4096)), 3, '0'), ELT(1 + FLOOR(RAND() * 4), '8', '9', 'a', 'b'),
    LPAD(HEX(FLOOR(RAND() * 1152921504606846976)), 15, '0')));
INSERT INTO person (id, person_type, street, house_number, zip, city, country, note)
VALUES (@player, 'NATURAL', 'Dorfstrasse', '12a', '8000', 'Zürich', 'CH', 'Allergie: Nüsse');
INSERT INTO natural_person (person_id, first_name, last_name, birth_date)
VALUES (@player, 'Anna', 'Muster', DATE_FORMAT(CURDATE() - INTERVAL 14 YEAR, '%Y-%m-%d'));
INSERT INTO team_member (person_id, ahv_number, js_number, photo_consent)
VALUES (@player, '756.1234.5678.97', NULL, 1);
INSERT INTO guardianship (child_id, guardian_id) VALUES (@player, @guardian);

-- Team member of full age, assigned as a coach in one team and as a player in another
SET @coach = UNHEX(CONCAT(
    LPAD(HEX(CAST(UNIX_TIMESTAMP(NOW(3)) * 1000 AS UNSIGNED)), 12, '0'), '7',
    LPAD(HEX(FLOOR(RAND() * 4096)), 3, '0'), ELT(1 + FLOOR(RAND() * 4), '8', '9', 'a', 'b'),
    LPAD(HEX(FLOOR(RAND() * 1152921504606846976)), 15, '0')));
INSERT INTO person (id, person_type, email, phone, street, house_number, zip, city, country)
VALUES (@coach, 'NATURAL', 'lea.meier@example.ch', '+41 79 111 22 33', 'Seestrasse', '7', '8800', 'Thalwil', 'CH');
INSERT INTO natural_person (person_id, first_name, last_name, birth_date)
VALUES (@coach, 'Lea', 'Meier', DATE_FORMAT(CURDATE() - INTERVAL 27 YEAR, '%Y-%m-%d'));
INSERT INTO team_member (person_id, ahv_number, js_number, photo_consent)
VALUES (@coach, NULL, '1234567', 0);

-- Passive member without a birth date
SET @passive = UNHEX(CONCAT(
    LPAD(HEX(CAST(UNIX_TIMESTAMP(NOW(3)) * 1000 AS UNSIGNED)), 12, '0'), '7',
    LPAD(HEX(FLOOR(RAND() * 4096)), 3, '0'), ELT(1 + FLOOR(RAND() * 4), '8', '9', 'a', 'b'),
    LPAD(HEX(FLOOR(RAND() * 1152921504606846976)), 15, '0')));
INSERT INTO person (id, person_type, email, zip, city, country)
VALUES (@passive, 'NATURAL', 'rita.brunner@example.ch', '8004', 'Zürich', 'CH');
INSERT INTO natural_person (person_id, first_name, last_name, birth_date)
VALUES (@passive, 'Rita', 'Brunner', NULL);

-- Sponsor with a contact person
SET @sponsor = UNHEX(CONCAT(
    LPAD(HEX(CAST(UNIX_TIMESTAMP(NOW(3)) * 1000 AS UNSIGNED)), 12, '0'), '7',
    LPAD(HEX(FLOOR(RAND() * 4096)), 3, '0'), ELT(1 + FLOOR(RAND() * 4), '8', '9', 'a', 'b'),
    LPAD(HEX(FLOOR(RAND() * 1152921504606846976)), 15, '0')));
INSERT INTO person (id, person_type, email, phone, street, house_number, zip, city, country)
VALUES (@sponsor, 'LEGAL', 'info@jensen.example', '+41 44 123 45 67', 'Industriestrasse', '4', '8902', 'Urdorf', 'CH');
INSERT INTO legal_person (person_id, name, contact_first_name, contact_last_name, support)
VALUES (@sponsor, 'Jensen AG', 'Beat', 'Keller', 'Trikotsponsoring 2026–2028');

-- Seasons: the previous one, the one containing today (1 July - 30 June) and the following one
SET @season_start = MAKEDATE(YEAR(CURDATE()) - IF(MONTH(CURDATE()) < 7, 1, 0), 1) + INTERVAL 6 MONTH;
INSERT INTO season (name, start_date, end_date)
VALUES (CONCAT(YEAR(@season_start) - 1, '/', RIGHT(YEAR(@season_start), 2)),
        @season_start - INTERVAL 1 YEAR, @season_start - INTERVAL 1 DAY);
SET @previous = LAST_INSERT_ID();
INSERT INTO season (name, start_date, end_date)
VALUES (CONCAT(YEAR(@season_start), '/', RIGHT(YEAR(@season_start) + 1, 2)),
        @season_start, @season_start + INTERVAL 1 YEAR - INTERVAL 1 DAY);
SET @season = LAST_INSERT_ID();
INSERT INTO season (name, start_date, end_date)
VALUES (CONCAT(YEAR(@season_start) + 1, '/', RIGHT(YEAR(@season_start) + 2, 2)),
        @season_start + INTERVAL 1 YEAR, @season_start + INTERVAL 2 YEAR - INTERVAL 1 DAY);

-- Groups: the standard groups of Chilis (database/seed_groups.sql) must be loaded first.
SET @u17        = (SELECT id FROM club_group WHERE name = 'U17B');
SET @u21        = (SELECT id FROM club_group WHERE name = 'U21B');
SET @players    = (SELECT id FROM club_group WHERE name = 'Spielerin');
SET @coaches    = (SELECT id FROM club_group WHERE name = 'Coach');
SET @passives   = (SELECT id FROM club_group WHERE name = 'Passivmitglied');
SET @sponsors   = (SELECT id FROM club_group WHERE name = 'Sponsor');

-- Memberships (members of a sub-group belong to the parent groups automatically)
INSERT INTO membership (group_id, person_id, season_id, role, `function`, shirt_number)
VALUES (@u17, @player, @season, 'PLAYER', 'Torhüterin', 1),
       (@u17, @coach, @season, 'PLAYER', NULL, 10),
       (@u21, @coach, @season, 'COACH', 'Headcoach', NULL);
-- Consecutive seasons: the coach played in the previous season, too, the player joined this season
INSERT INTO membership (group_id, person_id, season_id, role, shirt_number)
VALUES (@u17, @coach, @previous, 'PLAYER', 10);
INSERT INTO membership (group_id, person_id, season_id, role)
VALUES (@players, @player, @season, 'MEMBER'),
       (@players, @coach, @season, 'MEMBER'),
       (@coaches, @coach, @season, 'MEMBER'),
       (@passives, @passive, @season, 'MEMBER'),
       (@sponsors, @sponsor, @season, 'MEMBER');
UPDATE membership SET `function` = 'Trikotsponsor' WHERE group_id = @sponsors AND person_id = @sponsor;

COMMIT;
