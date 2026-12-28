<?php

declare(strict_types=1);

namespace Clubhuesli\Dao;

use Clubhuesli\Model\JsOffer;
use Clubhuesli\Uuid;
use PDO;

/**
 * Database access for the «Jugend+Sport» offers, their courses and the persons left out.
 */
class JsOfferDao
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
     * Returns all offers with their teams, the latest start first.
     *
     * @return array<int, JsOffer> The offers.
     */
    public function findAll(): array
    {
        $rows = $this->connection()->query('SELECT * FROM js_offer ORDER BY start_date DESC, name')->fetchAll();

        return array_map(fn (array $row): JsOffer => $this->hydrate($row), $rows);
    }

    /**
     * Finds an offer by id.
     *
     * @param string $id Id of the offer (UUID).
     *
     * @return JsOffer|null The offer, or null when it does not exist.
     */
    public function find(string $id): ?JsOffer
    {
        if (!Uuid::isValid($id)) {
            return null;
        }
        $statement = $this->connection()->prepare('SELECT * FROM js_offer WHERE id = UNHEX(:id)');
        $statement->execute(['id' => Uuid::toHex($id)]);
        $row = $statement->fetch();

        return $row === false ? null : $this->hydrate($row);
    }

    /**
     * Tells whether an offer belongs to a season.
     *
     * @param int $seasonId Id of the season.
     *
     * @return bool True when the season is used.
     */
    public function existsForSeason(int $seasonId): bool
    {
        $statement = $this->connection()->prepare('SELECT 1 FROM js_offer WHERE season_id = :id LIMIT 1');
        $statement->execute(['id' => $seasonId]);

        return $statement->fetchColumn() !== false;
    }

    /**
     * Inserts or updates an offer together with its teams. The exclusions of a team that stays are kept.
     *
     * @param JsOffer $offer The offer; receives its id when inserted.
     */
    public function save(JsOffer $offer): void
    {
        $connection = $this->connection();
        $connection->beginTransaction();
        try {
            $insert   = $offer->id === null;
            $offer->id ??= Uuid::generate();
            $values   = [
                'id'           => Uuid::toHex($offer->id),
                'name'         => $offer->name,
                'seasonId'     => $offer->seasonId,
                'startDate'    => $offer->startDate,
                'endDate'      => $offer->endDate,
                'userGroup'    => $offer->userGroup,
                'offerNumber'  => $offer->offerNumber,
                'status'       => $offer->status,
                'registeredAt' => $offer->registeredAt,
                'registeredBy' => $offer->registeredBy === null ? null : Uuid::toHex($offer->registeredBy),
                'closedAt'     => $offer->closedAt,
                'closedBy'     => $offer->closedBy === null ? null : Uuid::toHex($offer->closedBy),
            ];
            $connection->prepare($insert
                ? 'INSERT INTO js_offer (id, name, season_id, start_date, end_date, user_group, offer_number, status,'
                    . ' registered_at, registered_by, closed_at, closed_by) VALUES (UNHEX(:id), :name, :seasonId, :startDate, :endDate,'
                    . ' :userGroup, :offerNumber, :status, :registeredAt, UNHEX(:registeredBy), :closedAt, UNHEX(:closedBy))'
                : 'UPDATE js_offer SET name = :name, season_id = :seasonId, start_date = :startDate, end_date = :endDate,'
                    . ' user_group = :userGroup, offer_number = :offerNumber, status = :status,'
                    . ' registered_at = :registeredAt, registered_by = UNHEX(:registeredBy),'
                    . ' closed_at = :closedAt, closed_by = UNHEX(:closedBy) WHERE id = UNHEX(:id)')
                ->execute($values);

            foreach (array_diff($this->teamIdsOf($offer->id), $offer->teamIds) as $teamId) {
                $connection->prepare('DELETE FROM js_course WHERE offer_id = UNHEX(:offer) AND group_id = UNHEX(:team)')
                    ->execute(['offer' => Uuid::toHex($offer->id), 'team' => Uuid::toHex($teamId)]);
            }
            foreach ($offer->teamIds as $teamId) {
                $connection->prepare('INSERT IGNORE INTO js_course (offer_id, group_id) VALUES (UNHEX(:offer), UNHEX(:team))')
                    ->execute(['offer' => Uuid::toHex($offer->id), 'team' => Uuid::toHex($teamId)]);
            }
            $connection->commit();
        } catch (\Throwable $exception) {
            $connection->rollBack();
            throw $exception;
        }
    }

    /**
     * Deletes an offer; its courses and exclusions go with it.
     *
     * @param string $id Id of the offer (UUID).
     */
    public function delete(string $id): void
    {
        $this->connection()->prepare('DELETE FROM js_offer WHERE id = UNHEX(:id)')->execute(['id' => Uuid::toHex($id)]);
    }

    /**
     * Returns the persons left out of a course.
     *
     * @param string $offerId Id of the offer.
     * @param string $teamId  Id of the team.
     *
     * @return array<int, string> Ids of the persons.
     */
    public function findExcluded(string $offerId, string $teamId): array
    {
        $statement = $this->connection()->prepare(
            'SELECT person_id FROM js_exclusion WHERE offer_id = UNHEX(:offer) AND group_id = UNHEX(:team)'
        );
        $statement->execute(['offer' => Uuid::toHex($offerId), 'team' => Uuid::toHex($teamId)]);

        return array_map(static fn ($value): string => Uuid::fromBinary((string) $value), $statement->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Leaves a person out of a course or takes it in again.
     *
     * @param string $offerId  Id of the offer.
     * @param string $teamId   Id of the team.
     * @param string $personId Id of the person.
     * @param bool   $included Whether the person takes part.
     */
    public function setIncluded(string $offerId, string $teamId, string $personId, bool $included): void
    {
        $sql = $included
            ? 'DELETE FROM js_exclusion WHERE offer_id = UNHEX(:offer) AND group_id = UNHEX(:team) AND person_id = UNHEX(:person)'
            : 'INSERT IGNORE INTO js_exclusion (offer_id, group_id, person_id) VALUES (UNHEX(:offer), UNHEX(:team), UNHEX(:person))';
        $this->connection()->prepare($sql)->execute([
            'offer'  => Uuid::toHex($offerId),
            'team'   => Uuid::toHex($teamId),
            'person' => Uuid::toHex($personId),
        ]);
    }

    /**
     * @return array<int, string> Ids of the teams of an offer.
     */
    private function teamIdsOf(string $offerId): array
    {
        $statement = $this->connection()->prepare('SELECT group_id FROM js_course WHERE offer_id = UNHEX(:id)');
        $statement->execute(['id' => Uuid::toHex($offerId)]);

        return array_map(static fn ($value): string => Uuid::fromBinary((string) $value), $statement->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Builds an offer from a database row.
     *
     * @param array<string, mixed> $row The row.
     *
     * @return JsOffer The offer.
     */
    private function hydrate(array $row): JsOffer
    {
        $offer               = new JsOffer();
        $offer->id           = Uuid::fromBinary((string) $row['id']);
        $offer->name         = (string) $row['name'];
        $offer->seasonId     = (int) $row['season_id'];
        $offer->startDate    = (string) $row['start_date'];
        $offer->endDate      = (string) $row['end_date'];
        $offer->userGroup    = (int) $row['user_group'];
        $offer->offerNumber  = $row['offer_number'] === null ? null : (string) $row['offer_number'];
        $offer->status       = (string) $row['status'];
        $offer->registeredAt = $row['registered_at'] === null ? null : (string) $row['registered_at'];
        $offer->registeredBy = $row['registered_by'] === null ? null : Uuid::fromBinary((string) $row['registered_by']);
        $offer->closedAt     = $row['closed_at'] === null ? null : (string) $row['closed_at'];
        $offer->closedBy     = $row['closed_by'] === null ? null : Uuid::fromBinary((string) $row['closed_by']);
        $offer->teamIds      = $this->teamIdsOf($offer->id);

        return $offer;
    }

    /**
     * Returns the connection and opens the shared one on first use.
     *
     * @return PDO The connection.
     */
    private function connection(): PDO
    {
        return $this->connection ??= Database::connection();
    }
}
