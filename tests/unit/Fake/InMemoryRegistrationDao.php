<?php

declare(strict_types=1);

namespace Clubhuesli\Tests\Fake;

use Clubhuesli\Dao\RegistrationDao;
use Clubhuesli\Uuid;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Registration DAO keeping its data in memory, used by the tests.
 */
final class InMemoryRegistrationDao extends RegistrationDao
{
    /** @var array<string, array<string, mixed>> Registrations by id. */
    private array $registrations = [];

    public function __construct()
    {
    }

    /**
     * {@inheritDoc}
     */
    public function add(array $data, string $tokenHash, DateTimeImmutable $validUntil): string
    {
        $id = Uuid::generate();
        $this->registrations[$id] = $data + [
            'id'         => $id,
            'tokenHash'  => $tokenHash,
            'validUntil' => $validUntil,
            'createdAt'  => new DateTimeImmutable('now', new DateTimeZone('UTC')),
            'usedAt'     => null,
            'personId'   => null,
            'consentAt'      => isset($data['consentVersion']) ? new DateTimeImmutable('now', new DateTimeZone('UTC')) : null,
            'consentVersion' => $data['consentVersion'] ?? null,
            'lastActivityAt' => null,
            'warnedAt'       => null,
            'anonymizedAt'   => null,
        ];
        $this->registrations[$id]['email'] = mb_strtolower($data['email']);

        return $id;
    }

    /**
     * {@inheritDoc}
     */
    public function findByHash(string $tokenHash): ?array
    {
        foreach ($this->registrations as $registration) {
            if ($registration['tokenHash'] === $tokenHash) {
                return $registration;
            }
        }

        return null;
    }

    /**
     * {@inheritDoc}
     */
    public function discardOpen(string $email, string $firstName, string $lastName): void
    {
        foreach ($this->registrations as $id => $registration) {
            if ($registration['email'] === mb_strtolower($email) && $registration['firstName'] === $firstName
                && $registration['lastName'] === $lastName && $registration['usedAt'] === null) {
                unset($this->registrations[$id]);
            }
        }
    }

    /**
     * {@inheritDoc}
     */
    public function markUsed(string $id): bool
    {
        if (!isset($this->registrations[$id]) || $this->registrations[$id]['usedAt'] !== null) {
            return false;
        }
        $this->registrations[$id]['usedAt'] = new DateTimeImmutable('now', new DateTimeZone('UTC'));

        return true;
    }

    /**
     * {@inheritDoc}
     */
    public function release(string $id): void
    {
        if (isset($this->registrations[$id])) {
            $this->registrations[$id]['usedAt'] = null;
        }
    }

    /**
     * {@inheritDoc}
     */
    public function linkPerson(string $id, string $personId): void
    {
        if (isset($this->registrations[$id])) {
            $this->registrations[$id]['personId'] = $personId;
        }
    }

    /**
     * {@inheritDoc}
     */
    public function selfRegisteredIds(): array
    {
        return array_values(array_filter(array_column($this->registrations, 'personId')));
    }

    /**
     * {@inheritDoc}
     */
    public function purge(DateTimeImmutable $before): void
    {
        foreach ($this->registrations as $id => $registration) {
            if ($registration['validUntil'] < $before && $registration['personId'] === null) {
                unset($this->registrations[$id]);
            }
        }
    }

    /**
     * Counts the registrations that wait for their confirmation.
     *
     * @return int The number of open registrations.
     */
    public function findSelfRegistered(): array
    {
        return array_values(array_filter(
            $this->registrations,
            static fn (array $registration): bool => $registration['personId'] !== null && $registration['anonymizedAt'] === null
        ));
    }

    public function touchActivity(string $personId): void
    {
        foreach ($this->registrations as $id => $registration) {
            if ($registration['personId'] === $personId && $registration['anonymizedAt'] === null) {
                $this->registrations[$id]['lastActivityAt'] = new DateTimeImmutable('now', new DateTimeZone('UTC'));
                $this->registrations[$id]['warnedAt'] = null;
            }
        }
    }

    public function markWarned(string $id, bool $warned): void
    {
        if (isset($this->registrations[$id])) {
            $this->registrations[$id]['warnedAt'] = $warned ? new DateTimeImmutable('now', new DateTimeZone('UTC')) : null;
        }
    }

    public function anonymize(string $id): void
    {
        if (isset($this->registrations[$id])) {
            $this->registrations[$id]['firstName'] = 'Gelöscht';
            $this->registrations[$id]['lastName'] = 'Helfer';
            $this->registrations[$id]['phone'] = '';
            $this->registrations[$id]['email'] = 'anonym-' . $id . '@invalid.example';
            $this->registrations[$id]['anonymizedAt'] = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        }
    }

    /**
     * Moves the dates of a registration back in time (for tests of the retention).
     *
     * @param string $personId Id of the person.
     * @param int    $days     Days to move back (sign-in, confirmation and warning).
     */
    public function ageActivity(string $personId, int $days): void
    {
        $shift = static fn (?DateTimeImmutable $at): ?DateTimeImmutable => $at?->sub(new DateInterval('P' . $days . 'D'));
        foreach ($this->registrations as $id => $registration) {
            if ($registration['personId'] === $personId) {
                $this->registrations[$id]['usedAt'] = $shift($registration['usedAt']);
                $this->registrations[$id]['lastActivityAt'] = $shift($registration['lastActivityAt']);
                $this->registrations[$id]['warnedAt'] = $shift($registration['warnedAt']);
            }
        }
    }

    public function countOpen(): int
    {
        return count(array_filter($this->registrations, static fn (array $registration): bool => $registration['usedAt'] === null));
    }

    /**
     * Lets every open link expire (test setup).
     *
     * @param int $hours Hours to move the expiry into the past.
     */
    public function age(int $hours): void
    {
        foreach ($this->registrations as $id => $registration) {
            $this->registrations[$id]['validUntil'] = $registration['validUntil']->sub(new DateInterval('PT' . $hours . 'H'));
        }
    }
}
