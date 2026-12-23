<?php

declare(strict_types=1);

namespace Clubhuesli\Behat;

use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Clubhuesli\Http\Request;
use Clubhuesli\Service\EventReminderService;
use Clubhuesli\Service\GuardianshipService;
use Clubhuesli\Service\MembershipReader;
use Clubhuesli\Service\ParticipationService;

/**
 * Steps of the reminders about events and of the answer links in them.
 */
trait ReminderSteps
{
    /** @var array<int, array{to: string, subject: string, body: string}> Mails of the last run of the job. */
    private array $reminderMails = [];

    /** @var array<string, string> Token of the newest answer link per address. */
    private array $reminderTokens = [];

    /**
     * Runs the cron job, today or some days later (in the morning).
     */
    #[When('/^der Erinnerungsjob läuft(?: in (\d+) Tagen)?$/')]
    public function theReminderJobRuns(string $days = '0'): void
    {
        $this->takeQueuedMails();
        $now = new DateTimeImmutable('now', new DateTimeZone('Europe/Zurich'));
        if ((int) $days > 0) {
            $now = $now->modify("+{$days} days")->setTime(8, 0);
        }
        $reader = new MembershipReader($this->groupDao, $this->seasonDao, $this->membershipDao, $this->personDao);
        (new EventReminderService(
            $this->eventDao,
            $this->groupDao,
            $this->personDao,
            new ParticipationService($this->participationDao, $this->eventDao, $reader),
            $this->eventNotificationDao,
            $this->mailQueueDao,
            new GuardianshipService($this->personDao)
        ))->run($now);

        $this->reminderMails = $this->takeQueuedMails();
        foreach ($this->reminderMails as $mail) {
            if (preg_match('/\?rsvp=([0-9a-f]{64})/', $mail['body'], $match) === 1) {
                $this->reminderTokens[$mail['to']] = $match[1];
            }
        }
    }

    /**
     * @return array<int, array{to: string, subject: string, body: string}> The waiting mails, which are marked as sent.
     */
    private function takeQueuedMails(): array
    {
        $mails = $this->mailQueueDao->nextPackage(1000);
        foreach ($mails as $mail) {
            $this->mailQueueDao->markSent($mail['id']);
        }

        return $mails;
    }

    /**
     * Checks who was mailed by the last run and whether the mail has answer links.
     */
    #[Then('/^gehen Erinnerungen an:$/')]
    public function remindersGoTo(TableNode $table): void
    {
        $actual = array_map(
            static fn (array $mail): string => $mail['to'] . ' ' . (str_contains($mail['body'], '?rsvp=') ? 'ja' : 'nein'),
            $this->reminderMails
        );
        $expected = array_map(static fn (array $row): string => $row['address'] . ' ' . $row['links'], $table->getHash());
        sort($actual);
        sort($expected);
        if ($actual !== $expected) {
            throw new RuntimeException('Verschickt: ' . implode(', ', $actual));
        }
    }

    #[Then('/^geht keine Erinnerung raus$/')]
    public function noReminderGoesOut(): void
    {
        if ($this->reminderMails !== []) {
            throw new RuntimeException('Verschickt an: ' . implode(', ', array_column($this->reminderMails, 'to')));
        }
    }

    #[Then('/^steht in der Erinnerung an "([^"]*)" der Text "([^"]*)"$/')]
    public function theReminderContains(string $address, string $text): void
    {
        foreach ($this->reminderMails as $mail) {
            if ($mail['to'] === $address && (str_contains($mail['body'], $text) || str_contains($mail['subject'], $text))) {
                return;
            }
        }
        throw new RuntimeException("Keine Erinnerung an «{$address}» mit «{$text}»");
    }

    /**
     * Opens an answer link without being logged in.
     */
    #[When('/^ich den Antwort-Link der Erinnerung an "([^"]*)" öffne$/')]
    public function iOpenTheAnswerLink(string $address): void
    {
        $this->iAmNotLoggedIn();
        $this->response = $this->kernel->handle(Request::create('POST', '/rsvp/check', ['token' => $this->reminderTokens[$address] ?? '']));
    }

    #[When('/^ich über den Link der Erinnerung an "([^"]*)" die Antwort "([^"]*)"(?: mit dem Grund "([^"]*)")? bestätige$/')]
    public function iConfirmTheAnswer(string $address, string $status, string $reason = ''): void
    {
        $this->iAmNotLoggedIn();
        $this->response = $this->kernel->handle(Request::create('POST', '/rsvp', [
            'token' => $this->reminderTokens[$address] ?? '', 'status' => $status, 'reason' => $reason,
        ]));
    }

    #[Then('/^zeigt der Link den Status "([^"]*)" für "([^"]*)"$/')]
    public function theLinkShows(string $status, string $name): void
    {
        $data = $this->responseData();
        if (($data['myStatus'] ?? null) !== $status || ($data['name'] ?? null) !== $name) {
            throw new RuntimeException('Antwort: ' . json_encode($data, JSON_UNESCAPED_UNICODE));
        }
    }

    #[Then('/^meldet der Link "([^"]*)"$/')]
    public function theLinkSays(string $message): void
    {
        $text = json_encode($this->responseData(), JSON_UNESCAPED_UNICODE);
        if ($this->response()->getStatus() < 400 || !str_contains((string) $text, $message)) {
            throw new RuntimeException('Antwort ' . $this->response()->getStatus() . ': ' . $text);
        }
    }

    #[Given('/^der Anmeldeschluss des Termins "([^"]*)" ist vorbei$/')]
    public function theDeadlineIsOver(string $title): void
    {
        $event = $this->eventDao->find($this->eventIdOf($title));
        $event->setDeadline((new DateTimeImmutable('-1 day'))->format('Y-m-d H:i'));
        $this->eventDao->save($event);
    }

    #[When('/^ich die Erinnerungen des Teams "([^"]*)" auf "([^"]*)" setze$/')]
    public function iSetTheReminders(string $team, string $days): void
    {
        $this->response = $this->kernel->handle(Request::create('PUT', '/teams/' . $this->groupId($team) . '/reminders', ['days' => $days]));
    }

    #[Then('/^erinnert das Team "([^"]*)" an den Tagen "([^"]*)"$/')]
    public function theTeamRemindsOn(string $team, string $days): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/teams/' . $this->groupId($team) . '/reminders'));
        $actual         = implode(', ', $this->responseData()['days'] ?? []);
        if ($actual !== $days) {
            throw new RuntimeException("Erinnerungstage: {$actual}");
        }
    }

    #[When('/^ich für den Termin "([^"]*)" die Erinnerung einschalte$/')]
    public function iSwitchTheReminderOn(string $title): void
    {
        $this->response = $this->kernel->handle(Request::create('PATCH', '/events/' . $this->eventIdOf($title), ['reminder' => true]));
    }

    #[When('/^ich den Termin "([^"]*)" (in \d+ Tagen) verschiebe$/')]
    public function iMoveTheEvent(string $title, string $day): void
    {
        $this->response = $this->kernel->handle(Request::create('PATCH', '/events/' . $this->eventIdOf($title), ['date' => $this->eventDay($day)]));
    }
}
