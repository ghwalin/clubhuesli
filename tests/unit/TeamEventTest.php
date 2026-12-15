<?php

declare(strict_types=1);

namespace Clubhuesli\Tests;

use Clubhuesli\Model\EventKind;
use Clubhuesli\Model\TeamEvent;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/**
 * Tests the rules of a training or match of a team.
 */
final class TeamEventTest extends TestCase
{
    /**
     * Builds a valid training on a given day.
     *
     * @param string $date Day `YYYY-MM-DD`.
     *
     * @return TeamEvent The event.
     */
    private function training(string $date): TeamEvent
    {
        $event = new TeamEvent();
        $event->fillFromArray(['date' => $date, 'startTime' => '18:00', 'endTime' => '19:30', 'location' => 'Sportplatz Nord']);

        return $event;
    }

    public function testValidTrainingHasNoErrors(): void
    {
        $this->assertSame([], $this->training('2030-05-01')->validate(true, new DateTimeImmutable('2030-01-01')));
    }

    public function testAnEventOfAGroupNeedsATitle(): void
    {
        $event = $this->training('2030-05-01');
        $event->setKind(EventKind::ANLASS);
        $fields = array_column($event->validate(true, new DateTimeImmutable('2030-01-01')), 'field');
        $this->assertSame(['title'], $fields);

        $event->fillFromArray(['title' => 'Vereinsversammlung']);
        $this->assertSame([], $event->validate(true, new DateTimeImmutable('2030-01-01')));
    }

    public function testDefaultDeadlineIs24HoursBeforeTheStart(): void
    {
        $this->assertSame('2030-04-30 18:00', $this->training('2030-05-01')->defaultDeadline());
    }

    public function testEndMustBeAfterStart(): void
    {
        $event = $this->training('2030-05-01');
        $event->fillFromArray(['endTime' => '18:00']);

        $fields = array_column($event->validate(true, new DateTimeImmutable('2030-01-01')), 'field');
        $this->assertSame(['endTime'], $fields);
    }

    public function testNewEventMustNotBeInThePast(): void
    {
        $fields = array_column($this->training('2030-05-01')->validate(true, new DateTimeImmutable('2030-05-02')), 'field');
        $this->assertSame(['date'], $fields);
        $this->assertSame([], $this->training('2030-05-01')->validate(false, new DateTimeImmutable('2030-05-02')));
    }

    public function testMatchNeedsOpponentAndHomeOrAway(): void
    {
        $event = $this->training('2030-05-01');
        $event->setKind(EventKind::MATCH);

        $fields = array_column($event->validate(true, new DateTimeImmutable('2030-01-01')), 'field');
        $this->assertSame(['opponent', 'home'], $fields);
    }

    public function testMaxParticipantsMustBeAPositiveNumber(): void
    {
        $event = $this->training('2030-05-01');
        $event->fillFromArray(['maxParticipants' => '0']);
        $this->assertSame(['maxParticipants'], array_column($event->validate(true, new DateTimeImmutable('2030-01-01')), 'field'));

        $event->fillFromArray(['maxParticipants' => '']);
        $this->assertSame([], $event->validate(true, new DateTimeImmutable('2030-01-01')));
    }

    public function testMovingAnEventMovesTheDeadlineAlong(): void
    {
        $event = $this->training('2030-05-01');
        $event->setDeadline($event->defaultDeadline());
        $next = $event->movedByDays(7);

        $this->assertSame('2030-05-08', $next->getDate());
        $this->assertSame('2030-05-07 18:00', $next->getDeadline());
        $this->assertNull($next->getId());
    }
}
