<?php

declare(strict_types=1);

namespace Clubhuesli\Dao;

use Clubhuesli\Uuid;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * Database access for the self-registrations of helpers (table `registration`): the data of a person that waits
 * for the confirmation of its e-mail address, and, after the confirmation, the link to the person that was created.
 *
 * Only the hash of the token is stored. All times are UTC. A registration is an array with the keys `id`,
 * `tokenHash`, `firstName`, `lastName`, `email`, `phone`, `validUntil` (DateTimeImmutable), `createdAt`
 * (DateTimeImmutable), `usedAt` (DateTimeImmutable or null) and `personId` (or null).
 */
class RegistrationDao
{
    /** Format of a stored date and time. */
    private const FORMAT = 'Y-m-d H:i:s';

    /** Columns of a registration. */
    private const SELECT = 'SELECT HEX(id) AS id, token_hash, first_name, last_name, email, phone, valid_until, created_at,'
        . ' used_at, HEX(person_id) AS person_id, consent_at, consent_version, last_activity_at, warned_at, anonymized_at FROM registration';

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
     * Returns the connection.
     *
     * @return PDO The connection.
     */
    private function connection(): PDO
    {
        return $this->connection ??= Database::connection();
    }

    /**
     * Stores a registration that waits for its confirmation.
     *
     * @param array{firstName: string, lastName: string, email: string, phone: string, consentVersion?: string} $data The data of the person and the version of the consent text.
     * @param string                                                                   $tokenHash  SHA-256 of the token (hex).
     * @param DateTimeImmutable                                                        $validUntil Expiry of the link.
     *
     * @return string The id (UUIDv7).
     */
    public function add(array $data, string $tokenHash, DateTimeImmutable $validUntil): string
    {
        $id = Uuid::generate();
        $this->connection()->prepare(
            'INSERT INTO registration (id, token_hash, first_name, last_name, email, phone, valid_until, created_at,'
            . ' consent_at, consent_version) VALUES (UNHEX(:id), :hash, :firstName, :lastName, :email, :phone, :validUntil,'
            . ' :createdAt, :consentAt, :consentVersion)'
        )->execute([
            'id'         => Uuid::toHex($id),
            'hash'       => $tokenHash,
            'firstName'  => $data['firstName'],
            'lastName'   => $data['lastName'],
            'email'      => mb_strtolower($data['email']),
            'phone'      => $data['phone'],
            'validUntil' => $validUntil->setTimezone(new DateTimeZone('UTC'))->format(self::FORMAT),
            'createdAt'  => gmdate(self::FORMAT),
            'consentAt'  => isset($data['consentVersion']) ? gmdate(self::FORMAT) : null,
            'consentVersion' => $data['consentVersion'] ?? null,
        ]);

        return $id;
    }

