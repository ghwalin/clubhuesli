<?php

declare(strict_types=1);

namespace Clubhuesli\Behat\Mysql;

use Clubhuesli\Dao\AccountTokenDao;
use Clubhuesli\Tests\Fake\TokenFixture;
use Clubhuesli\Uuid;
use PDO;

/**
 * Real token DAO (MySQL) with the set-up methods of the acceptance tests.
 */
final class MysqlAccountTokenDao extends AccountTokenDao implements TokenFixture
{
    /**
     * @param PDO $pdo Connection to the test database.
     */
    public function __construct(private readonly PDO $pdo)
    {
        parent::__construct($pdo);
    }

    /**
     * {@inheritDoc}
     */
    public function age(string $personId, int $hours): void
    {
        $this->pdo
            ->prepare(
                'UPDATE account_token SET gueltig_bis = DATE_SUB(gueltig_bis, INTERVAL :hours HOUR),'
                . ' erstellt_am = DATE_SUB(erstellt_am, INTERVAL :hours2 HOUR) WHERE person_id = UNHEX(:person)'
            )
            ->execute(['hours' => $hours, 'hours2' => $hours, 'person' => Uuid::toHex($personId)]);
    }

    /**
     * {@inheritDoc}
     */
    public function countOpen(string $personId): int
    {
        $statement = $this->pdo->prepare(
            'SELECT COUNT(*) FROM account_token WHERE person_id = UNHEX(:person) AND verwendet_am IS NULL'
        );
        $statement->execute(['person' => Uuid::toHex($personId)]);

        return (int) $statement->fetchColumn();
    }
}
