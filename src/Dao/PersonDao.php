<?php

declare(strict_types=1);

namespace Clubhuesli\Dao;

use Clubhuesli\Model\AbstractPerson;
use Clubhuesli\Model\LegalPerson;
use Clubhuesli\Model\NaturalPerson;
use Clubhuesli\Model\PersonType;
use Clubhuesli\Model\TeamMember;
use Clubhuesli\Uuid;
use PDO;
use RuntimeException;

/**
 * Database access for persons.
 *
 * The inheritance of the person hierarchy is mapped table-per-type: `person`
 * holds the common attributes, `natural_person`, `team_member` and
 * `legal_person` the specialised ones and share the primary key.
 */
class PersonDao
{
    /** Columns of a person including every specialisation. */
    private const SELECT_COLUMNS = '
        p.id, p.person_type, p.person_number, p.email, p.contact_email, p.phone, p.address,
        p.zip, p.city, p.country, p.note,
        n.first_name, n.last_name, n.birth_date,
        t.person_id AS team_member_id, t.ahv_number, t.sex, t.nationality, t.mother_tongue, t.js_number, t.license_number, t.photo_consent,
        t.license_type, t.license_stated_by, t.license_stated_at, t.license_applied_at, t.license_applied_by,
        l.name, l.contact_first_name, l.contact_last_name, l.support';

    /** Joins of the specialised tables. */
    private const FROM_JOINS = '
        FROM person p
        LEFT JOIN natural_person n ON n.person_id = p.id
        LEFT JOIN team_member t ON t.person_id = p.id
        LEFT JOIN legal_person l ON l.person_id = p.id';

    /** @var PDO|null The connection used by this DAO; resolved on first use. */
    private ?PDO $connection;

    /**
     * @param PDO|null $connection Connection to use; defaults to the shared one.
     */
    public function __construct(?PDO $connection = null)
    {
        $this->connection = $connection;
    }

    /**
     * Returns the connection and opens the shared one on first use, so that
     * requests which need no database (e.g. an unauthenticated one) do not
     * trigger a connection.
     *
     * @return PDO The connection.
     */
    private function connection(): PDO
    {
        if ($this->connection === null) {
            $this->connection = Database::connection();
        }

        return $this->connection;
    }

    /**
     * Returns all persons, optionally filtered, sorted by name.
     *
     * Guardianships are not loaded for the list; use {@see find()} for the
     * details of a single person.
     *
     * @param string|null     $search     Text matched against name, organisation, e-mail and person number.
     * @param PersonType|null $personType Restriction to natural or legal persons.
     *
     * @return array<int, AbstractPerson> The persons found.
     */
    public function findAll(?string $search = null, ?PersonType $personType = null): array
    {
        $sql        = 'SELECT ' . self::SELECT_COLUMNS . self::FROM_JOINS;
        $conditions = [];
        $parameters = [];

        if ($personType !== null) {
            $conditions[]            = 'p.person_type = :personType';
            $parameters['personType'] = $personType->value;
        }
        if ($search !== null && trim($search) !== '') {
            // Native prepared statements do not allow a named placeholder twice.
            $conditions[] = '(n.first_name LIKE :search1 OR n.last_name LIKE :search2'
                . ' OR l.name LIKE :search3 OR p.email LIKE :search4 OR p.person_number LIKE :search5)';
            foreach (['search1', 'search2', 'search3', 'search4', 'search5'] as $placeholder) {
                $parameters[$placeholder] = '%' . trim($search) . '%';
            }
        }
        if ($conditions !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }
        $sql .= ' ORDER BY COALESCE(n.last_name, l.name), n.first_name';

        $statement = $this->connection()->prepare($sql);
        $statement->execute($parameters);

        $persons = [];
        foreach ($statement->fetchAll() as $row) {
            $persons[] = $this->hydrate($row);
        }

        return $persons;
    }

