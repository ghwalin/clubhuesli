<?php

declare(strict_types=1);

namespace Clubhuesli\Dao;

use Clubhuesli\Uuid;
use PDO;

/**
 * Database access for the mandatory assignments: the number per season and team, and the override per season and player.
 */
class HelperQuotaDao
{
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
     * Returns the connection and opens the shared one on first use.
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
     * Returns the numbers of the teams of a season.
     *
     * @param int $seasonId Id of the season.
     *
     * @return array<string, int> Number of mandatory assignments, keyed by team id.
     */
    public function quotasOf(int $seasonId): array
    {
        $statement = $this->connection()->prepare('SELECT group_id, required_assignments FROM helper_quota WHERE season_id = :season');
        $statement->execute(['season' => $seasonId]);
        $quotas = [];
        foreach ($statement->fetchAll() as $row) {
            $quotas[Uuid::fromBinary($row['group_id'])] = (int) $row['required_assignments'];
        }

        return $quotas;
    }

    /**
     * Stores the number of a team; an existing value of the same season and team is replaced.
     *
     * @param int    $seasonId Id of the season.
     * @param string $groupId  Id of the team.
     * @param int    $required Number of mandatory assignments.
     */
    public function saveQuota(int $seasonId, string $groupId, int $required): void
    {
        $this->connection()->prepare(
            'INSERT INTO helper_quota (season_id, group_id, required_assignments) VALUES (:season, UNHEX(:group), :required)'
            . ' ON DUPLICATE KEY UPDATE required_assignments = VALUES(required_assignments)'
        )->execute(['season' => $seasonId, 'group' => Uuid::toHex($groupId), 'required' => $required]);
    }

    /**
     * Returns the overrides of a season.
     *
     * @param int $seasonId Id of the season.
     *
     * @return array<string, array{required: int, reason: string|null}> The overrides, keyed by person id.
     */
    public function overridesOf(int $seasonId): array
    {
        $statement = $this->connection()->prepare('SELECT person_id, required_assignments, reason FROM helper_quota_override WHERE season_id = :season');
        $statement->execute(['season' => $seasonId]);
        $overrides = [];
        foreach ($statement->fetchAll() as $row) {
            $overrides[Uuid::fromBinary($row['person_id'])] = ['required' => (int) $row['required_assignments'], 'reason' => $row['reason']];
        }

        return $overrides;
    }

    /**
     * Stores the override of a player; an existing one of the same season and player is replaced.
     *
     * @param int         $seasonId Id of the season.
     * @param string      $personId Id of the player.
     * @param int         $required Number of mandatory assignments, 0 = exempt.
     * @param string|null $reason   Reason, at most 200 characters.
     */
    public function saveOverride(int $seasonId, string $personId, int $required, ?string $reason): void
    {
        $this->connection()->prepare(
            'INSERT INTO helper_quota_override (season_id, person_id, required_assignments, reason) VALUES (:season, UNHEX(:person), :required, :reason)'
            . ' ON DUPLICATE KEY UPDATE required_assignments = VALUES(required_assignments), reason = VALUES(reason)'
        )->execute(['season' => $seasonId, 'person' => Uuid::toHex($personId), 'required' => $required, 'reason' => $reason]);
    }

    /**
     * Removes the override of a player.
     *
     * @param int    $seasonId Id of the season.
     * @param string $personId Id of the player.
     *
     * @return bool True when an override was removed.
     */
    public function deleteOverride(int $seasonId, string $personId): bool
    {
        $statement = $this->connection()->prepare('DELETE FROM helper_quota_override WHERE season_id = :season AND person_id = UNHEX(:person)');
        $statement->execute(['season' => $seasonId, 'person' => Uuid::toHex($personId)]);

        return $statement->rowCount() > 0;
    }
}