    /**
     * Finds a registration by the hash of its token.
     *
     * @param string $tokenHash SHA-256 of the token (hex).
     *
     * @return array<string, mixed>|null The registration, or null when it is unknown.
     */
    public function findByHash(string $tokenHash): ?array
    {
        $statement = $this->connection()->prepare(self::SELECT . ' WHERE token_hash = :hash');
        $statement->execute(['hash' => $tokenHash]);
        $row = $statement->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    /**
     * Removes the open registrations of a person (same address and name), so that only the newest link works.
     *
     * @param string $email     E-mail address.
     * @param string $firstName First name.
     * @param string $lastName  Last name.
     */
    public function discardOpen(string $email, string $firstName, string $lastName): void
    {
        $this->connection()->prepare(
            'DELETE FROM registration WHERE email = :email AND first_name = :firstName AND last_name = :lastName AND used_at IS NULL'
        )->execute(['email' => mb_strtolower($email), 'firstName' => $firstName, 'lastName' => $lastName]);
    }

    /**
     * Marks a registration as used. This succeeds only once, also when two requests race.
     *
     * @param string $id Id of the registration (UUID).
     *
     * @return bool True when this call used it.
     */
    public function markUsed(string $id): bool
    {
        $statement = $this->connection()->prepare(
            'UPDATE registration SET used_at = :now WHERE id = UNHEX(:id) AND used_at IS NULL'
        );
        $statement->execute(['now' => gmdate(self::FORMAT), 'id' => Uuid::toHex($id)]);

        return $statement->rowCount() > 0;
    }

    /**
     * Makes a used registration usable again (when creating the person failed).
     *
     * @param string $id Id of the registration (UUID).
     */
    public function release(string $id): void
    {
        $this->connection()->prepare('UPDATE registration SET used_at = NULL WHERE id = UNHEX(:id)')
            ->execute(['id' => Uuid::toHex($id)]);
    }

    /**
     * Remembers the person that was created from a registration; this marks it as self-registered.
     *
     * @param string $id       Id of the registration (UUID).
     * @param string $personId Id of the person (UUID).
     */
    public function linkPerson(string $id, string $personId): void
    {
        $this->connection()->prepare('UPDATE registration SET person_id = UNHEX(:person) WHERE id = UNHEX(:id)')
            ->execute(['person' => Uuid::toHex($personId), 'id' => Uuid::toHex($id)]);
    }

    /**
     * Returns the ids of all self-registered persons.
     *
     * @return array<int, string> The ids (UUID).
     */
    public function selfRegisteredIds(): array
    {
        $rows = $this->connection()->query('SELECT HEX(person_id) FROM registration WHERE person_id IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN);

        return array_map(static fn (mixed $hex): string => Uuid::fromBinary((string) hex2bin((string) $hex)), $rows);
    }

    /**
     * Lists the self-registered persons whose data has not been anonymized yet.
     *
     * @return array<int, array<string, mixed>> The registrations that created a person.
     */
    public function findSelfRegistered(): array
    {
        $statement = $this->connection()->query(self::SELECT . ' WHERE person_id IS NOT NULL AND anonymized_at IS NULL');

        return array_map($this->hydrate(...), $statement === false ? [] : $statement->fetchAll());
    }

    /**
     * Remembers a sign-in of a self-registered person (resets the retention time and an open warning).
     *
     * @param string $personId Id of the person.
     */
    public function touchActivity(string $personId): void
    {
        $this->connection()->prepare(
            'UPDATE registration SET last_activity_at = :now, warned_at = NULL WHERE person_id = UNHEX(:person) AND anonymized_at IS NULL'
        )->execute(['now' => gmdate(self::FORMAT), 'person' => Uuid::toHex($personId)]);
    }

    /**
     * Sets or clears the mark that the warning mail was sent.
     *
     * @param string $id     Id of the registration.
     * @param bool   $warned True when the warning was sent now, false to clear the mark.
     */
    public function markWarned(string $id, bool $warned): void
    {
        $this->connection()->prepare('UPDATE registration SET warned_at = :at WHERE id = UNHEX(:id)')
            ->execute(['at' => $warned ? gmdate(self::FORMAT) : null, 'id' => Uuid::toHex($id)]);
    }

    /**
     * Deletes the personal data of a registration (name, address, phone); the row stays as proof of the consent.
     *
     * @param string $id Id of the registration.
     */
    public function anonymize(string $id): void
    {
        $this->connection()->prepare(
            "UPDATE registration SET first_name = 'Gelöscht', last_name = 'Helfer', phone = '',"
            . " email = CONCAT('anonym-', LOWER(HEX(id)), '@invalid.example'), anonymized_at = :now WHERE id = UNHEX(:id)"
        )->execute(['now' => gmdate(self::FORMAT), 'id' => Uuid::toHex($id)]);
    }

    /**
     * Deletes the registrations that are no longer needed: expired and never confirmed ones, and used ones without
     * a person. Registrations that created a person stay, they mark it as self-registered.
     *
     * @param DateTimeImmutable $before Registrations that expired before this moment are deleted.
     */
    public function purge(DateTimeImmutable $before): void
    {
        $this->connection()->prepare('DELETE FROM registration WHERE valid_until < :before AND person_id IS NULL')
            ->execute(['before' => $before->setTimezone(new DateTimeZone('UTC'))->format(self::FORMAT)]);
    }

    /**
     * Turns a row into a registration.
     *
     * @param array<string, mixed> $row The row.
     *
     * @return array<string, mixed> The registration.
     */
    private function hydrate(array $row): array
    {
        $utc = new DateTimeZone('UTC');

        return [
            'id'         => Uuid::fromBinary((string) hex2bin((string) $row['id'])),
            'tokenHash'  => (string) $row['token_hash'],
            'firstName'  => (string) $row['first_name'],
            'lastName'   => (string) $row['last_name'],
            'email'      => (string) $row['email'],
            'phone'      => (string) $row['phone'],
            'validUntil' => new DateTimeImmutable((string) $row['valid_until'], $utc),
            'createdAt'  => new DateTimeImmutable((string) $row['created_at'], $utc),
            'usedAt'     => $row['used_at'] === null ? null : new DateTimeImmutable((string) $row['used_at'], $utc),
            'consentAt'      => $row['consent_at'] === null ? null : new DateTimeImmutable((string) $row['consent_at'], $utc),
            'consentVersion' => $row['consent_version'] === null ? null : (string) $row['consent_version'],
            'lastActivityAt' => $row['last_activity_at'] === null ? null : new DateTimeImmutable((string) $row['last_activity_at'], $utc),
            'warnedAt'       => $row['warned_at'] === null ? null : new DateTimeImmutable((string) $row['warned_at'], $utc),
            'anonymizedAt'   => $row['anonymized_at'] === null ? null : new DateTimeImmutable((string) $row['anonymized_at'], $utc),
            'personId'   => $row['person_id'] === null ? null : Uuid::fromBinary((string) hex2bin((string) $row['person_id'])),
        ];
    }
}
