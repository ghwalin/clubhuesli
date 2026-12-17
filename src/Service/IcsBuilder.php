<?php

declare(strict_types=1);

namespace Clubhuesli\Service;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Writes an iCalendar file (RFC 5545) for a subscription: one `VEVENT` per entry, times in UTC.
 */
final class IcsBuilder
{
    /**
     * Builds the calendar.
     *
     * @param string                           $name    Name of the calendar.
     * @param string                           $stamp   Value of `DTSTAMP` (`YYYYMMDDTHHMMSSZ`) of all entries.
     * @param array<int, array<string, mixed>> $entries Entries with `uid`, `summary`, `start`, `end` (DateTimeImmutable),
     *                                                  and optionally `location`, `description`, `url` and `cancelled` (bool).
     *
     * @return string The file with CRLF line ends.
     */
    public function build(string $name, string $stamp, array $entries): string
    {
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Clubhuesli//Kalender//DE',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'X-WR-CALNAME:' . self::escape($name),
            'X-WR-TIMEZONE:Europe/Zurich',
            'REFRESH-INTERVAL;VALUE=DURATION:PT1H',
            'X-PUBLISHED-TTL:PT1H',
        ];
        foreach ($entries as $entry) {
            $lines[] = 'BEGIN:VEVENT';
            $lines[] = 'UID:' . $entry['uid'];
            $lines[] = 'DTSTAMP:' . $stamp;
            $lines[] = 'DTSTART:' . self::utc($entry['start']);
            $lines[] = 'DTEND:' . self::utc($entry['end']);
            $lines[] = 'SUMMARY:' . self::escape((string) $entry['summary']);
            if (($entry['location'] ?? '') !== '') {
                $lines[] = 'LOCATION:' . self::escape((string) $entry['location']);
            }
            if (($entry['description'] ?? '') !== '') {
                $lines[] = 'DESCRIPTION:' . self::escape((string) $entry['description']);
            }
            if (($entry['url'] ?? '') !== '') {
                $lines[] = 'URL:' . $entry['url'];
            }
            $lines[] = 'STATUS:' . (($entry['cancelled'] ?? false) === true ? 'CANCELLED' : 'CONFIRMED');
            $lines[] = 'TRANSP:' . (($entry['cancelled'] ?? false) === true ? 'TRANSPARENT' : 'OPAQUE');
            $lines[] = 'END:VEVENT';
        }
        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map(self::fold(...), $lines)) . "\r\n";
    }

    /**
     * Formats a moment in UTC.
     *
     * @param DateTimeImmutable $moment The moment.
     *
     * @return string E.g. `20270314T170000Z`.
     */
    private static function utc(DateTimeImmutable $moment): string
    {
        return $moment->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z');
    }

    /**
     * Escapes a text value (backslash, semicolon, comma, line breaks).
     *
     * @param string $text The text.
     *
     * @return string The escaped text.
     */
    private static function escape(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);

        return str_replace(['\\', ';', ',', "\n"], ['\\\\', '\\;', '\\,', '\\n'], $text);
    }

    /**
     * Folds a line to at most 75 octets; the continuation lines start with a blank. Characters are never cut.
     *
     * @param string $line The line.
     *
     * @return string The folded line (lines joined by CRLF and a blank).
     */
    private static function fold(string $line): string
    {
        $parts = [];
        $current = '';
        $limit = 75;
        foreach (mb_str_split($line) as $character) {
            if (strlen($current) + strlen($character) > $limit) {
                $parts[] = $current;
                $current = '';
                $limit = 74;
            }
            $current .= $character;
        }
        $parts[] = $current;

        return implode("\r\n ", $parts);
    }
}
