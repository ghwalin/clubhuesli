<?php

declare(strict_types=1);

namespace Clubhuesli\Tests\Fake;

/**
 * What the acceptance tests need of the token DAO besides the real one: ageing and counting tokens.
 */
interface TokenFixture
{
    /**
     * Moves the creation and the expiry of the tokens of a person into the past.
     *
     * @param string $personId Id of the person.
     * @param int    $hours    Hours to move.
     */
    public function age(string $personId, int $hours): void;

    /**
     * Counts the tokens of a person that are still open (not used).
     *
     * @param string $personId Id of the person.
     *
     * @return int The number of unused tokens.
     */
    public function countOpen(string $personId): int;
}
