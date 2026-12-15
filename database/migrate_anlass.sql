-- Termine für beliebige Gruppen (Art «anlass», z. B. Vereinsversammlung).
-- Einmal als DB-Admin auf der bestehenden Datenbank ausführen.
ALTER TABLE team_event
    MODIFY art ENUM ('training','match','anlass') NOT NULL;
