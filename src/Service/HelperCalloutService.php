<?php

declare(strict_types=1);

namespace Clubhuesli\Service;

use Clubhuesli\Dao\GroupDao;
use Clubhuesli\Dao\HelperCalloutDao;
use Clubhuesli\Dao\HelperEventDao;
use Clubhuesli\Dao\MembershipDao;
use Clubhuesli\Dao\ParticipationDao;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Dao\TeamEventDao;
use Clubhuesli\Model\EventKind;
use Clubhuesli\Model\GroupStatus;
use Clubhuesli\Model\GroupType;
use Clubhuesli\Model\HelperAssignment;
use Clubhuesli\Model\HelperEvent;
use Clubhuesli\Model\MembershipRole;
use Clubhuesli\Model\Participation;
use Clubhuesli\Model\TeamEvent;
use DateTimeImmutable;

/**
 * Works out who is addressed by a callout (Ausschreibung) for the open assignments of an event, and what the mail says.
 *
 * Mode 1: players with open mandatory assignments; mode 2: all players; both without a conflict on the day of the event.
 * Mode 3: everybody active, conflicts ignored. Guardians of a player are always included.
 */
final class HelperCalloutService
{
    /** Minimum hours between two callouts to the same person for the same event. */
    public const MIN_INTERVAL_HOURS = 24;

    /**
     * @param HelperQuotaService $quota         Open mandatory assignments (mode 1).
     * @param HelperCalloutDao   $callouts      Protocol of the earlier callouts.
     * @param HelperEventDao     $helperEvents  Helper events (helpers for mode 3).
     * @param GroupDao           $groupDao      Groups.
     * @param MembershipDao      $memberships   Memberships.
     * @param PersonDao          $personDao     Persons.
     * @param TeamEventDao       $teamEvents    Trainings and matches (conflicts).
     * @param ParticipationDao   $participation Answers to trainings and matches.
     */
    public function __construct(
        private readonly HelperQuotaService $quota,
        private readonly HelperCalloutDao $callouts,
        private readonly HelperEventDao $helperEvents,
        private readonly GroupDao $groupDao,
        private readonly MembershipDao $memberships,
        private readonly PersonDao $personDao,
        private readonly TeamEventDao $teamEvents,
        private readonly ParticipationDao $participation,
    ) {
    }

    /**
     * Counts the open assignments of an event.
     *
     * @param HelperEvent $event The event.
     *
     * @return int The number.
     */
    public function openCount(HelperEvent $event): int
    {
        return count($this->openAssignments($event));
    }

