<?php

declare(strict_types=1);

namespace Clubhuesli\Behat;

use Behat\Step\Then;
use Behat\Step\When;
use Clubhuesli\Http\Request;
use RuntimeException;

/**
 * Steps of the calendar subscription (story «Kalender_Abo»). Used by the feature context.
 */
trait CalendarSteps
{
    /** @var string|null Address of the link that was created last (`webcal://…/calendar/{token}.ics`). */
    private ?string $calendarUrl = null;

    /** @var string|null Address of the link before the last one (it must not work any more). */
    private ?string $previousCalendarUrl = null;

    /**
     * Creates the calendar link of the logged-in person (the old one stops working).
     */
    #[When('/^ich einen Kalender-Link erzeuge$/')]
    public function iCreateACalendarLink(): void
    {
        $this->response = $this->kernel->handle(Request::create('POST', '/me/calendar'));
        $created = (string) ($this->responseData()['webcalUrl'] ?? '');
        if ($created !== '') {
            $this->previousCalendarUrl = $this->calendarUrl;
            $this->calendarUrl = $created;
        }
    }

    /**
     * Revokes the calendar link.
     */
    #[When('/^ich den Kalender-Link widerrufe$/')]
    public function iRevokeTheCalendarLink(): void
    {
        $this->response = $this->kernel->handle(Request::create('DELETE', '/me/calendar'));
    }

    /**
     * Fetches the calendar with the link that was created last, as the calendar program does (without a login).
     */
    #[When('/^ich den Kalender abrufe$/')]
    public function iFetchTheCalendar(): void
    {
        if ($this->calendarUrl === null) {
            throw new RuntimeException('Es wurde noch kein Kalender-Link erzeugt');
        }
        $this->fetchCalendar('/calendar/' . basename((string) parse_url($this->calendarUrl, PHP_URL_PATH)));
    }

    /**
     * Fetches the calendar with the link before the last one.
     */
    #[When('/^ich den Kalender mit dem vorherigen Link abrufe$/')]
    public function iFetchTheCalendarWithThePreviousLink(): void
    {
        if ($this->previousCalendarUrl === null) {
            throw new RuntimeException('Es gibt keinen vorherigen Kalender-Link');
        }
        $this->fetchCalendar('/calendar/' . basename((string) parse_url($this->previousCalendarUrl, PHP_URL_PATH)));
    }

    /**
     * Fetches the calendar with a link that does not exist.
     */
    #[When('/^ich den Kalender mit einem unbekannten Link abrufe$/')]
    public function iFetchTheCalendarWithAnUnknownLink(): void
    {
        $this->fetchCalendar('/calendar/' . str_repeat('0', 64) . '.ics');
    }

    /**
     * Fetches the calendar again, as it would be with the version it already knows.
     */
    #[When('/^ich den Kalender erneut mit seiner Version abrufe$/')]
    public function iFetchTheCalendarAgainWithItsVersion(): void
    {
        $etag = $this->response()->getHeaders()['ETag'] ?? '';
        $_SERVER['HTTP_IF_NONE_MATCH'] = $etag;
        try {
            $this->iFetchTheCalendar();
        } finally {
            unset($_SERVER['HTTP_IF_NONE_MATCH']);
        }
    }

    /**
     * Sends the request for a calendar and remembers the response.
     *
     * @param string $path Path of the calendar link.
     */
    private function fetchCalendar(string $path): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', $path));
    }

    /**
     * Returns the text of the calendar of the last response, with the folded lines joined.
     *
     * @return string The text.
     */
    private function calendarText(): string
    {
        if ($this->response()->getStatus() !== 200) {
            throw new RuntimeException('Der Kalender wurde nicht geliefert (Status ' . $this->response()->getStatus() . ')');
        }

        return str_replace("\r\n ", '', (string) $this->response()->getData());
    }

    /**
     * Checks that the calendar contains a text.
     *
     * @param string $text Text (a line or a part of it, unescaped).
     */
    #[Then('/^enthält der Kalender "([^"]*)"$/')]
    public function theCalendarContains(string $text): void
    {
        if (!str_contains($this->calendarText(), $text)) {
            throw new RuntimeException("Der Kalender enthält «{$text}» nicht:\n" . $this->calendarText());
        }
    }

    /**
     * Checks that the calendar does not contain a text.
     *
     * @param string $text Text.
     */
    #[Then('/^enthält der Kalender "([^"]*)" nicht$/')]
    public function theCalendarDoesNotContain(string $text): void
    {
        if (str_contains($this->calendarText(), $text)) {
            throw new RuntimeException("Der Kalender enthält «{$text}»");
        }
    }

    /**
     * Checks the number of entries of the calendar.
     *
     * @param int $count Expected number.
     */
    #[Then('/^enthält der Kalender (\d+) Termine?$/')]
    public function theCalendarHasEntries(int $count): void
    {
        $actual = substr_count($this->calendarText(), 'BEGIN:VEVENT');
        if ($actual !== $count) {
            throw new RuntimeException("Der Kalender enthält {$actual} Termine, erwartet {$count}");
        }
    }

    /**
     * Checks that the link was not found.
     */
    #[Then('/^ist der Kalender-Link unbekannt \(404\)$/')]
    public function theCalendarLinkIsUnknown(): void
    {
        if ($this->response()->getStatus() !== 404) {
            throw new RuntimeException('Erwartet 404, erhalten ' . $this->response()->getStatus());
        }
    }

    /**
     * Checks that the calendar client is told that nothing changed.
     */
    #[Then('/^ist der Kalender unverändert \(304\)$/')]
    public function theCalendarIsUnchanged(): void
    {
        if ($this->response()->getStatus() !== 304) {
            throw new RuntimeException('Erwartet 304, erhalten ' . $this->response()->getStatus());
        }
    }

    /**
     * Checks that the link of the person is shown only as a hint, never as the secret again.
     */
    #[Then('/^zeigt der Kalender-Status einen vorhandenen Link ohne Adresse$/')]
    public function theCalendarStatusShowsALinkWithoutAddress(): void
    {
        $data = $this->responseData();
        if (($data['exists'] ?? false) !== true || isset($data['url']) || isset($data['webcalUrl'])) {
            throw new RuntimeException('Der Status zeigt keinen Link oder verrät die Adresse');
        }
    }

    /**
     * Checks that the response contains the secret address of the link as a subscription address.
     */
    #[Then('/^nennt die Antwort die Adresse des Kalender-Links$/')]
    public function theResponseNamesTheCalendarAddress(): void
    {
        $address = (string) ($this->responseData()['webcalUrl'] ?? '');
        if (preg_match('#^webcal://.+/calendar/[0-9a-f]{64}\.ics$#', $address) !== 1) {
            throw new RuntimeException("Keine gültige Kalender-Adresse: «{$address}»");
        }
    }

    /**
     * Checks that the person has no calendar link.
     */
    #[Then('/^zeigt der Kalender-Status keinen Link$/')]
    public function theCalendarStatusShowsNoLink(): void
    {
        if (($this->responseData()['exists'] ?? null) !== false) {
            throw new RuntimeException('Der Status zeigt einen Link');
        }
    }

    /**
     * Reads the state of the calendar link.
     */
    #[When('/^ich den Status des Kalender-Links abrufe$/')]
    public function iReadTheCalendarLinkStatus(): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/me/calendar'));
    }
}
