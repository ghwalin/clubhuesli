<?php

declare(strict_types=1);

namespace Clubhuesli\Service;

use Clubhuesli\Config;
use Clubhuesli\Dao\EventNotificationDao;
use Clubhuesli\Dao\GroupDao;
use Clubhuesli\Dao\MailQueueDao;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Dao\TeamEventDao;
use Clubhuesli\Model\EventKind;
use Clubhuesli\Model\Group;
use Clubhuesli\Model\TeamEvent;
use DateTimeImmutable;

/**
 * Reminds players and coaches who did not answer for a training, a match or an event of a group.
 *
 * A team sets how many days before an event it reminds (default 10 and 5, empty: never); an event of a group reminds only
 * when this is switched on for it. A point in time that was over when the event was created (or the setting of the team was
 * changed) is left out. A point missed because the job did not run is caught up, but only the latest one is mailed.
 * Nobody is reminded who answered or is absent, of a cancelled event or after the deadline.
 *
 * Guardians of a minor get the same information without answer links.
 */
final class EventReminderService
{
    /** Days before an event of a group (and default of a team). */
    public const DEFAULT_DAYS = [10, 5];

    /**
     * @param TeamEventDao         $events        Events.
     * @param GroupDao             $groups        Groups and the settings of the teams.
     * @param PersonDao            $persons       Persons.
     * @param ParticipationService $participation Who answers for an event and who did.
     * @param EventNotificationDao $log           Reminders that are done.
     * @param MailQueueDao         $queue         Queue of the outgoing mails.
     * @param GuardianshipService  $guardianship  Guardians of minors.
     */
    public function __construct(
        private readonly TeamEventDao $events,
        private readonly GroupDao $groups,
        private readonly PersonDao $persons,
        private readonly ParticipationService $participation,
        private readonly EventNotificationDao $log,
        private readonly MailQueueDao $queue,
        private readonly GuardianshipService $guardianship,
    ) {
    }

    /**
     * Queues the reminders that are due.
     *
     * @param DateTimeImmutable $now The moment (local time).
     *
     * @return int Number of queued mails.
     */
    public function run(DateTimeImmutable $now): int
    {
        $today = new DateTimeImmutable($now->format('Y-m-d'));
        $count = 0;
        foreach ($this->groups->findAll() as $group) {
            if (!$group->isActive()) {
                continue;
            }
            $setting = $group->isTeam() ? $this->groups->reminderSetting((string) $group->getId()) : ['days' => [], 'changedOn' => null];
            $last    = $today->modify('+' . max([...self::DEFAULT_DAYS, ...$setting['days']]) . ' days')->format('Y-m-d');
            foreach ($this->events->findByTeam((string) $group->getId(), $today->format('Y-m-d'), $last) as $event) {
                $count += $this->remind($group, $event, $setting, $now);
            }
        }

        return $count;
    }

    /**
     * @param Group                                             $group   Group of the event.
     * @param TeamEvent                                         $event   The event.
     * @param array{days: array<int, int>, changedOn: string|null} $setting Setting of the team.
     * @param DateTimeImmutable                                 $now     The moment.
     *
     * @return int Number of queued mails.
     */
    private function remind(Group $group, TeamEvent $event, array $setting, DateTimeImmutable $now): int
    {
        if (!$this->participation->isOpen($event, $now) || $this->participation->isDeadlinePassed($event, $now)) {
            return 0;
        }
        $isGroupEvent = $event->getKind() === EventKind::EVENT;
        $days         = $isGroupEvent ? ($event->hasReminder() ? self::DEFAULT_DAYS : []) : $setting['days'];
        // Points before this day were over already when the event or the setting came into being.
        $since = max(substr((string) $event->getCreatedAt(), 0, 10), $isGroupEvent ? '' : (string) $setting['changedOn']);
        $date  = new DateTimeImmutable((string) $event->getDate());
        $today = $now->format('Y-m-d');
        $due   = array_values(array_filter($days, static function (int $before) use ($date, $today, $since): bool {
            $day = $date->modify("-{$before} days")->format('Y-m-d');

            return $day <= $today && $day >= $since;
        }));
        if ($due === []) {
            return 0;
        }

        $start  = $event->getDate() . ' ' . $event->getStartTime();
        $sent   = $this->log->sentDays((string) $event->getId(), $start);
        $latest = min($due);
        $count  = 0;
        foreach ($this->participation->recipientIds($event) as $personId) {
            $done = $sent[strtolower($personId)] ?? [];
            if (($done !== [] && min($done) <= $latest) || $this->participation->hasAnswered($event, $personId)) {
                continue;
            }
            $count += $this->mail($group, $event, $personId, $due, $done, $start, $now);
        }

        return $count;
    }