    /**
     * Calculates the recipients.
     *
     * @param HelperEvent          $event   The event.
     * @param array<string, mixed> $options mode (1-3), includeConflicts, copyCoaches, overrideInterval, exclude (person ids).
     * @param DateTimeImmutable    $now     The moment.
     *
     * @return array<string, mixed> recipients, excluded, unreachable, coaches.
     */
    public function recipients(HelperEvent $event, array $options, DateTimeImmutable $now): array
    {
        $mode      = (int) $options['mode'];
        $conflicts = $mode === 3 ? false : !($options['includeConflicts'] ?? false);
        $seasonId  = (int) $event->getSeasonId();
        $teams     = [];
        foreach ($this->groupDao->findAll() as $group) {
            if ($group->getGroupType() === GroupType::TEAM && $group->getStatus() === GroupStatus::ACTIVE) {
                $teams[(string) $group->getId()] = (string) $group->getName();
            }
        }
        $players = [];
        $coaches = [];
        foreach ($this->memberships->findByGroups(array_keys($teams), $seasonId) as $membership) {
            if ($membership->getExitDate() !== null) {
                continue;
            }
            $team = (string) $membership->getGroupId();
            if ($membership->getRole() === MembershipRole::PLAYER) {
                $players[(string) $membership->getPersonId()][] = $team;
            } elseif ($membership->getRole() === MembershipRole::COACH) {
                $coaches[$team][] = (string) $membership->getPersonId();
            }
        }
        $open = [];
        if ($mode === 1) {
            foreach ($this->quota->standOf($seasonId, $now)['players'] as $row) {
                $open[$row['personId']] = $row['open'] > 0;
            }
        }
        $last = $this->callouts->lastSentTo((string) $event->getId());

        // Addressees: personId => ['sources' => [playerId => conflictReason|null]].
        $addressees = [];
        $skipped    = [];
        foreach ($players as $playerId => $playerTeams) {
            if ($mode === 1 && !($open[$playerId] ?? false)) {
                continue;
            }
            $reason = $conflicts ? $this->conflictOf($playerId, array_unique($playerTeams), $teams, (string) $event->getDate()) : null;
            $family = [$playerId];
            foreach ($this->personDao->findGuardiansOf($playerId) as $guardian) {
                $family[] = (string) $guardian->getId();
            }
            foreach ($family as $personId) {
                $addressees[$personId]['sources'][$playerId] = $reason;
            }
        }
        if ($mode === 3) {
            $extra = $this->personDao->findActiveIds();
            foreach ($this->helperEvents->findAll() as $other) {
                foreach ($other->getShifts() as $shift) {
                    foreach ($shift->getAssignments() as $assignment) {
                        if ($assignment->getHelperId() !== null) {
                            $extra[] = $assignment->getHelperId();
                        }
                    }
                }
            }
            foreach (array_unique($extra) as $personId) {
                $addressees[$personId]['sources'][$personId] ??= null;
            }
        }

        $recipients  = [];
        $excluded    = [];
        $unreachable = [];
        $manual      = array_map('strtolower', (array) ($options['exclude'] ?? []));
        $included    = [];
        foreach ($addressees as $personId => $info) {
            $person = $this->personDao->find($personId);
            if ($person === null) {
                continue;
            }
            $name   = $person->getDisplayName();
            $free   = array_filter($info['sources'], static fn (?string $reason): bool => $reason === null);
            if ($free === []) {
                $excluded[] = ['personId' => $personId, 'name' => $name, 'type' => 'conflict', 'reason' => (string) array_values($info['sources'])[0]];
                continue;
            }
            if (in_array($personId, $manual, true)) {
                $excluded[] = ['personId' => $personId, 'name' => $name, 'type' => 'deselected', 'reason' => 'abgewählt'];
                continue;
            }
            if (!($options['overrideInterval'] ?? false) && isset($last[$personId])) {
                $hours = (int) floor(($now->getTimestamp() - $last[$personId]->getTimestamp()) / 3600);
                if ($hours < self::MIN_INTERVAL_HOURS) {
                    $excluded[] = ['personId' => $personId, 'name' => $name, 'type' => 'interval', 'reason' => "gesperrt (letzter Versand vor {$hours} Stunden)"];
                    continue;
                }
            }
            $email = $person->getEmail();
            if ($email === null || $email === '') {
                if ($mode === 3 && !isset($players[$personId]) && !$this->hasGuardians($personId)) {
                    $unreachable[$personId] = ['personId' => $personId, 'name' => $name];
                }
                continue;
            }
            $key = strtolower($email);
            if (isset($recipients[$key])) {
                $recipients[$key]['names'][] = $name;
                continue;
            }
            $recipients[$key] = [
                'personId' => $personId, 'name' => $name, 'names' => [$name], 'email' => $email,
                'role' => isset($players[$personId]) ? 'Spielerin' : (array_keys($info['sources']) === [$personId] ? 'Weitere Person' : 'Erziehungsberechtigte'),
            ];
            $included[$personId] = array_keys($info['sources']);
        }

        foreach ($players as $playerId => $playerTeams) {
            $candidate = isset($addressees[$playerId]) && array_filter($addressees[$playerId]['sources'], static fn (?string $reason): bool => $reason === null) !== []
                && !in_array($playerId, $manual, true);
            $person    = $candidate ? $this->personDao->find($playerId) : null;
            if ($person !== null && ($person->getEmail() === null || $person->getEmail() === '') && !$this->guardianMail($playerId)) {
                $unreachable[$playerId] = ['personId' => $playerId, 'name' => $person->getDisplayName()];
            }
        }

        $copy = [];
        if ($options['copyCoaches'] ?? false) {
            $playerIds = array_unique(array_merge(...array_values($included) ?: [[]]));
            $copyTeams = [];
            foreach ($playerIds as $playerId) {
                foreach ($players[$playerId] ?? [] as $team) {
                    $copyTeams[$team] = true;
                }
            }
            foreach (array_keys($copyTeams) as $team) {
                foreach ($coaches[$team] ?? [] as $coachId) {
                    $coach = $this->personDao->find($coachId);
                    if ($coach !== null && $coach->getEmail() !== null && $coach->getEmail() !== '') {
                        $copy[$coachId] = ['personId' => $coachId, 'name' => $coach->getDisplayName(), 'email' => $coach->getEmail(), 'team' => $teams[$team]];
                    }
                }
            }
        }

        return [
            'recipients'  => array_values($recipients),
            'excluded'    => $excluded,
            'unreachable' => array_values($unreachable),
            'coaches'     => array_values($copy),
        ];
    }

