<?php

declare(strict_types=1);

namespace Clubhuesli\Tests\Fake;

use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Model\AbstractPerson;
use Clubhuesli\Model\NaturalPerson;
use Clubhuesli\Model\PersonType;
use Clubhuesli\Model\TeamMember;
use Clubhuesli\Uuid;

/**
 * Person DAO keeping its data in memory, used by the API tests so they run
 * without a database.
 */
final class InMemoryPersonDao extends PersonDao
{
    /** @var array<string, AbstractPerson> Stored persons, keyed by their id. */
    private array $persons = [];

    /** @var array<string, array<int, string>> Guardian ids, keyed by the id of the child. */
    private array $guardianships = [];

    /** @var array<string, array<string, true>> Unconfirmed guardians by child. */
    private array $unconfirmed = [];

    public function findUnconfirmedGuardianIds(string $childId): array
    {
        return array_keys($this->unconfirmed[$childId] ?? []);
    }

    public function confirmGuardianship(string $childId, string $guardianId, string $actorId): bool
    {
        if (!isset($this->unconfirmed[$childId][strtolower($guardianId)])) {
            return false;
        }
        unset($this->unconfirmed[$childId][strtolower($guardianId)]);

        return true;
    }

    /**
     * Builds the DAO without a connection.
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * {@inheritDoc}
     */
    public function updatePersonNumber(string $id, string $number): void
    {
        $this->persons[$id]->setPersonNumber($number);
    }

    /**
     * {@inheritDoc}
     */
    public function findActiveIds(): array
    {
        return array_keys($this->persons);
    }

    /**
     * {@inheritDoc}
     */
    public function findGuardianIds(): array
    {
        $ids = [];
        foreach ($this->guardianships as $childId => $guardianIds) {
            $child = $this->persons[$childId] ?? null;
            if ($child instanceof NaturalPerson && $child->isMinor()) {
                array_push($ids, ...array_values($guardianIds));
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * {@inheritDoc}
     */
    public function findAll(?string $search = null, ?PersonType $personType = null): array
    {
        $persons = array_values(array_filter(
            $this->persons,
            static function (AbstractPerson $person) use ($search, $personType): bool {
                if ($personType !== null && $person->getPersonType() !== $personType) {
                    return false;
                }
                if ($search === null || trim($search) === '') {
                    return true;
                }
                $haystack = mb_strtolower($person->getDisplayName() . ' ' . ($person->getEmail() ?? '') . ' ' . ($person->getPersonNumber() ?? ''));

                return str_contains($haystack, mb_strtolower(trim($search)));
            }
        ));

        usort(
            $persons,
            static fn (AbstractPerson $a, AbstractPerson $b): int => strcmp($a->getDisplayName(), $b->getDisplayName())
        );

        return $persons;
    }

    /**
     * {@inheritDoc}
     */
    public function find(string $id): ?AbstractPerson
    {
        $person = isset($this->persons[$id]) ? clone $this->persons[$id] : null;
        if ($person instanceof TeamMember && $person->isMinor()) {
            $person->setGuardians($this->findGuardiansOf($id));
        }

        return $person;
    }

    /**
     * {@inheritDoc}
     */
    public function findByPersonNumber(string $personNumber): ?AbstractPerson
    {
        foreach ($this->persons as $person) {
            if ($person->getPersonNumber() === $personNumber) {
                return $person;
            }
        }

        return null;
    }

    /**
     * {@inheritDoc}
     */
    public function findGuardiansOf(string $childId): array
    {
        $guardians = [];
        foreach ($this->guardianships[$childId] ?? [] as $guardianId) {
            $guardian = $this->persons[$guardianId] ?? null;
            if ($guardian instanceof NaturalPerson) {
                $guardians[] = $guardian;
            }
        }

        return $guardians;
    }

    /**
     * {@inheritDoc}
     */
    public function findChildrenOf(string $guardianId): array
    {
        $children = [];
        foreach ($this->guardianships as $childId => $guardianIds) {
            if (!in_array($guardianId, $guardianIds, true)) {
                continue;
            }
            $child = $this->persons[$childId] ?? null;
            if ($child !== null) {
                $children[] = ['id' => $childId, 'displayName' => $child->getDisplayName()];
            }
        }

        return $children;
    }

    /**
     * {@inheritDoc}
     */
    public function findPersonType(string $id): ?PersonType
    {
        return ($this->persons[$id] ?? null)?->getPersonType();
    }

    /**
     * {@inheritDoc}
     */
    public function save(AbstractPerson $person): string
    {
        $id = $person->getId();
        if ($id === null) {
            $id = Uuid::generate();
            $person->setId($id);
        }
        $this->persons[$id] = $person;

        if ($person instanceof TeamMember) {
            $former = $this->guardianships[$id] ?? [];
            $wanted = array_map('strval', array_keys($person->getGuardians()));
            foreach (array_diff($wanted, $former) as $guardianId) {
                if (in_array(strtolower($guardianId), $person->getUnconfirmedGuardianMarks(), true)) {
                    $this->unconfirmed[$id][strtolower($guardianId)] = true;
                }
            }
            foreach (array_diff($former, $wanted) as $guardianId) {
                unset($this->unconfirmed[$id][strtolower($guardianId)]);
            }
            $this->guardianships[$id] = $wanted;
        } else {
            unset($this->guardianships[$id]);
        }

        return $id;
    }

    /**
     * {@inheritDoc}
     */
    public function delete(string $id): bool
    {
        if (!isset($this->persons[$id])) {
            return false;
        }
        unset($this->persons[$id], $this->guardianships[$id]);
        foreach ($this->guardianships as $childId => $guardianIds) {
            $this->guardianships[$childId] = array_values(array_filter(
                $guardianIds,
                static fn (string $guardianId): bool => $guardianId !== $id
            ));
        }

        return true;
    }
}
