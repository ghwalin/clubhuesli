<?php

declare(strict_types=1);

namespace Clubhuesli\Tests\Fake;

use Clubhuesli\Dao\CashDao;

/**
 * Team cash in memory.
 */
final class InMemoryCashDao extends CashDao
{
    private array $treasurers = [];
    private array $infos = [];
    private array $types = [];
    private array $fines = [];
    private array $payments = [];
    private array $expenses = [];
    private array $openings = [];

    public function opening(string $teamId): array
    {
        return $this->openings[$teamId] ?? ['balance' => 0, 'date' => null];
    }

    public function saveOpening(string $teamId, int $balance, string $date): void
    {
        $this->openings[$teamId] = ['balance' => $balance, 'date' => $date];
    }

    public function cancel(string $kind, string $teamId, string $entryId, string $cancelledBy, string $reason): void
    {
        foreach ($this->{$kind}[$teamId] ?? [] as $index => $row) {
            if ($row['id'] === $entryId && !$row['cancelled']) {
                $this->{$kind}[$teamId][$index] = ['cancelled' => true, 'cancelReason' => $reason] + $row;
            }
        }
    }

    public function __construct()
    {
        parent::__construct(null);
    }

    public function treasurerIds(string $teamId, int $seasonId): array
    {
        return array_keys($this->treasurers["$teamId/$seasonId"] ?? []);
    }

    public function setTreasurer(string $teamId, int $seasonId, string $personId, bool $treasurer): void
    {
        unset($this->treasurers["$teamId/$seasonId"][$personId]);
        if ($treasurer) {
            $this->treasurers["$teamId/$seasonId"][$personId] = true;
        }
    }

    public function paymentInfo(string $teamId): ?string
    {
        return $this->infos[$teamId] ?? null;
    }

    public function savePaymentInfo(string $teamId, ?string $paymentInfo): void
    {
        $this->infos[$teamId] = $paymentInfo;
    }

    public function fineTypes(string $teamId): array
    {
        $types = array_values($this->types[$teamId] ?? []);
        usort($types, static fn (array $a, array $b): int => $a['label'] <=> $b['label']);

        return $types;
    }

    public function saveFineType(string $teamId, array $type): void
    {
        $this->types[$teamId][$type['id']] = $type;
    }

    public function fines(string $teamId): array
    {
        return self::byDate($this->fines[$teamId] ?? []);
    }

    public function addFine(string $teamId, array $fine, string $createdBy): void
    {
        $this->fines[$teamId][] = $fine + ['carriedOver' => false, 'cancelled' => false, 'cancelReason' => null];
    }

    public function payments(string $teamId): array
    {
        return self::byDate($this->payments[$teamId] ?? []);
    }

    public function addPayment(string $teamId, array $payment, string $createdBy): void
    {
        $this->payments[$teamId][] = $payment + ['carriedOver' => false, 'cancelled' => false, 'cancelReason' => null];
    }

    public function expenses(string $teamId): array
    {
        return self::byDate($this->expenses[$teamId] ?? []);
    }

    public function addExpense(string $teamId, array $expense, string $createdBy): void
    {
        $this->expenses[$teamId][] = $expense + ['cancelled' => false, 'cancelReason' => null];
    }

    public function teamIdsOfPerson(string $personId): array
    {
        $ids = [];
        foreach ([$this->fines, $this->payments] as $entries) {
            foreach ($entries as $teamId => $rows) {
                if (in_array($personId, array_column($rows, 'personId'), true)) {
                    $ids[$teamId] = true;
                }
            }
        }

        return array_keys($ids);
    }

    public function forgetPerson(string $personId): void
    {
        foreach ($this->fines as &$rows) {
            foreach ($rows as &$row) {
                if ($row['personId'] === $personId) {
                    $row['personId'] = null;
                    $row['comment']  = null;
                }
            }
        }
        unset($rows, $row);
        foreach ($this->payments as &$rows) {
            foreach ($rows as &$row) {
                if ($row['personId'] === $personId) {
                    $row['personId'] = null;
                }
            }
        }
    }

    private static function byDate(array $rows): array
    {
        usort($rows, static fn (array $a, array $b): int => $a['date'] <=> $b['date']);

        return $rows;
    }
}