    /**
     * Records and queues the reminder of one person.
     *
     * @param Group             $group    Group of the event.
     * @param TeamEvent         $event    The event.
     * @param string            $personId Id of the person that did not answer.
     * @param array<int, int>   $due      Points in time that are due.
     * @param array<int, int>   $done     Points in time that are done.
     * @param string            $start    Start of the event.
     * @param DateTimeImmutable $now      The moment.
     *
     * @return int Number of queued mails.
     */
    private function mail(Group $group, TeamEvent $event, string $personId, array $due, array $done, string $start, DateTimeImmutable $now): int
    {
        $person = $this->persons->find($personId);
        if ($person === null) {
            return 0;
        }
        $own       = (string) $person->getEmail();
        $guardians = [];
        foreach ($this->guardianship->guardiansOfMinor($personId) as $guardian) {
            $address = (string) $guardian->getEmail();
            if ($address !== '' && strcasecmp($address, $own) !== 0) {
                $guardians[strtolower($address)] = $address;
            }
        }
        if ($own === '' && $guardians === []) {
            return 0;
        }

        $token  = bin2hex(random_bytes(32));
        $latest = min($due);
        // Recorded before queueing: a crash may lose a reminder, but never sends it twice.
        foreach (array_diff($due, $done) as $before) {
            $new = $this->log->record(
                (string) $event->getId(),
                $personId,
                $before,
                $start,
                $now->format('Y-m-d H:i:s'),
                $before === $latest && $own !== '' ? hash('sha256', $token) : null
            );
            if (!$new && $before === $latest) {
                return 0;
            }
        }

        $mails = [];
        if ($own !== '') {
            $mails[] = ['to' => $own] + $this->personMail($group, $event, $person->getDisplayName(), $token);
        }
        foreach ($guardians as $address) {
            $mails[] = ['to' => $address] + $this->guardianMail($group, $event, $person->getDisplayName());
        }
        $this->queue->enqueue($mails);

        return count($mails);
    }

    /**
     * @param Group     $group Group of the event.
     * @param TeamEvent $event The event.
     * @param string    $name  Name of the reminded person.
     * @param string    $token Token of the answer links.
     *
     * @return array{subject: string, body: string, html: string} The mail with the answer links.
     */
    private function personMail(Group $group, TeamEvent $event, string $name, string $token): array
    {
        $base    = rtrim((string) Config::get('app.url', ''), '/');
        $link    = ($base === '' ? '' : $base . '/') . '?rsvp=' . $token . '&answer=';
        $intro   = "Hallo {$name}\n\nDu hast noch nicht geantwortet. Bist du dabei?\n\n" . $this->details($group, $event);
        $buttons = '';
        foreach (['attending' => ['Ich komme', '#1a7f37'], 'absent' => ['Ich komme nicht', '#b42318']] as $answer => [$label, $color]) {
            $buttons .= '<a href="' . htmlspecialchars($link . $answer) . '" style="display:inline-block;margin:0 8px 8px 0;'
                . "padding:10px 18px;border-radius:6px;background:{$color};color:#ffffff;text-decoration:none\">{$label}</a>";
        }

        return [
            'subject' => 'Bist du dabei? ' . $this->heading($group, $event),
            'body'    => $intro . "\n\nIch komme:\n{$link}attending\n\nIch komme nicht:\n{$link}absent\n\nClubhüsli",
            'html'    => '<p>' . nl2br(htmlspecialchars($intro)) . "</p><p>{$buttons}</p><p>Clubhüsli</p>",
        ];
    }

    /**
     * @param Group     $group Group of the event.
     * @param TeamEvent $event The event.
     * @param string    $name  Name of the child.
     *
     * @return array{subject: string, body: string} The information for a guardian.
     */
    private function guardianMail(Group $group, TeamEvent $event, string $name): array
    {
        return [
            'subject' => "{$name}: Antwort fehlt für " . $this->heading($group, $event),
            'body'    => "Hallo\n\n{$name} hat noch nicht geantwortet:\n\n" . $this->details($group, $event)
                . "\n\nDiese Mail ist zur Information. In der App kannst du unter «Meine Termine» für dein Kind antworten.\n\nClubhüsli",
        ];
    }

    /**
     * @param Group     $group Group of the event.
     * @param TeamEvent $event The event.
     *
     * @return string E.g. `Training U12 am 03.01.2027`.
     */
    private function heading(Group $group, TeamEvent $event): string
    {
        $what = $event->getKind() === EventKind::EVENT ? (string) $event->getTitle() : $event->getKind()->label() . ' ' . $group->getName();

        return $what . ' am ' . (new DateTimeImmutable((string) $event->getDate()))->format('d.m.Y');
    }

    /**
     * @param Group     $group Group of the event.
     * @param TeamEvent $event The event.
     *
     * @return string The data of the event, one per line.
     */
    private function details(Group $group, TeamEvent $event): string
    {
        $lines = [
            $this->heading($group, $event),
            "Zeit: {$event->getStartTime()} – {$event->getEndTime()}",
            "Ort: {$event->getLocation()}",
        ];
        if ($event->getKind() !== EventKind::EVENT && $event->getTitle() !== null) {
            $lines[] = 'Bezeichnung: ' . $event->getTitle();
        }
        if ($event->getOpponent() !== null) {
            $lines[] = 'Gegner: ' . $event->getOpponent() . ($event->isHome() ? ' (Heimspiel)' : ' (Auswärtsspiel)');
        }
        $deadline = DateTimeImmutable::createFromFormat('!Y-m-d H:i', (string) ($event->getDeadline() ?? $event->defaultDeadline()));
        if ($deadline !== false) {
            $lines[] = 'Antworten bis: ' . $deadline->format('d.m.Y H:i');
        }

        return implode("\n", $lines);
    }
}
