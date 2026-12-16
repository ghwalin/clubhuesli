<?php

declare(strict_types=1);

namespace Clubhuesli\Service;

use Clubhuesli\Dao\GroupDao;
use Clubhuesli\Dao\HelperEventDao;
use Clubhuesli\Dao\HelperQuotaDao;
use Clubhuesli\Dao\MembershipDao;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Model\GroupStatus;
use Clubhuesli\Model\GroupType;
use Clubhuesli\Model\HelperAssignment;
use Clubhuesli\Model\HelperAssignmentStatus;
use Clubhuesli\Model\HelperEventStatus;
use Clubhuesli\Model\MembershipRole;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Calculates the mandatory assignments of the players and how many they have done, planned and still owe.
 *
 * The only place where the duty of a player is calculated: the override of the season wins, otherwise the highest number
 * of the teams the player plays in. Only the credit counts (an assignment is credited to exactly one person).
 */
final class HelperQuotaService
{
    /** Days after the end of an assignment on which a registration counts as done when nobody changed it. */
    public const DONE_AFTER_DAYS = 7;

    /**
     * @param HelperQuotaDao $quotas      Numbers and overrides.
     * @param HelperEventDao $events      Helper events.
     * @param GroupDao       $groupDao    Groups.
     * @param MembershipDao  $memberships Memberships.
     * @param PersonDao      $personDao   Persons.
     */
    public function __construct(
        private readonly HelperQuotaDao $quotas,
        private readonly HelperEventDao $events,
        private readonly GroupDao $groupDao,
        private readonly MembershipDao $memberships,
        private readonly PersonDao $personDao,
    ) {
    }

    /**
     * Tells whether an assignment counts as done: set to done, or registered and 7 days over without a change.
     *
     * @param HelperAssignment  $assignment The assignment.
     * @param DateTimeImmutable $now        The moment.
     *
     * @return bool True when done.
     */
    public function isDone(HelperAssignment $assignment, DateTimeImmutable $now): bool
    {
        if ($assignment->getStatus() === HelperAssignmentStatus::DONE) {
            return true;
        }
        if ($assignment->getStatus() !== HelperAssignmentStatus::REGISTERED) {
            return false;
        }
        $end = new DateTimeImmutable($assignment->getEndAt(), new DateTimeZone('Europe/Zurich'));

        return $end->modify('+' . self::DONE_AFTER_DAYS . ' days') <= $now;
    }

    /**
     * Returns the active teams with their number for a season.
     *
     * @param int $seasonId Id of the season.
     *
     * @return array<int, array{groupId: string, name: string, required: int|null}> The teams (`required` is null without a number).
     */
    public function teams(int $seasonId): array
    {
        $numbers = $this->quotas->quotasOf($seasonId);
        $teams   = [];
        foreach ($this->groupDao->findAll() as $group) {
            if ($group->getGroupType() === GroupType::TEAM && $group->getStatus() === GroupStatus::ACTIVE) {
                $teams[] = ['groupId' => (string) $group->getId(), 'name' => (string) $group->getName(), 'required' => $numbers[$group->getId()] ?? null];
            }
        }

        return $teams;
    }

    /**
     * Returns the stand of every player of a season.
     *
     * @param int                    $seasonId Id of the season.
     * @param DateTimeImmutable      $now      The moment.
     * @param array<int, string>|null $teamIds Only players of these teams, null = all teams.
     *
     * @return array<string, mixed> `players` (stand per player) and `withoutCredit` (assignments of the season without credit).
     */
    public function standOf(int $seasonId, DateTimeImmutable $now, ?array $teamIds = null): array
    {
        $numbers   = $this->quotas->quotasOf($seasonId);
        $overrides = $this->quotas->overridesOf($seasonId);
        $teamNames = [];
        foreach ($this->groupDao->findAll() as $group) {
            if ($group->getGroupType() === GroupType::TEAM && $group->getStatus() === GroupStatus::ACTIVE) {
                $teamNames[(string) $group->getId()] = (string) $group->getName();
            }
        }
        $players = [];
        foreach ($this->memberships->findByGroups(array_keys($teamNames), $seasonId) as $membership) {
            $team = (string) $membership->getGroupId();
            if ($membership->getRole() !== MembershipRole::PLAYER || $membership->getExitDate() !== null || ($teamIds !== null && !in_array($team, $teamIds, true))) {
                continue;
            }
            $players[(string) $membership->getPersonId()][$team] = $teamNames[$team];
        }

        [$done, $planned, $withoutCredit] = $this->counts($seasonId, $now);
        $rows = [];
        foreach ($players as $personId => $teams) {
            $teamRequired = max(array_map(static fn (string $team): int => $numbers[$team] ?? 0, array_keys($teams)));
            $override     = $overrides[$personId] ?? null;
            $required     = $override['required'] ?? $teamRequired;
            $rows[]       = [
                'personId'  => $personId,
                'name'      => (string) $this->personDao->find($personId)?->getDisplayName(),
                'teams'     => array_values($teams),
                'required'  => $required,
                'overridden' => $override !== null,
                'reason'    => $override['reason'] ?? null,
                'done'      => $done[$personId] ?? 0,
                'planned'   => $planned[$personId] ?? 0,
                'open'      => max(0, $required - ($done[$personId] ?? 0)),
            ];
        }
        usort($rows, static fn (array $a, array $b): int => $a['name'] <=> $b['name']);

        return ['players' => $rows, 'withoutCredit' => $withoutCredit];
    }

    /**
     * Counts the done and planned assignments per credited person in a season.
     *
     * @param int               $seasonId Id of the season.
     * @param DateTimeImmutable $now      The moment.
     *
     * @return array{0: array<string, int>, 1: array<string, int>, 2: int} Done and planned per person, and the number without credit.
     */
    private function counts(int $seasonId, DateTimeImmutable $now): array
    {
        $done          = [];
        $planned       = [];
        $withoutCredit = 0;
        foreach ($this->events->findAll() as $event) {
            if ($event->getSeasonId() !== $seasonId || $event->getStatus() === HelperEventStatus::CANCELLED) {
                continue;
            }
            foreach ($event->getShifts() as $shift) {
                foreach ($shift->getAssignments() as $assignment) {
                    if (!$assignment->hasHelper() || $assignment->getStatus() === HelperAssignmentStatus::NO_SHOW) {
                        continue;
                    }
                    $credit = $assignment->getCreditedPersonId();
                    if ($credit === null) {
                        $withoutCredit++;
                    } elseif ($this->isDone($assignment, $now)) {
                        $done[$credit] = ($done[$credit] ?? 0) + 1;
                    } else {
                        $planned[$credit] = ($planned[$credit] ?? 0) + 1;
                    }
                }
            }
        }

        return [$done, $planned, $withoutCredit];
    }
}
