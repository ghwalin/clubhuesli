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
use Clubhuesli\Model\HelperEventStatus;
use Clubhuesli\Model\MembershipRole;
use Clubhuesli\Model\Participation;
use Clubhuesli\Model\TeamEvent;
use DateTimeImmutable;

/**
 * Works out who is addressed by a callout (Ausschreibung) for the open assignments of an event, and what the mail says.
 *
 * Default: players with open mandatory assignments and without a conflict on the day of the event. Optional groups:
 * players with enough assignments, coaches, other persons with assignments in the season. Guardians of a player are always included.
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
     * Default: players with open mandatory assignments and without a conflict (and their guardians). Optional groups:
     * players with enough assignments, all coaches (same conflict rule as players) and other persons with assignments in
     * the season (excluded when they already work in a shift of this event that still has open assignments).
     *
     * @param HelperEvent          $event   The event.
     * @param array<string, mixed> $options includeSatisfiedPlayers, includeCoaches, includeOtherHelpers, includeConflicts, overrideInterval, exclude (person ids).
     * @param DateTimeImmutable    $now     The moment.
     *
     * @return array<string, mixed> recipients (with `group`: player, coach or helper), excluded, unreachable.
     */
    public function recipients(HelperEvent $event, array $options, DateTimeImmutable $now): array
    {
        $conflicts = !($options['includeConflicts'] ?? false);
        $seasonId  = (int) $event->getSeasonId();
        $date      = (string) $event->getDate();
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
                $coaches[(string) $membership->getPersonId()][] = $team;
            }
        }
        $open = [];
        foreach ($this->quota->standOf($seasonId, $now)['players'] as $row) {
            $open[$row['personId']] = $row['open'] > 0;
        }
        $last   = $this->callouts->lastSentTo((string) $event->getId());
        $linked = array_values(array_filter(array_map(fn (string $id): ?TeamEvent => $this->teamEvents->find($id), $event->getGameIds())));

        // Addressees: personId => ['sources' => [sourceKey => ['group' => ..., 'reason' => conflictReason|null]]].
        $addressees = [];
        foreach ($players as $playerId => $playerTeams) {
            if (!($options['includeSatisfiedPlayers'] ?? false) && !($open[$playerId] ?? false)) {
                continue;
            }
            $reason = $conflicts ? $this->conflictOf($playerId, array_unique($playerTeams), $teams, $date, $linked) : null;
            $family = [$playerId];
            foreach ($this->personDao->findGuardiansOf($playerId) as $guardian) {
                $family[] = (string) $guardian->getId();
            }
            foreach ($family as $personId) {
                $addressees[$personId]['sources']['player:' . $playerId] = ['group' => 'player', 'reason' => $reason];
            }
        }
        if ($options['includeCoaches'] ?? false) {
            foreach ($coaches as $coachId => $coachTeams) {
                $reason = $conflicts ? $this->conflictOf($coachId, array_unique($coachTeams), $teams, $date, $linked) : null;
                $addressees[$coachId]['sources']['coach'] = ['group' => 'coach', 'reason' => $reason];
            }
        }
        if ($options['includeOtherHelpers'] ?? false) {
            $busy = $this->busyInOpenShifts($event);
            foreach ($this->helpersOfSeason($seasonId) as $personId) {
                $addressees[$personId]['sources']['helper'] = [
                    'group'  => 'helper',
                    'reason' => $conflicts && isset($busy[$personId]) ? "Einsatz in Schicht {$busy[$personId]} dieses Anlasses" : null,
                ];
            }
        }

        $recipients  = [];
        $excluded    = [];
        $unreachable = [];
        $manual      = array_map('strtolower', (array) ($options['exclude'] ?? []));
        $order       = ['player' => 0, 'coach' => 1, 'helper' => 2];
        foreach ($addressees as $personId => $info) {
            $person = $this->personDao->find($personId);
            if ($person === null) {
                continue;
            }
            $name = $person->getDisplayName();
            $free = array_filter($info['sources'], static fn (array $source): bool => $source['reason'] === null);
            if ($free === []) {
                $excluded[] = ['personId' => $personId, 'name' => $name, 'type' => 'conflict', 'reason' => (string) array_values($info['sources'])[0]['reason']];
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
            $groups = array_unique(array_column($free, 'group'));
            usort($groups, static fn (string $x, string $y): int => $order[$x] <=> $order[$y]);
            $group = $groups[0];
            $email = $person->getEmail();
            if ($email === null || $email === '') {
                if ($group !== 'player') {
                    $unreachable[$personId] = ['personId' => $personId, 'name' => $name];
                } elseif (isset($players[$personId]) && !$this->guardianMail($personId)) {
                    $unreachable[$personId] = ['personId' => $personId, 'name' => $name];
                }
                continue;
            }
            $key = strtolower($email);
            if (isset($recipients[$key])) {
                $recipients[$key]['names'][] = $name;
                if ($order[$group] < $order[$recipients[$key]['group']]) {
                    $recipients[$key]['group'] = $group;
                    $recipients[$key]['role']  = $this->roleLabel($group, isset($players[$personId]));
                }
                continue;
            }
            $recipients[$key] = [
                'personId' => $personId, 'name' => $name, 'names' => [$name], 'email' => $email,
                'group' => $group, 'role' => $this->roleLabel($group, isset($players[$personId])),
            ];
        }

        return [
            'recipients'  => array_values($recipients),
            'excluded'    => $excluded,
            'unreachable' => array_values($unreachable),
        ];
    }

    /**
     * Names the role of a recipient for the preview.
     *
     * @param string $group  player, coach or helper.
     * @param bool   $player Whether the person is a player.
     *
     * @return string The label.
     */
    private function roleLabel(string $group, bool $player): string
    {
        return match ($group) {
            'coach'  => 'Coach',
            'helper' => 'Helfer',
            default  => $player ? 'Spielerin' : 'Erziehungsberechtigte',
        };
    }

    /**
     * Lists the persons with an assignment in a (not cancelled) helper event of the season.
     *
     * @param int $seasonId Id of the season.
     *
     * @return array<int, string> The person ids.
     */
    private function helpersOfSeason(int $seasonId): array
    {
        $ids = [];
        foreach ($this->helperEvents->findAll() as $other) {
            if ((int) $other->getSeasonId() !== $seasonId || $other->getStatus() === HelperEventStatus::CANCELLED) {
                continue;
            }
            foreach ($other->getShifts() as $shift) {
                foreach ($shift->getAssignments() as $assignment) {
                    if ($assignment->getHelperId() !== null) {
                        $ids[] = $assignment->getHelperId();
                    }
                }
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Finds the persons that already work in a shift of the event which still has an open assignment.
     *
     * @param HelperEvent $event The event.
     *
     * @return array<string, int> Shift number per person id.
     */
    private function busyInOpenShifts(HelperEvent $event): array
    {
        $busy = [];
        foreach ($event->getShifts() as $shift) {
            $hasOpen = array_filter($shift->getAssignments(), static fn (HelperAssignment $assignment): bool => !$assignment->hasHelper()) !== [];
            if (!$hasOpen) {
                continue;
            }
            foreach ($shift->getAssignments() as $assignment) {
                if ($assignment->getHelperId() !== null) {
                    $busy[$assignment->getHelperId()] ??= $shift->getNumber();
                }
            }
        }

        return $busy;
    }

    /**
     * Builds subject and text of the mail with the open assignments grouped by shift.
     *
     * @param HelperEvent $event   The event.
     * @param string|null $message Introduction of the coordinator.
     * @param string      $group   player (also guardians), coach or helper: the opening sentence differs.
     *
     * @return array{subject: string, body: string} The mail.
     */
    public function mail(HelperEvent $event, ?string $message, string $group = 'player'): array
    {
        $lines = [];
        $lines[] = match ($group) {
            'coach'  => 'Als Coach bitten wir dich, deine Spielerinnen aufzufordern, sich für einen der offenen Einsätze anzumelden.',
            'helper' => 'Du hast uns in dieser Saison schon geholfen, herzlichen Dank! Dürften wir dich für diesen Anlass nochmals um Mithilfe bitten?',
            default  => 'Für diesen Anlass werden noch Helferinnen und Helfer gesucht. Bitte melde dich (oder dein Kind) für einen offenen Einsatz an.',
        };
        $lines[] = '';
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
        $lines[] = 'Anmeldung im Clubhüsli unter «Helfereinsätze».';

        return ['subject' => "Helfer gesucht: {$event->getLabel()} am {$event->getDate()}" . ($group === 'coach' ? ' (Aufruf an Coaches)' : ''), 'body' => implode("\n", $lines)];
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
     * @param array<int, TeamEvent> $linked  Matches that are linked to the helper event (they count whatever their date).
     *
     * @return string|null The reason, or null without a conflict.
     */
    private function conflictOf(string $playerId, array $teamIds, array $names, string $date, array $linked = []): ?string
    {
        foreach ($linked as $game) {
            if (!in_array((string) $game->getTeamId(), $teamIds, true) || $game->getStatus() === TeamEvent::STATUS_CANCELLED) {
                continue;
            }
            $answer = $this->participation->find((string) $game->getId(), $playerId);
            if ($answer?->status === Participation::CANCELLED) {
                continue;
            }

            return 'Verknüpftes Spiel ' . ($game->getTitle() ?? $names[(string) $game->getTeamId()] ?? '') . ', ' . $game->getDate() . ' '
                . $game->getStartTime() . ', ' . ($answer === null ? 'keine Antwort' : 'zugesagt');
        }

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