    /**
     * Returns the ids of the active persons: those with a membership in a
     * group during the season that contains today, and the guardians of
     * players with such a membership. A membership whose exit date has passed
     * does not count.
     *
     * @return array<int, string> The ids (UUIDs).
     */
    public function findActiveIds(): array
    {
        $statement = $this->connection()->query(
            'SELECT m.person_id FROM membership m'
            . ' JOIN season s ON s.id = m.season_id'
            . ' WHERE CURDATE() BETWEEN s.start_date AND s.end_date'
            . ' AND (m.exit_date IS NULL OR m.exit_date >= CURDATE())'
            . ' UNION'
            . ' SELECT g.guardian_id FROM guardianship g'
            . ' JOIN membership m ON m.person_id = g.child_id AND m.role = \'PLAYER\''
            . ' JOIN season s ON s.id = m.season_id'
            . ' WHERE CURDATE() BETWEEN s.start_date AND s.end_date'
            . ' AND (m.exit_date IS NULL OR m.exit_date >= CURDATE())'
        );

        return array_map(static fn (string $binary): string => Uuid::fromBinary($binary), $statement->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Returns the ids of the persons holding custody of at least one minor.
     * Links to children who have come of age do not count.
     *
     * @return array<int, string> The ids (UUIDs).
     */
    public function findGuardianIds(): array
    {
        $statement = $this->connection()->query(
            'SELECT DISTINCT g.guardian_id FROM guardianship g'
            . ' JOIN natural_person n ON n.person_id = g.child_id'
            . ' WHERE n.birth_date > CURDATE() - INTERVAL ' . NaturalPerson::AGE_OF_MAJORITY . ' YEAR'
        );

        return array_map(static fn (string $binary): string => Uuid::fromBinary($binary), $statement->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Returns a single person including its guardianships.
     *
     * @param string $id Id of the person (UUID).
     *
     * @return AbstractPerson|null The person, or null when unknown or when the id is no UUID.
     */
    public function find(string $id): ?AbstractPerson
    {
        if (!Uuid::isValid($id)) {
            return null;
        }
        $statement = $this->connection()->prepare(
            'SELECT ' . self::SELECT_COLUMNS . self::FROM_JOINS . ' WHERE p.id = UNHEX(:id)'
        );
        $statement->execute(['id' => Uuid::toHex($id)]);
        $row = $statement->fetch();
        if ($row === false) {
            return null;
        }

        $person = $this->hydrate($row);
        if ($person instanceof TeamMember && $person->isMinor()) {
            // Guardianships are only shown for minors. Rows of members who have
            // come of age stay in the database until the member is edited.
            $person->setGuardians($this->findGuardiansOf($id));
        }

        return $person;
    }

    /**
     * Finds a person by its person number.
     *
     * @param string $personNumber The person number.
     *
     * @return AbstractPerson|null The person, or null when no person has this number.
     */
    public function findByPersonNumber(string $personNumber): ?AbstractPerson
    {
        $statement = $this->connection()->prepare(
            'SELECT ' . self::SELECT_COLUMNS . self::FROM_JOINS . ' WHERE p.person_number = :number'
        );
        $statement->execute(['number' => $personNumber]);
        $row = $statement->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    /**
     * Changes the person number only (taken over from the accounting); uniqueness is checked by the caller.
     *
     * @param string $id     Id of the person (UUID).
     * @param string $number The number.
     */
    public function updatePersonNumber(string $id, string $number): void
    {
        $this->connection()->prepare('UPDATE person SET person_number = :number WHERE id = UNHEX(:id)')
            ->execute(['number' => $number, 'id' => Uuid::toHex($id)]);
    }

    /**
     * Returns the persons holding custody of a team member.
     *
     * @param string $childId Id of the team member (UUID).
     *
     * @return array<int, NaturalPerson> The guardians.
     */
    public function findGuardiansOf(string $childId): array
    {
        $statement = $this->connection()->prepare(
            'SELECT ' . self::SELECT_COLUMNS . self::FROM_JOINS
            . ' JOIN guardianship g ON g.guardian_id = p.id WHERE g.child_id = UNHEX(:childId)'
            . ' ORDER BY n.last_name, n.first_name'
        );
        $statement->execute(['childId' => Uuid::toHex($childId)]);

        $guardians = [];
        foreach ($statement->fetchAll() as $row) {
            $guardian = $this->hydrate($row);
            if ($guardian instanceof NaturalPerson) {
                $guardians[] = $guardian;
            }
        }

        return $guardians;
    }

    /**
     * Returns the children a natural person holds custody of.
     *
     * @param string $guardianId Id of the guardian (UUID).
     *
     * @return array<int, array{id: string, displayName: string}> Id and name of each child.
     */
    public function findChildrenOf(string $guardianId): array
    {
        $statement = $this->connection()->prepare(
            'SELECT p.id, n.first_name, n.last_name FROM guardianship g'
            . ' JOIN person p ON p.id = g.child_id'
            . ' JOIN natural_person n ON n.person_id = p.id'
            . ' WHERE g.guardian_id = UNHEX(:guardianId) ORDER BY n.last_name, n.first_name'
        );
        $statement->execute(['guardianId' => Uuid::toHex($guardianId)]);

        $children = [];
        foreach ($statement->fetchAll() as $row) {
            $children[] = [
                'id'          => Uuid::fromBinary($row['id']),
                'displayName' => trim($row['first_name'] . ' ' . $row['last_name']),
            ];
        }

        return $children;
    }

    /**
     * Returns the person type stored for an id.
     *
     * @param string $id Id of the person (UUID).
     *
     * @return PersonType|null The person type, or null when the id is unknown.
     */
    public function findPersonType(string $id): ?PersonType
    {
        if (!Uuid::isValid($id)) {
            return null;
        }
        $statement = $this->connection()->prepare('SELECT person_type FROM person WHERE id = UNHEX(:id)');
        $statement->execute(['id' => Uuid::toHex($id)]);
        $value = $statement->fetchColumn();

        return is_string($value) ? PersonType::from($value) : null;
    }

    /**
     * Inserts or updates a person together with its specialised rows and its
     * guardianships.
     *
     * @param AbstractPerson $person The person to store.
     *
     * @return string The id (UUIDv7) of the stored person.
     *
     * @throws RuntimeException When the person type of an existing record would change.
     */
    public function save(AbstractPerson $person): string
    {
        // Join a transaction of the caller (e.g. the import) instead of starting a nested one.
        $ownTransaction = !$this->connection()->inTransaction();
        if ($ownTransaction) {
            $this->connection()->beginTransaction();
        }
        try {
            $id = $person->getId();
            if ($id === null) {
                $id = Uuid::generate();
                $this->insertPerson($person, $id);
                $person->setId($id);
            } else {
                $this->updatePerson($person, $id);
            }

            if ($person instanceof NaturalPerson) {
                $this->saveNaturalPerson($person, $id);
            } elseif ($person instanceof LegalPerson) {
                $this->saveLegalPerson($person, $id);
            }

            if ($ownTransaction) {
                $this->connection()->commit();
            }
        } catch (\Throwable $exception) {
            if ($ownTransaction) {
                $this->connection()->rollBack();
            }
            throw $exception;
        }

        return $id;
    }

    /**
     * Deletes a person. Specialised rows and guardianships are removed by the
     * cascading foreign keys.
     *
     * @param string $id Id of the person (UUID).
     *
     * @return bool True when a person was deleted.
     */
    public function delete(string $id): bool
    {
        if (!Uuid::isValid($id)) {
            return false;
        }
        $statement = $this->connection()->prepare('DELETE FROM person WHERE id = UNHEX(:id)');
        $statement->execute(['id' => Uuid::toHex($id)]);

        return $statement->rowCount() > 0;
    }

    /**
     * Inserts the row of the general person.
     *
     * @param AbstractPerson $person The person to insert.
     * @param string         $id     The new id (UUIDv7).
     */
    private function insertPerson(AbstractPerson $person, string $id): void
    {
        $statement = $this->connection()->prepare(
            'INSERT INTO person (id, person_type, person_number, email, contact_email, phone, address,'
            . ' zip, city, country, note)'
            . ' VALUES (UNHEX(:id), :personType, :personNumber, :email, :contactEmail, :phone, :address,'
            . ' :zip, :city, :country, :note)'
        );
        $statement->execute([
            'id'              => Uuid::toHex($id),
            'personType'      => $person->getPersonType()->value,
            'personNumber'    => $person->getPersonNumber(),
            'email'           => $person->getEmail(),
            'contactEmail'    => $person->getContactEmail(),
            'phone'           => $person->getPhone(),
            'address'         => $person->getAddress(),
            'zip'             => $person->getZip(),
            'city'            => $person->getCity(),
            'country'         => $person->getCountry(),
            'note'            => $person->getNote(),
        ]);
    }

    /**
     * Updates the row of the general person.
     *
     * @param AbstractPerson $person The person to update.
     * @param string         $id     Id of the person (UUID).
     *
     * @throws RuntimeException When the stored person type differs.
     */
    private function updatePerson(AbstractPerson $person, string $id): void
    {
        $storedType = $this->findPersonType($id);
        if ($storedType !== null && $storedType !== $person->getPersonType()) {
            throw new RuntimeException('Die Personenart einer gespeicherten Person kann nicht geändert werden');
        }

        $statement = $this->connection()->prepare(
            'UPDATE person SET person_number = :personNumber, email = :email, contact_email = :contactEmail, phone = :phone,'
            . ' address = :address,'
            . ' zip = :zip, city = :city, country = :country, note = :note WHERE id = UNHEX(:id)'
        );
        $statement->execute([
            'personNumber'    => $person->getPersonNumber(),
            'email'           => $person->getEmail(),
            'contactEmail'    => $person->getContactEmail(),
            'phone'           => $person->getPhone(),
            'address'         => $person->getAddress(),
            'zip'             => $person->getZip(),
            'city'            => $person->getCity(),
            'country'         => $person->getCountry(),
            'note'            => $person->getNote(),
            'id'              => Uuid::toHex($id),
        ]);
    }

    /**
     * Writes the rows of a natural person and, where applicable, of a team
     * member including its guardianships.
     *
     * @param NaturalPerson $person The person to store.
     * @param string        $id     Id of the person (UUID).
     */
    private function saveNaturalPerson(NaturalPerson $person, string $id): void
    {
        $statement = $this->connection()->prepare(
            'INSERT INTO natural_person (person_id, first_name, last_name, birth_date)'
            . ' VALUES (UNHEX(:id), :firstName, :lastName, :birthDate)'
            . ' ON DUPLICATE KEY UPDATE first_name = VALUES(first_name), last_name = VALUES(last_name),'
            . ' birth_date = VALUES(birth_date)'
        );
        $statement->execute([
            'id'        => Uuid::toHex($id),
            'firstName' => $person->getFirstName(),
            'lastName'  => $person->getLastName(),
            'birthDate' => $person->getBirthDate()?->format('Y-m-d'),
        ]);

        if (!$person instanceof TeamMember) {
            // The person is no longer a team member: drop the specialised row,
            // its guardianships are removed by the cascading foreign key.
            $this->connection()->prepare('DELETE FROM team_member WHERE person_id = UNHEX(:id)')->execute(['id' => Uuid::toHex($id)]);

            return;
        }

        $statement = $this->connection()->prepare(
            'INSERT INTO team_member (person_id, ahv_number, sex, nationality, mother_tongue, js_number, license_number, photo_consent, license_type, license_stated_by,'
            . ' license_stated_at, license_applied_at, license_applied_by)'
            . ' VALUES (UNHEX(:id), :ahvNumber, :sex, :nationality, :motherTongue, :jsNumber, :licenseNumber, :photoConsent, :license_type, UNHEX(:statedBy), :statedAt,'
            . ' :appliedAt, UNHEX(:appliedBy))'
            . ' ON DUPLICATE KEY UPDATE ahv_number = VALUES(ahv_number), sex = VALUES(sex), nationality = VALUES(nationality),'
            . ' mother_tongue = VALUES(mother_tongue), js_number = VALUES(js_number), license_number = VALUES(license_number),'
            . ' photo_consent = VALUES(photo_consent), license_type = VALUES(license_type), license_stated_by = VALUES(license_stated_by),'
            . ' license_stated_at = VALUES(license_stated_at), license_applied_at = VALUES(license_applied_at),'
            . ' license_applied_by = VALUES(license_applied_by)'
        );
        $history = $person->getLicenseHistory();
        $statement->execute([
            'id'           => Uuid::toHex($id),
            'ahvNumber'    => $person->getAhvNumber(),
            'sex'          => $person->getSex(),
            'nationality'  => $person->getNationality(),
            'motherTongue' => $person->getMotherTongue(),
            'jsNumber'     => $person->getJsNumber(),
            'licenseNumber' => $person->getLicenseNumber(),
            'photoConsent' => $person->hasPhotoConsent() ? 1 : 0,
            'license_type' => $person->getLicense()?->value,
            'statedBy'     => $history['statedBy'] === null ? null : Uuid::toHex($history['statedBy']),
            'statedAt'     => $history['statedAt'],
            'appliedAt'    => $history['appliedAt'],
            'appliedBy'    => $history['appliedBy'] === null ? null : Uuid::toHex($history['appliedBy']),
        ]);

        $this->replaceGuardianships($id, array_keys($person->getGuardians()), $person->getUnconfirmedGuardianMarks());
    }

    /**
     * Writes the row of a legal person.
     *
     * @param LegalPerson $person The person to store.
     * @param string      $id     Id of the person (UUID).
     */
    private function saveLegalPerson(LegalPerson $person, string $id): void
    {
        $statement = $this->connection()->prepare(
            'INSERT INTO legal_person (person_id, name, contact_first_name, contact_last_name, support)'
            . ' VALUES (UNHEX(:id), :name, :contactFirstName, :contactLastName, :support)'
            . ' ON DUPLICATE KEY UPDATE name = VALUES(name), contact_first_name = VALUES(contact_first_name),'
            . ' contact_last_name = VALUES(contact_last_name), support = VALUES(support)'
        );
        $statement->execute([
            'id'               => Uuid::toHex($id),
            'name'             => $person->getName(),
            'contactFirstName' => $person->getContactFirstName(),
            'contactLastName'  => $person->getContactLastName(),
            'support'          => $person->getSupport(),
        ]);
    }

    /**
     * Replaces the guardianships of a team member.
     *
     * @param string               $childId     Id of the team member (UUID).
     * @param array<int, string>   $guardianIds Ids of the guardians (UUIDs).
     * @param array<int, string>   $unconfirmed Of these, the ids whose new link waits for a confirmation (lower case).
     */
    private function replaceGuardianships(string $childId, array $guardianIds, array $unconfirmed = []): void
    {
        $wanted = [];
        foreach ($guardianIds as $guardianId) {
            $wanted[Uuid::toHex((string) $guardianId)] = !in_array(strtolower((string) $guardianId), $unconfirmed, true);
        }
        $select = $this->connection()->prepare('SELECT HEX(guardian_id) FROM guardianship WHERE child_id = UNHEX(:childId)');
        $select->execute(['childId' => Uuid::toHex($childId)]);
        $stored = [];
        $delete = $this->connection()->prepare('DELETE FROM guardianship WHERE child_id = UNHEX(:childId) AND guardian_id = UNHEX(:guardianId)');
        $kept   = array_change_key_case($wanted, CASE_LOWER);
        foreach ($select->fetchAll(\PDO::FETCH_COLUMN) as $hex) {
            if (isset($kept[strtolower((string) $hex)])) {
                // A link that stays keeps its confirmation.
                $stored[strtolower((string) $hex)] = true;
            } else {
                $delete->execute(['childId' => Uuid::toHex($childId), 'guardianId' => $hex]);
            }
        }
        $insert = $this->connection()->prepare(
            'INSERT INTO guardianship (child_id, guardian_id, confirmed_at) VALUES (UNHEX(:childId), UNHEX(:guardianId), :confirmed)'
        );
        foreach ($wanted as $hex => $confirmed) {
            if (!isset($stored[strtolower((string) $hex)])) {
                $insert->execute(['childId' => Uuid::toHex($childId), 'guardianId' => $hex, 'confirmed' => $confirmed ? gmdate('Y-m-d H:i:s') : null]);
            }
        }
    }

    /**
     * Returns the guardians of a child whose link still waits for the confirmation of the office.
     *
     * @param string $childId Id of the team member (UUID).
     *
     * @return array<int, string> Ids of the guardians.
     */
    public function findUnconfirmedGuardianIds(string $childId): array
    {
        $statement = $this->connection()->prepare(
            'SELECT guardian_id FROM guardianship WHERE child_id = UNHEX(:childId) AND confirmed_at IS NULL'
        );
        $statement->execute(['childId' => Uuid::toHex($childId)]);

        return array_map(Uuid::fromBinary(...), $statement->fetchAll(\PDO::FETCH_COLUMN));
    }

    /**
     * Confirms the link between a child and a guardian.
     *
     * @param string $childId    Id of the team member (UUID).
     * @param string $guardianId Id of the guardian (UUID).
     * @param string $actorId    Id of who confirms.
     *
     * @return bool False when there is no unconfirmed link.
     */
    public function confirmGuardianship(string $childId, string $guardianId, string $actorId): bool
    {
        $statement = $this->connection()->prepare(
            'UPDATE guardianship SET confirmed_at = :now, confirmed_by = UNHEX(:actor)'
            . ' WHERE child_id = UNHEX(:childId) AND guardian_id = UNHEX(:guardianId) AND confirmed_at IS NULL'
        );
        $statement->execute([
            'now' => gmdate('Y-m-d H:i:s'), 'actor' => Uuid::toHex($actorId),
            'childId' => Uuid::toHex($childId), 'guardianId' => Uuid::toHex($guardianId),
        ]);

        return $statement->rowCount() === 1;
    }

    /**
     * Turns a database row into the matching model object.
     *
     * @param array<string, mixed> $row Row as returned by the select above.
     *
     * @return AbstractPerson The hydrated person.
     */
    protected function hydrate(array $row): AbstractPerson
    {
        $personType = PersonType::from((string) $row['person_type']);

        if ($personType === PersonType::LEGAL) {
            $person = new LegalPerson();
            $this->hydrateCommon($person, $row);
            $person->setName(self::asString($row['name'] ?? null));
            $person->setContactFirstName(self::asString($row['contact_first_name'] ?? null));
            $person->setContactLastName(self::asString($row['contact_last_name'] ?? null));
            $person->setSupport(self::asString($row['support'] ?? null));

            return $person;
        }

        $person = ($row['team_member_id'] ?? null) !== null ? new TeamMember() : new NaturalPerson();
        $this->hydrateCommon($person, $row);
        $person->setFirstName(self::asString($row['first_name'] ?? null));
        $person->setLastName(self::asString($row['last_name'] ?? null));
        $person->setBirthDate(self::asString($row['birth_date'] ?? null));

        if ($person instanceof TeamMember) {
            $person->setAhvNumber(self::asString($row['ahv_number'] ?? null));
            $person->setSex(self::asString($row['sex'] ?? null));
            $person->setNationality(self::asString($row['nationality'] ?? null));
            $person->setMotherTongue(self::asString($row['mother_tongue'] ?? null));
            $person->setJsNumber(self::asString($row['js_number'] ?? null));
            $person->setLicenseNumber(self::asString($row['license_number'] ?? null));
            // Photo consent applies to minors only; for members who have come
            // of age the stored flag is not carried over.
            $person->setPhotoConsent($person->isMinor() && (int) ($row['photo_consent'] ?? 0) === 1);
            $person->setLicense(self::asString($row['license_type'] ?? null));
            $toUuid = static fn (mixed $binary): ?string => $binary === null ? null : Uuid::fromBinary((string) $binary);
            $person->restoreLicenseHistory(
                $toUuid($row['license_stated_by'] ?? null),
                self::asString($row['license_stated_at'] ?? null),
                self::asString($row['license_applied_at'] ?? null),
                $toUuid($row['license_applied_by'] ?? null)
            );
        }

        return $person;
    }

    /**
     * Copies the columns of the general person into the model.
     *
     * @param AbstractPerson       $person The person to fill.
     * @param array<string, mixed> $row    Row as returned by the select above.
     */
    private function hydrateCommon(AbstractPerson $person, array $row): void
    {
        $person->setId(Uuid::fromBinary((string) $row['id']));
        $person->setPersonNumber(self::asString($row['person_number'] ?? null));
        $person->setCountry(self::asString($row['country'] ?? null));
        $person->setEmail(self::asString($row['email'] ?? null));
        $person->setContactEmail(self::asString($row['contact_email'] ?? null));
        $person->setPhone(self::asString($row['phone'] ?? null));
        $person->setAddress(self::asString($row['address'] ?? null));
        $person->setZip(self::asString($row['zip'] ?? null));
        $person->setCity(self::asString($row['city'] ?? null));
        $person->setNote(self::asString($row['note'] ?? null));
    }

    /**
     * Casts a database value to a nullable string.
     *
     * @param mixed $value Raw value.
     *
     * @return string|null The value as string, or null.
     */
    private static function asString(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }
}
