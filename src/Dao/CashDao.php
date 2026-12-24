<?php

declare(strict_types=1);

namespace Clubhuesli\Dao;

use Clubhuesli\Uuid;
use PDO;

/**
 * Database access for the team cash: treasurers, payment information, catalogue of fines, fines, payments and
 * expenses. Amounts are handed over in cents.
 */
class CashDao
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

    private function connection(): PDO
    {
        return $this->connection ??= Database::connection();
    }

    /** @return array<int, string> Ids of the treasurers of a team in a season. */
    public function treasurerIds(string $teamId, int $seasonId): array
    {
        $statement = $this->connection()->prepare('SELECT person_id FROM team_treasurer WHERE team_id = UNHEX(:team) AND season_id = :season');
        $statement->execute(['team' => Uuid::toHex($teamId), 'season' => $seasonId]);

        return array_map(static fn (string $id): string => Uuid::fromBinary($id), $statement->fetchAll(PDO::FETCH_COLUMN));
    }

    public function setTreasurer(string $teamId, int $seasonId, string $personId, bool $treasurer): void
    {
        $sql = $treasurer
            ? 'INSERT IGNORE INTO team_treasurer (team_id, season_id, person_id) VALUES (UNHEX(:team), :season, UNHEX(:person))'
            : 'DELETE FROM team_treasurer WHERE team_id = UNHEX(:team) AND season_id = :season AND person_id = UNHEX(:person)';
        $this->connection()->prepare($sql)->execute(['team' => Uuid::toHex($teamId), 'season' => $seasonId, 'person' => Uuid::toHex($personId)]);
    }

    public function paymentInfo(string $teamId): ?string
    {
        $statement = $this->connection()->prepare('SELECT payment_info FROM team_cash WHERE team_id = UNHEX(:team)');
        $statement->execute(['team' => Uuid::toHex($teamId)]);
        $value = $statement->fetchColumn();

        return $value === false ? null : $value;
    }

    public function savePaymentInfo(string $teamId, ?string $paymentInfo): void
    {
        $this->connection()->prepare(
            'INSERT INTO team_cash (team_id, payment_info) VALUES (UNHEX(:team), :info) ON DUPLICATE KEY UPDATE payment_info = VALUES(payment_info)'
        )->execute(['team' => Uuid::toHex($teamId), 'info' => $paymentInfo]);
    }

    /** @return array{balance: int, date: string|null} The balance taken over from SpielerPlus, in cents. */
    public function opening(string $teamId): array
    {
        $row = $this->rows('SELECT opening_balance, opening_date FROM team_cash WHERE team_id = UNHEX(:team)', $teamId)[0] ?? null;

        return $row === null ? ['balance' => 0, 'date' => null] : ['balance' => self::cents($row['opening_balance']), 'date' => $row['opening_date']];
    }

    public function saveOpening(string $teamId, int $balance, string $date): void
    {
        $this->connection()->prepare(
            'INSERT INTO team_cash (team_id, opening_balance, opening_date) VALUES (UNHEX(:team), :balance, :date)'
            . ' ON DUPLICATE KEY UPDATE opening_balance = VALUES(opening_balance), opening_date = VALUES(opening_date)'
        )->execute(['team' => Uuid::toHex($teamId), 'balance' => self::decimal($balance), 'date' => $date]);
    }

    /**
     * Marks an entry as cancelled; it stays stored.
     *
     * @param 'fines'|'payments'|'expenses' $kind Kind of the entry.
     */
    public function cancel(string $kind, string $teamId, string $entryId, string $cancelledBy, string $reason): void
    {
        $table = ['fines' => 'fine', 'payments' => 'fine_payment', 'expenses' => 'cash_expense'][$kind];
        $this->connection()->prepare(
            "UPDATE {$table} SET cancelled_by = UNHEX(:by), cancelled_at = UTC_TIMESTAMP(), cancel_reason = :reason"
            . ' WHERE id = UNHEX(:id) AND team_id = UNHEX(:team) AND cancelled_at IS NULL'
        )->execute(['by' => Uuid::toHex($cancelledBy), 'reason' => $reason, 'id' => Uuid::toHex($entryId), 'team' => Uuid::toHex($teamId)]);
    }

    /** @return array<int, array{id: string, label: string, amount: int, status: string}> The catalogue, by label. */
    public function fineTypes(string $teamId): array
    {
        return array_map(static fn (array $row): array => [
            'id' => Uuid::fromBinary($row['id']), 'label' => $row['label'], 'amount' => self::cents($row['amount']), 'status' => $row['status'],
        ], $this->rows('SELECT id, label, amount, status FROM fine_type WHERE team_id = UNHEX(:team) ORDER BY label', $teamId));
    }

    /** Stores a new or changed entry of the catalogue. */
    public function saveFineType(string $teamId, array $type): void
    {
        $this->connection()->prepare(
            'INSERT INTO fine_type (id, team_id, label, amount, status) VALUES (UNHEX(:id), UNHEX(:team), :label, :amount, :status)'
            . ' ON DUPLICATE KEY UPDATE label = VALUES(label), amount = VALUES(amount), status = VALUES(status)'
        )->execute([
            'id' => Uuid::toHex($type['id']), 'team' => Uuid::toHex($teamId), 'label' => $type['label'],
            'amount' => self::decimal($type['amount']), 'status' => $type['status'],
        ]);
    }

    /** @return array<int, array<string, mixed>> The fines of a team, oldest first. */
    public function fines(string $teamId): array
    {
        return array_map(static fn (array $row): array => [
            'id' => Uuid::fromBinary($row['id']), 'personId' => self::uuid($row['person_id']), 'fineTypeId' => self::uuid($row['fine_type_id']),
            'reason' => $row['reason'], 'amount' => self::cents($row['amount']), 'date' => $row['fine_date'],
            'eventId' => self::uuid($row['event_id']), 'comment' => $row['comment'], 'carriedOver' => (bool) $row['carried_over'],
        ] + self::cancellation($row), $this->rows('SELECT * FROM fine WHERE team_id = UNHEX(:team) ORDER BY fine_date, id', $teamId));
    }

    public function addFine(string $teamId, array $fine, string $createdBy): void
    {
        $this->connection()->prepare(
            'INSERT INTO fine (id, team_id, person_id, fine_type_id, reason, amount, fine_date, event_id, comment, carried_over, created_by)'
            . ' VALUES (UNHEX(:id), UNHEX(:team), UNHEX(:person), UNHEX(:type), :reason, :amount, :date, UNHEX(:event), :comment, :carried, UNHEX(:by))'
        )->execute([
            'id' => Uuid::toHex($fine['id']), 'team' => Uuid::toHex($teamId), 'person' => Uuid::toHex($fine['personId']),
            'type' => self::hex($fine['fineTypeId']), 'reason' => $fine['reason'], 'amount' => self::decimal($fine['amount']),
            'date' => $fine['date'], 'event' => self::hex($fine['eventId']), 'comment' => $fine['comment'], 'carried' => (int) ($fine['carriedOver'] ?? false), 'by' => Uuid::toHex($createdBy),
        ]);
    }

    /** @return array<int, array<string, mixed>> The payments of a team, oldest first. */
    public function payments(string $teamId): array
    {
        return array_map(static fn (array $row): array => [
            'id' => Uuid::fromBinary($row['id']), 'personId' => self::uuid($row['person_id']), 'amount' => self::cents($row['amount']),
            'date' => $row['paid_on'], 'method' => $row['method'], 'carriedOver' => (bool) $row['carried_over'],
        ] + self::cancellation($row), $this->rows('SELECT * FROM fine_payment WHERE team_id = UNHEX(:team) ORDER BY paid_on, id', $teamId));
    }

    public function addPayment(string $teamId, array $payment, string $createdBy): void
    {
        $this->connection()->prepare(
            'INSERT INTO fine_payment (id, team_id, person_id, amount, paid_on, method, carried_over, created_by)'
            . ' VALUES (UNHEX(:id), UNHEX(:team), UNHEX(:person), :amount, :date, :method, :carried, UNHEX(:by))'
        )->execute([
            'id' => Uuid::toHex($payment['id']), 'team' => Uuid::toHex($teamId), 'person' => Uuid::toHex($payment['personId']),
            'amount' => self::decimal($payment['amount']), 'date' => $payment['date'], 'method' => $payment['method'],
            'carried' => (int) ($payment['carriedOver'] ?? false), 'by' => Uuid::toHex($createdBy),
        ]);
    }

    /** @return array<int, array<string, mixed>> The expenses of a team, oldest first. */
    public function expenses(string $teamId): array
    {
        return array_map(static fn (array $row): array => [
            'id' => Uuid::fromBinary($row['id']), 'purpose' => $row['purpose'], 'amount' => self::cents($row['amount']),
            'date' => $row['spent_on'], 'method' => $row['method'], 'comment' => $row['comment'],
        ] + self::cancellation($row), $this->rows('SELECT * FROM cash_expense WHERE team_id = UNHEX(:team) ORDER BY spent_on, id', $teamId));
    }

    public function addExpense(string $teamId, array $expense, string $createdBy): void
    {
        $this->connection()->prepare(
            'INSERT INTO cash_expense (id, team_id, purpose, amount, spent_on, method, comment, created_by)'
            . ' VALUES (UNHEX(:id), UNHEX(:team), :purpose, :amount, :date, :method, :comment, UNHEX(:by))'
        )->execute([
            'id' => Uuid::toHex($expense['id']), 'team' => Uuid::toHex($teamId), 'purpose' => $expense['purpose'],
            'amount' => self::decimal($expense['amount']), 'date' => $expense['date'], 'method' => $expense['method'],
            'comment' => $expense['comment'], 'by' => Uuid::toHex($createdBy),
        ]);
    }

    /** @return array<int, string> Ids of the teams in whose cash a person has a fine or a payment. */
    public function teamIdsOfPerson(string $personId): array
    {
        $statement = $this->connection()->prepare(
            'SELECT team_id FROM fine WHERE person_id = UNHEX(:a) UNION SELECT team_id FROM fine_payment WHERE person_id = UNHEX(:b)'
        );
        $statement->execute(['a' => Uuid::toHex($personId), 'b' => Uuid::toHex($personId)]);

        return array_map(static fn (string $id): string => Uuid::fromBinary($id), $statement->fetchAll(PDO::FETCH_COLUMN));
    }

    /** Tells whether money was ever booked in the cash of a team. */
    public function hasEntries(string $teamId): bool
    {
        return $this->fines($teamId) !== [] || $this->payments($teamId) !== [] || $this->expenses($teamId) !== [];
    }

    /** Removes the reference to a person and its comments before the person is deleted; the amounts stay. */
    public function forgetPerson(string $personId): void
    {
        foreach (['UPDATE fine SET person_id = NULL, comment = NULL, cancel_reason = IF(cancelled_at IS NULL, NULL, \'-\') WHERE person_id = UNHEX(:person)',
            'UPDATE fine_payment SET person_id = NULL, cancel_reason = IF(cancelled_at IS NULL, NULL, \'-\') WHERE person_id = UNHEX(:person)'] as $sql) {
            $this->connection()->prepare($sql)->execute(['person' => Uuid::toHex($personId)]);
        }
    }

    /** @return array{cancelled: bool, cancelReason: string|null} */
    private static function cancellation(array $row): array
    {
        return ['cancelled' => $row['cancelled_at'] !== null, 'cancelReason' => $row['cancel_reason']];
    }

    /** @return array<int, array<string, mixed>> */
    private function rows(string $sql, string $teamId): array
    {
        $statement = $this->connection()->prepare($sql);
        $statement->execute(['team' => Uuid::toHex($teamId)]);

        return $statement->fetchAll();
    }

    private static function uuid(?string $binary): ?string
    {
        return $binary === null ? null : Uuid::fromBinary($binary);
    }

    private static function hex(?string $uuid): ?string
    {
        return $uuid === null ? null : Uuid::toHex($uuid);
    }

    private static function cents(string $decimal): int
    {
        return (int) round((float) $decimal * 100);
    }

    private static function decimal(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
