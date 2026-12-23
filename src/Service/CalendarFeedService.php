<?php

declare(strict_types=1);

namespace Clubhuesli\Service;

use Clubhuesli\Dao\GroupDao;
use Clubhuesli\Dao\HelperEventDao;
use Clubhuesli\Model\EventKind;
use Clubhuesli\Model\HelperAssignmentStatus;
use Clubhuesli\Model\HelperEventStatus;
use Clubhuesli\Model\Participation;
use Clubhuesli\Model\TeamEvent;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Collects what a person sees in the subscribed calendar: the own trainings, matches and events with the own
 * answer in the title, and the own helper assignments (only the ones the person signed up for).
 *
 * A guardian sees the same for each minor child, marked with the name of the child. The entries of a child have no link
 * to answer; a guardian answers in the application under «Meine Termine».
 *
 * Never contains the reason or the comment of a cancellation.
 */
final class CalendarFeedService
{
    /** Days in the past that stay in the feed. */
    private const DAYS_BACK = 30;

    /** Time zone of the dates in the database. */
    private const ZONE = 'Europe/Zurich';

    /**
     * @param ParticipationService $participation Registrations and the events of a person.
     * @param GroupDao             $groupDao      Data access for the teams (names).
     * @param HelperEventDao       $helperEventDao Data access for the helper assignments.
     * @param IcsBuilder           $builder       Writes the calendar file.
     * @param GuardianshipService  $guardianship  The minor children of a guardian.
     */
    public function __construct(
        private readonly ParticipationService $participation,
        private readonly GroupDao $groupDao,
        private readonly HelperEventDao $helperEventDao,
        private readonly IcsBuilder $builder,
        private readonly GuardianshipService $guardianship,
    ) {
    }

    /**
     * Builds the calendar of a person.
     *
     * @param string $personId Id of the person.
     * @param string $appUrl   Address of the application without trailing slash, for the links in the entries.
     *
     * @return string The iCalendar file.
     */
    public function render(string $personId, string $appUrl): string
    {
        $now   = $this->participation->now();
        $since = $now->modify('-' . self::DAYS_BACK . ' days');
        $names = [];
        $entries = $this->entriesOf($personId, null, $since, $appUrl, $names);
        foreach ($this->guardianship->childrenOf($personId) as $child) {
            $entries = [...$entries, ...$this->entriesOf($child['id'], $child['displayName'], $since, $appUrl, $names)];
        }

        // The stamp changes once a day, so that the file (and its ETag) stays the same as long as nothing changes.
        return $this->builder->build('Clubhüsli', $now->setTimezone(new DateTimeZone('UTC'))->format('Ymd\T000000\Z'), $entries);
    }

    /**
     * Collects the entries of one person: the events with the answer and the signed-up helper assignments.
     *
     * @param string                $personId Id of the person whose events and assignments are listed.
     * @param string|null           $child    Name of the child when the person is a child of the owner of the calendar, else null.
     * @param DateTimeImmutable     $since    Earliest start.
     * @param string                $appUrl   Address of the application.
     * @param array<string, string> $names    Cache of the group names by group id.
     *
     * @return array<int, array<string, mixed>> The entries.
     */
    private function entriesOf(string $personId, ?string $child, DateTimeImmutable $since, string $appUrl, array &$names): array
    {
        $zone    = new DateTimeZone(self::ZONE);
        $entries = [];
        foreach ($this->participation->eventsOf($personId, $since->format('Y-m-d'), null) as $event) {
            $entry = $this->entryOfEvent($event, $personId, $child, $appUrl, $names);
            if ($entry !== null) {
                $entries[] = $entry;
            }
        }

        foreach ($this->helperEventDao->findAssignmentsOfHelper($personId) as ['event' => $helperEvent, 'assignment' => $assignment]) {
            if ($assignment->getStatus() !== HelperAssignmentStatus::REGISTERED && $assignment->getStatus() !== HelperAssignmentStatus::DONE) {
                continue;
            }
            $start = new DateTimeImmutable($assignment->getStartAt(), $zone);
            if ($start < $since) {
                continue;
            }
            $cancelled = $helperEvent->getStatus() === HelperEventStatus::CANCELLED;
            $entries[] = [
                'uid'         => 'helfer-' . $assignment->getId() . '@clubhuesli',
                'summary'     => ($cancelled ? 'Abgesagt: ' : '') . 'Helfereinsatz ' . $assignment->getLabel()
                    . ' (' . $helperEvent->getLabel() . ($child === null ? '' : ', ' . $child) . ')',
                'start'       => $start,
                'end'         => new DateTimeImmutable($assignment->getEndAt(), $zone),
                'location'    => $helperEvent->getLocation(),
                'description' => trim(($assignment->getDescription() ?? '') . ($child === null ? "\n\nDeine Einsätze: " . $appUrl . '/#/my-events' : '')),
                'url'         => $child === null ? $appUrl . '/#/my-events' : '',
                'cancelled'   => $cancelled,
            ];
        }

        return $entries;
    }

