<?php

declare(strict_types=1);

namespace Clubhuesli\Tests;

use Clubhuesli\Model\HelperAssignment;
use Clubhuesli\Model\HelperAssignmentType;
use Clubhuesli\Model\HelperEvent;
use Clubhuesli\Model\HelperShift;
use Clubhuesli\Service\HelperStatistics;
use Clubhuesli\Uuid;
use PHPUnit\Framework\TestCase;

/**
 * The statistics count target, actual and open assignments per event, type and shift.
 */
final class HelperStatisticsTest extends TestCase
{
    /**
     * @param string               $label  Label of the assignment type.
     * @param array<string, mixed> $values Stored values to override (helper, status, substitute, credit).
     *
     * @return HelperAssignment The assignment.
     */
    private function assignment(string $label, array $values = []): HelperAssignment
    {
        $type = HelperAssignmentType::fromArray(['label' => $label, 'startOffsetMinutes' => 0, 'durationHours' => 2]);
        $type->setId(Uuid::generate());
        $stored = HelperAssignment::copyOf($type, '2027-03-14 18:00')->toStorage();

        return HelperAssignment::fromStorage($values + $stored);
    }

    /**
     * Totals, coverage and the numbers per type and shift.
     */
    public function testNumbersOfAnEvent(): void
    {
        $helper = Uuid::generate();
        $first  = new HelperShift(1, '18:00', '20:00');
        $first->setAssignments([
            $this->assignment('Kuchen', ['helperId' => $helper, 'status' => 'geleistet', 'creditedPersonId' => null]),
            $this->assignment('Kuchen', ['helperId' => $helper, 'status' => 'angemeldet', 'creditedPersonId' => Uuid::generate(), 'substituteName' => 'Hans']),
            $this->assignment('Kuchen'),
        ]);
        $second = new HelperShift(2, '20:00', '22:00');
        $second->setAssignments([$this->assignment('Kasse', ['helperId' => $helper, 'status' => 'nicht_erschienen'])]);
        $event = HelperEvent::fromArray([
            'label' => 'Turnier', 'eventTypeId' => Uuid::generate(), 'date' => '2027-03-14', 'startTime' => '18:00', 'endTime' => '22:00',
        ]);
        $event->setShifts([$first, $second]);

        $numbers = (new HelperStatistics())->of($event);

        self::assertSame(4, $numbers['planned']);
        self::assertSame(3, $numbers['registered']);
        self::assertSame(1, $numbers['open']);
        self::assertSame(75, $numbers['coverage']);
        self::assertSame(1, $numbers['done']);
        self::assertSame(1, $numbers['noShow']);
        self::assertSame(1, $numbers['withSubstitute']);
        self::assertSame(2, $numbers['withoutCredit']);
        self::assertSame(['Kasse', 'Kuchen'], array_column($numbers['byType'], 'label'));
        self::assertSame([1, 1], [$numbers['byType'][0]['registered'], $numbers['byType'][0]['planned']]);
        self::assertSame([2, 3], [$numbers['byType'][1]['registered'], $numbers['byType'][1]['planned']]);
        self::assertSame([1, 2], array_column($numbers['byShift'], 'shift'));
        self::assertSame(1, $numbers['byShift'][0]['open']);
    }

    /**
     * An event without assignments counts as fully covered.
     */
    public function testAnEmptyEventIsCovered(): void
    {
        $event = HelperEvent::fromArray([
            'label' => 'Leer', 'eventTypeId' => Uuid::generate(), 'date' => '2027-03-14', 'startTime' => '18:00', 'endTime' => '22:00',
        ]);

        $numbers = (new HelperStatistics())->of($event);

        self::assertSame(0, $numbers['planned']);
        self::assertSame(100, $numbers['coverage']);
    }
}
