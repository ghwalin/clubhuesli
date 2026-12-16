<?php

declare(strict_types=1);

namespace Clubhuesli\Tests;

use Clubhuesli\Model\HelperAssignment;
use Clubhuesli\Model\HelperAssignmentType;
use Clubhuesli\Model\HelperEvent;
use Clubhuesli\Uuid;
use Clubhuesli\Validation\ValidationException;
use PHPUnit\Framework\TestCase;

/**
 * The helper event validates its times and shifts; assignments are copies of the assignment type.
 */
final class HelperEventTest extends TestCase
{
    /**
     * @return HelperEvent An event on 14.03.2027 from 09:00 to 18:00.
     */
    private function event(): HelperEvent
    {
        return HelperEvent::fromArray([
            'label' => 'Turnier', 'eventTypeId' => Uuid::generate(), 'date' => '2027-03-14', 'startTime' => '09:00', 'endTime' => '18:00',
        ]);
    }

    /**
     * Missing mandatory fields are reported together.
     */
    public function testMissingFieldsAreCollected(): void
    {
        try {
            HelperEvent::fromArray([]);
            self::fail('A ValidationException was expected');
        } catch (ValidationException $exception) {
            $fields = array_column($exception->getErrors(), 'field');
            sort($fields);
            self::assertSame(['date', 'endTime', 'eventTypeId', 'label', 'startTime'], $fields);
        }
    }

    /**
     * The end must be after the start.
     */
    public function testTheEndMustBeAfterTheStart(): void
    {
        $this->expectExceptionMessage('Die Endzeit muss nach der Startzeit liegen');

        (new HelperEvent())->setTimes('18:00', '18:00');
    }

    /**
     * One shift without a list takes the times of the event.
     */
    public function testOneShiftTakesTheEventTimes(): void
    {
        self::assertSame([['startTime' => '09:00', 'endTime' => '18:00']], $this->event()->shiftTimes(null, null));
        self::assertSame([['startTime' => '09:00', 'endTime' => '18:00']], $this->event()->shiftTimes('1', []));
    }

    /**
     * Several shifts need times; they may overlap but must stay inside the event.
     */
    public function testShiftTimes(): void
    {
        $event = $this->event();
        $times = $event->shiftTimes(2, [['startTime' => '09:00', 'endTime' => '18:00'], ['startTime' => '09:00:00', 'endTime' => '12:00']]);
        self::assertSame('12:00', $times[1]['endTime']);

        foreach ([
            [2, [['startTime' => '09:00', 'endTime' => '12:00']], 'Bitte für jede Schicht'],
            [2, [['startTime' => '09:00', 'endTime' => '12:00'], ['startTime' => '12:00']], 'Bitte für jede Schicht'],
            [2, [['startTime' => '09:00', 'endTime' => '12:00'], ['startTime' => '17:00', 'endTime' => '19:00']], 'innerhalb der Zeiten'],
            [2, [['startTime' => '09:00', 'endTime' => '12:00'], ['startTime' => '15:00', 'endTime' => '15:00']], 'Endzeit muss nach'],
            [0, [], 'Anzahl Schichten'],
            [21, [], 'Anzahl Schichten'],
        ] as [$count, $list, $message]) {
            try {
                $event->shiftTimes($count, $list);
                self::fail("A ValidationException was expected for «{$message}»");
            } catch (ValidationException $exception) {
                self::assertStringContainsString($message, $exception->getMessage());
            }
        }
    }

    /**
     * An assignment copies the type and takes its times from the shift start, the offset and the duration.
     */
    public function testAnAssignmentIsACopyOfTheType(): void
    {
        $type = HelperAssignmentType::fromArray(['label' => 'Sekretär', 'startOffsetMinutes' => -30, 'durationHours' => 4.5, 'minimumAge' => 16]);
        $type->setId(Uuid::generate());

        $assignment = HelperAssignment::copyOf($type, '2027-03-14 18:00');
        $values     = $assignment->toArray();

        self::assertSame('2027-03-14 17:30', $values['startAt']);
        self::assertSame('2027-03-14 22:00', $values['endAt']);
        self::assertSame(16, $values['minimumAge']);
        self::assertSame('offen', $values['status']);
        self::assertFalse($assignment->hasHelper());

        $type->setDurationHours(1);
        self::assertSame('2027-03-14 22:00', $assignment->getEndAt());
    }

    /**
     * A copy for another shift keeps the offset to the shift start and the length.
     */
    public function testCopyToShiftKeepsTheOffset(): void
    {
        $type = HelperAssignmentType::fromArray(['label' => 'Sekretär', 'startOffsetMinutes' => -30, 'durationHours' => 2]);
        $copy = HelperAssignment::copyOf($type, '2027-03-14 09:00')->copyToShift('2027-03-14 09:00', '2027-03-14 15:00');

        self::assertSame('2027-03-14 14:30', $copy->getStartAt());
        self::assertSame('2027-03-14 16:30', $copy->getEndAt());
    }

    /**
     * Overriding the times needs a valid range.
     */
    public function testOverridingTheTimes(): void
    {
        $type       = HelperAssignmentType::fromArray(['label' => 'Sekretär', 'startOffsetMinutes' => 0, 'durationHours' => 2]);
        $assignment = HelperAssignment::copyOf($type, '2027-03-14 18:00');
        $assignment->setTimes('2027-03-14T17:00', '2027-03-14 21:30');
        self::assertSame('2027-03-14 17:00', $assignment->getStartAt());

        $this->expectExceptionMessage('Die Endzeit muss nach der Startzeit liegen');
        $assignment->setTimes('2027-03-14 21:30', '2027-03-14 17:00');
    }

    /**
     * Moving shifts the times of an assignment.
     */
    public function testMoving(): void
    {
        $type       = HelperAssignmentType::fromArray(['label' => 'Sekretär', 'startOffsetMinutes' => 0, 'durationHours' => 2]);
        $assignment = HelperAssignment::copyOf($type, '2027-03-14 18:00');
        $assignment->move(-1440 + 60);

        self::assertSame('2027-03-13 19:00', $assignment->getStartAt());
        self::assertSame('2027-03-13 21:00', $assignment->getEndAt());
    }

    /**
     * Storing and restoring an assignment loses nothing.
     */
    public function testStorageRoundTrip(): void
    {
        $type       = HelperAssignmentType::fromArray(['label' => 'Sekretär', 'startOffsetMinutes' => 0, 'durationHours' => 2, 'groupIds' => [Uuid::generate()]]);
        $assignment = HelperAssignment::copyOf($type, '2027-03-14 18:00');

        self::assertEquals($assignment, HelperAssignment::fromStorage($assignment->toStorage()));
    }
}
