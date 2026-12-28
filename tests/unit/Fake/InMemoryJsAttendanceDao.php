<?php

declare(strict_types=1);

namespace Clubhuesli\Tests\Fake;

use Clubhuesli\Dao\JsAttendanceDao;

/** J+S details of events kept in memory. */
final class InMemoryJsAttendanceDao extends JsAttendanceDao
{
    /** @var array<string, array<string, mixed>> Records by event id. */
    private array $records = [];

    public function find(string $eventId): array
    {
        return $this->records[strtolower($eventId)] ?? self::EMPTY;
    }

    public function save(string $eventId, array $record): void
    {
        $this->records[strtolower($eventId)] = $record;
    }
}