    /**
     * Describes a training, a match or an event as an entry of the calendar.
     *
     * @param TeamEvent             $event    The event.
     * @param string                $personId Id of the person whose answer is shown.
     * @param string|null           $child    Name of the child when the person is a child of the owner of the calendar, else null.
     * @param string                $appUrl   Address of the application.
     * @param array<string, string> $names    Cache of the group names by group id.
     *
     * @return array<string, mixed>|null The entry, or null when the event has no usable date.
     */
    private function entryOfEvent(TeamEvent $event, string $personId, ?string $child, string $appUrl, array &$names): ?array
    {
        $start = $event->getStart();
        if ($start === null || $event->getDate() === null || $event->getEndTime() === null) {
            return null;
        }
        $zone      = new DateTimeZone(self::ZONE);
        $groupId   = (string) $event->getTeamId();
        $names[$groupId] ??= (string) $this->groupDao->find($groupId)?->getName();
        $cancelled = $event->getStatus() === TeamEvent::STATUS_CANCELLED;

        $name = match ($event->getKind()) {
            EventKind::MATCH => 'Match ' . ($event->isHome() === false ? 'auswärts' : 'zuhause') . ' gegen ' . ($event->getOpponent() ?? ''),
            EventKind::EVENT => $event->getTitle() ?: 'Anlass',
            default => $event->getTitle() ?: 'Training',
        };
        $status = match ($this->participation->answerOf($event, $personId)?->status ?? Participation::OPEN) {
            Participation::REGISTERED => 'zugesagt',
            Participation::CANCELLED  => 'abgemeldet',
            default                   => 'offen',
        };
        $link = $child === null ? $appUrl . '/#/my-events/' . $event->getId() : '';
        $note = trim((string) $event->getDescription());

        return [
            'uid'         => $event->getId() . ($child === null ? '' : '-' . $personId) . '@clubhuesli',
            'summary'     => ($cancelled ? 'Abgesagt: ' : '') . trim($name . ' ' . $names[$groupId])
                . ($child === null ? '' : ' – ' . $child) . ($cancelled ? '' : ' (' . $status . ')'),
            'start'       => new DateTimeImmutable($event->getDate() . ' ' . $event->getStartTime(), $zone),
            'end'         => new DateTimeImmutable($event->getDate() . ' ' . $event->getEndTime(), $zone),
            'location'    => $event->getLocation(),
            'description' => trim(($note === '' ? '' : $note . "\n\n")
                . ($cancelled ? '' : ($child === null ? 'Zu- oder absagen: ' . $link : 'An- oder Abmelden für ' . $child . ': in der App unter «Meine Termine».'))),
            'url'         => $link,
            'cancelled'   => $cancelled,
        ];
    }
}
