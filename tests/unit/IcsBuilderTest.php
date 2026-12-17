<?php

declare(strict_types=1);

namespace Clubhuesli\Tests;

use Clubhuesli\Service\IcsBuilder;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

/**
 * Tests the iCalendar output of the calendar subscription.
 */
final class IcsBuilderTest extends TestCase
{
    /**
     * Local times are written in UTC (winter and summer time).
     */
    public function testTimesAreWrittenInUtc(): void
    {
        $zone = new DateTimeZone('Europe/Zurich');
        $text = (new IcsBuilder())->build('Test', '20270101T000000Z', [
            ['uid' => 'a@x', 'summary' => 'Winter', 'start' => new DateTimeImmutable('2027-01-15 18:00', $zone), 'end' => new DateTimeImmutable('2027-01-15 19:30', $zone)],
            ['uid' => 'b@x', 'summary' => 'Sommer', 'start' => new DateTimeImmutable('2027-07-15 18:00', $zone), 'end' => new DateTimeImmutable('2027-07-15 19:30', $zone)],
        ]);

        self::assertStringContainsString("DTSTART:20270115T170000Z\r\n", $text);
        self::assertStringContainsString("DTSTART:20270715T160000Z\r\n", $text);
        self::assertStringContainsString("DTSTAMP:20270101T000000Z\r\n", $text);
    }

    /**
     * Special characters are escaped and long lines folded without cutting a character.
     */
    public function testEscapesAndFolds(): void
    {
        $zone = new DateTimeZone('Europe/Zurich');
        $text = (new IcsBuilder())->build('Test', '20270101T000000Z', [[
            'uid'         => 'a@x',
            'summary'     => 'Training; U12, Halle',
            'description' => "Zeile 1\nZeile 2 " . str_repeat('ä', 80),
            'start'       => new DateTimeImmutable('2027-01-15 18:00', $zone),
            'end'         => new DateTimeImmutable('2027-01-15 19:00', $zone),
        ]]);

        self::assertStringContainsString('SUMMARY:Training\\; U12\\, Halle', $text);
        foreach (explode("\r\n", $text) as $line) {
            self::assertLessThanOrEqual(75, strlen($line));
        }
        self::assertStringContainsString(str_repeat('ä', 80), str_replace("\r\n ", '', $text));
    }

    /**
     * A cancelled entry is marked as cancelled.
     */
    public function testCancelledEntry(): void
    {
        $zone = new DateTimeZone('Europe/Zurich');
        $text = (new IcsBuilder())->build('Test', '20270101T000000Z', [[
            'uid' => 'a@x', 'summary' => 'x', 'cancelled' => true,
            'start' => new DateTimeImmutable('2027-01-15 18:00', $zone), 'end' => new DateTimeImmutable('2027-01-15 19:00', $zone),
        ]]);

        self::assertStringContainsString("STATUS:CANCELLED\r\n", $text);
    }
}