    /**
     * Builds subject and text of the mail with the open assignments grouped by shift.
     *
     * @param HelperEvent $event   The event.
     * @param string|null $message Introduction of the coordinator.
     *
     * @return array{subject: string, body: string} The mail.
     */
    public function mail(HelperEvent $event, ?string $message): array
    {
        $lines = [];
        if ($message !== null && $message !== '') {
            $lines[] = $message;
            $lines[] = '';
        }
        $lines[] = "{$event->getLabel()}, {$event->getDate()}, {$event->getStartTime()}–{$event->getEndTime()}"
            . ($event->getLocation() !== null ? ", {$event->getLocation()}" : '');
        $lines[] = 'Offene Einsätze:';
        foreach ($event->getShifts() as $shift) {
            $rows = array_filter($shift->getAssignments(), static fn (HelperAssignment $assignment): bool => !$assignment->hasHelper());
            if ($rows === []) {
                continue;
            }
            $lines[] = '';
            $lines[] = "Schicht {$shift->getNumber()} ({$shift->getStartTime()}–{$shift->getEndTime()})";
            foreach ($rows as $assignment) {
                $needs = [];
                if ($assignment->getMinimumAge() !== null) {
                    $needs[] = 'ab ' . $assignment->getMinimumAge() . ' Jahren';
                }
                if ($assignment->getGroupIds() !== []) {
                    $needs[] = 'Gruppe: ' . implode(' oder ', array_map(fn (string $id): string => (string) $this->groupDao->find($id)?->getName(), $assignment->getGroupIds()));
                }
                $lines[] = '- ' . substr($assignment->getStartAt(), 11) . '–' . substr($assignment->getEndAt(), 11) . ' ' . $assignment->getLabel()
                    . ($needs === [] ? '' : ' (' . implode(', ', $needs) . ')');
            }
        }
        $lines[] = '';
        $lines[] = 'Anmeldung im Clubadmin unter «Einsätze».';

        return ['subject' => "Helfer gesucht: {$event->getLabel()} am {$event->getDate()}", 'body' => implode("\n", $lines)];
    }

    /**
     * Lists the open assignments of an event.
     *
     * @param HelperEvent $event The event.
     *
     * @return array<int, HelperAssignment> The open assignments.
     */
    private function openAssignments(HelperEvent $event): array
    {
        $open = [];
        foreach ($event->getShifts() as $shift) {
            foreach ($shift->getAssignments() as $assignment) {
                if (!$assignment->hasHelper()) {
                    $open[] = $assignment;
                }
            }
        }

        return $open;
    }

    /**
     * Finds the training or match of a player on the day of the event, unless the player cancelled.
     *
     * @param string               $playerId Id of the player.
     * @param array<int, string>   $teamIds  Teams of the player.
     * @param array<string, string> $names   Team names.
     * @param string               $date     Day of the helper event.
     *
     * @return string|null The reason, or null without a conflict.
     */
    private function conflictOf(string $playerId, array $teamIds, array $names, string $date): ?string
    {
        foreach ($teamIds as $teamId) {
            foreach ($this->teamEvents->findByTeam($teamId, $date, $date) as $event) {
                if ($event->getKind() === EventKind::ANLASS || $event->getStatus() === TeamEvent::STATUS_CANCELLED) {
                    continue;
                }
                $answer = $this->participation->find((string) $event->getId(), $playerId);
                if ($answer?->status === Participation::CANCELLED) {
                    continue;
                }
                return ucfirst($event->getKind()->value) . ' ' . ($event->getTitle() ?? $names[$teamId] ?? '') . ', ' . $date . ' ' . $event->getStartTime()
                    . ', ' . ($answer === null ? 'keine Antwort' : 'zugesagt');
            }
        }

        return null;
    }

    /**
     * Tells whether a guardian with an e-mail address exists for a player.
     *
     * @param string $playerId Id of the player.
     *
     * @return bool True when a guardian can be reached.
     */
    private function guardianMail(string $playerId): bool
    {
        foreach ($this->personDao->findGuardiansOf($playerId) as $guardian) {
            if ($guardian->getEmail() !== null && $guardian->getEmail() !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * Tells whether a person is a guardian of a player (such a person without e-mail is not listed as unreachable).
     *
     * @param string $personId Id of the person.
     *
     * @return bool True for a guardian.
     */
    private function hasGuardians(string $personId): bool
    {
        return $this->personDao->findChildrenOf($personId) !== [];
    }
}
