<?php

declare(strict_types=1);

namespace Clubhuesli\Tests\Fake;

use Clubhuesli\Dao\InvalidEmailDao;
use Clubhuesli\Dao\PersonDao;

/**
 * The marks of invalid addresses in memory.
 */
class InMemoryInvalidEmailDao extends InvalidEmailDao
{
    /** @var array<string, true> Marked addresses as keys. */
    private array $marked = [];

    /**
     * @param PersonDao $persons Persons, to drop the marks of addresses nobody has any more.
     */
    public function __construct(private readonly PersonDao $persons)
    {
    }

    /**
     * {@inheritDoc}
     */
    public function all(): array
    {
        $used = [];
        foreach ($this->persons->findAll() as $person) {
            $used[mb_strtolower((string) $person->getEmail())]        = true;
            $used[mb_strtolower((string) $person->getContactEmail())] = true;
        }

        return $this->marked = array_intersect_key($this->marked, $used);
    }

    /**
     * {@inheritDoc}
     */
    public function mark(string $address, string $personId): void
    {
        $this->marked[mb_strtolower($address)] = true;
    }

    /**
     * {@inheritDoc}
     */
    public function unmark(string $address): void
    {
        unset($this->marked[mb_strtolower($address)]);
    }
}
