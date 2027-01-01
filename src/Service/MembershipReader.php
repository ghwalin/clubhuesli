<?php

declare(strict_types=1);

namespace Clubhuesli\Service;

use Clubhuesli\Dao\GroupDao;
use Clubhuesli\Dao\MembershipDao;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Dao\SeasonDao;
use Clubhuesli\Model\User;
use Clubhuesli\Model\Role;
use Clubhuesli\Model\GroupType;
use Clubhuesli\Model\Group;
use Clubhuesli\Model\GroupHierarchy;
use Clubhuesli\Model\Membership;
use Clubhuesli\Model\MembershipRole;
use Clubhuesli\Model\NaturalPerson;
use Clubhuesli\Model\Season;
use DateTimeImmutable;

/**
 * Answers the read questions around memberships: who belongs to a group in a
 * season (including the members of the child groups, which belong to the parent
 * groups transitively) and to which groups a person belongs.
 */
final class MembershipReader
{
    /**
     * @param GroupDao      $groupDao      Data access for groups.
     * @param SeasonDao     $seasonDao     Data access for seasons.
     * @param MembershipDao $membershipDao Data access for memberships.
     * @param PersonDao     $personDao     Data access for persons.
     */
    public function __construct(
        private readonly GroupDao $groupDao,
        private readonly SeasonDao $seasonDao,
        private readonly MembershipDao $membershipDao,
        private readonly PersonDao $personDao,
    ) {
    }

    /**
     * Returns the hierarchy of all groups.
     *
     * @return GroupHierarchy The hierarchy.
     */
    public function hierarchy(): GroupHierarchy
    {
        return new GroupHierarchy($this->groupDao->findLinks());
    }

    /**
     * Returns the season that contains a day.
     *
     * @param DateTimeImmutable|null $today The day; defaults to today.
     *
     * @return Season|null The current season, or null when there is none.
     */
    public function currentSeason(?DateTimeImmutable $today = null): ?Season
    {
        foreach ($this->seasonDao->findAll() as $season) {
            if ($season->isCurrent($today)) {
                return $season;
            }
        }

        return null;
    }

    /**
     * Tells whether a person is a coach of a team in the current season: the
     * assignment has the role COACH and its exit date is not reached.
     *
     * @param string                 $personId Id of the person (UUID).
     * @param DateTimeImmutable|null $today    The reference day; defaults to today.
     *
     * @return bool True when the person coaches at least one team now.
     */
    public function isCurrentCoach(string $personId, ?DateTimeImmutable $today = null): bool
    {
        $current = $this->currentSeason($today);
        if ($current === null) {
            return false;
        }
        foreach ($this->membershipDao->findByPerson($personId) as $membership) {
            if ($membership->getRole() === MembershipRole::COACH
                && $membership->getSeasonId() === $current->getId()
                && $membership->hasNotLeftOn($today)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns the ids of the teams a person coaches in the current season: the
     * assignment has the role COACH and its exit date is not reached.
     *
     * @param string                 $personId Id of the person (UUID).
     * @param DateTimeImmutable|null $today    The reference day; defaults to today.
     *
     * @return array<int, string> Ids of the teams.
     */
    public function coachedTeamIds(string $personId, ?DateTimeImmutable $today = null): array
    {
        return $this->teamIdsAs($personId, MembershipRole::COACH, $today);
    }

    /**
     * Returns the ids of the teams for which an account has the rights of a coach: all active teams for a sports
     * manager, else the teams the person coaches in the current season. The role coach is not checked here.
     *
     * @param User $user The account.
     *
     * @return array<int, string> Ids of the teams.
     */
    public function teamIdsCoachedBy(User $user): array
    {
        if (!$user->hasRole(Role::SPORTS_MANAGER)) {
            return $this->coachedTeamIds((string) $user->getPersonId());
        }
        $teams = array_filter(
            $this->groupDao->findAll(),
            static fn (Group $group): bool => $group->getGroupType() === GroupType::TEAM && $group->isActive()
        );

        return array_values(array_map(static fn (Group $group): string => (string) $group->getId(), $teams));
    }

    /**
     * Returns the ids of the teams a person plays in during the current season: the
     * assignment has the role PLAYER and its exit date is not reached.
     *
     * @param string                 $personId Id of the person (UUID).
     * @param DateTimeImmutable|null $today    The reference day; defaults to today.
     *
     * @return array<int, string> Ids of the teams.
     */
    public function playedTeamIds(string $personId, ?DateTimeImmutable $today = null): array
    {
        return $this->teamIdsAs($personId, MembershipRole::PLAYER, $today);
    }

    /**
     * Returns the ids of the groups a person belongs to in the current season, in any role: the groups of
     * its memberships (not left) and all their parent groups.
     *
     * @param string                 $personId Id of the person (UUID).
     * @param DateTimeImmutable|null $today    The reference day; defaults to today.
     *
     * @return array<int, string> Ids of the groups.
     */
    public function memberGroupIds(string $personId, ?DateTimeImmutable $today = null): array
    {
        $current = $this->currentSeason($today);
        if ($current === null) {
            return [];
        }
        $hierarchy = $this->hierarchy();
        $ids       = [];
        foreach ($this->membershipDao->findByPerson($personId) as $membership) {
            if ($membership->getSeasonId() !== $current->getId() || !$membership->hasNotLeftOn($today)) {
                continue;
            }
            $groupId = (string) $membership->getGroupId();
            $ids[$groupId] = true;
            foreach ($hierarchy->ancestorsOf($groupId) as $ancestorId) {
                $ids[$ancestorId] = true;
            }
        }

        return array_keys($ids);
    }

    /**
     * Returns the ids of all persons who belong to a group in the current season, in any role and
     * including the members of the child groups (who have not left).
     *
     * @param string                 $groupId Id of the group (UUID).
     * @param DateTimeImmutable|null $today   The reference day; defaults to today.
     *
     * @return array<int, string> Ids of the persons.
     */
    public function currentMemberIds(string $groupId, ?DateTimeImmutable $today = null): array
    {
        $current = $this->currentSeason($today);
        if ($current === null) {
            return [];
        }
        $groupIds = array_merge([$groupId], $this->hierarchy()->descendantsOf($groupId));
        $ids      = [];
        foreach ($this->membershipDao->findByGroups($groupIds) as $membership) {
            if ($membership->getSeasonId() === $current->getId() && $membership->hasNotLeftOn($today)) {
                $ids[(string) $membership->getPersonId()] = true;
            }
        }

        return array_keys($ids);
    }

    /**
     * Returns the members of groups in the current season (including the child groups) with their exit date.
     *
     * @param array<int, string>     $groupIds      Ids of the groups.
     * @param bool                   $includeFormer Whether to include persons whose exit date has passed.
     * @param DateTimeImmutable|null $today         The reference day; defaults to today.
     *
     * @return array<string, DateTimeImmutable|null> By person id the latest exit date, null when one membership has none.
     */
    public function memberExitDates(array $groupIds, bool $includeFormer = false, ?DateTimeImmutable $today = null): array
    {
        $current = $this->currentSeason($today);
        if ($current === null || $groupIds === []) {
            return [];
        }
        $hierarchy = $this->hierarchy();
        $all       = $groupIds;
        foreach ($groupIds as $groupId) {
            array_push($all, ...$hierarchy->descendantsOf($groupId));
        }
        $memberships = [];
        foreach ($this->membershipDao->findByGroups(array_values(array_unique($all)), $current->getId()) as $membership) {
            $memberships[(string) $membership->getPersonId()][] = $membership;
        }
        $day   = ($today ?? new DateTimeImmutable('today'))->setTime(0, 0);
        $exits = [];
        foreach ($memberships as $personId => $own) {
            $exit = self::effectiveExitDate($own);
            if ($includeFormer || $exit === null || $exit >= $day) {
                $exits[$personId] = $exit;
            }
        }

        return $exits;
    }

    /**
     * Returns the ids of the players of a team in the current season (those who have not left).
     *
     * @param string                 $teamId Id of the team (UUID).
     * @param DateTimeImmutable|null $today  The reference day; defaults to today.
     *
     * @return array<int, string> Ids of the persons.
     */
    public function currentPlayerIds(string $teamId, ?DateTimeImmutable $today = null): array
    {
        return $this->personIdsAs($teamId, MembershipRole::PLAYER, $today);
    }

    /**
     * Returns the ids of the coaches of a team in the current season (those who have not left).
     *
     * @param string                 $teamId Id of the team (UUID).
     * @param DateTimeImmutable|null $today  The reference day; defaults to today.
     *
     * @return array<int, string> Ids of the persons.
     */
    public function currentCoachIds(string $teamId, ?DateTimeImmutable $today = null): array
    {
        return $this->personIdsAs($teamId, MembershipRole::COACH, $today);
    }

    /**
     * @param string                 $teamId Id of the team (UUID).
     * @param MembershipRole         $role   The role in the team.
     * @param DateTimeImmutable|null $today  The reference day; defaults to today.
     *
     * @return array<int, string> Ids of the persons with this role in the current season.
     */
    private function personIdsAs(string $teamId, MembershipRole $role, ?DateTimeImmutable $today): array
    {
        $current = $this->currentSeason($today);
        if ($current === null) {
            return [];
        }
        $ids = [];
        foreach ($this->membershipDao->findByGroups([$teamId]) as $membership) {
            if ($membership->getGroupId() === $teamId
                && $membership->getRole() === $role
                && $membership->getSeasonId() === $current->getId()
                && $membership->hasNotLeftOn($today)) {
                $ids[(string) $membership->getPersonId()] = true;
            }
        }

        return array_keys($ids);
    }

    /**
     * Returns the ids of the teams in which a person has a role in the current season.
     *
     * @param string                 $personId Id of the person (UUID).
     * @param MembershipRole         $role     The role in the team.
     * @param DateTimeImmutable|null $today    The reference day; defaults to today.
     *
     * @return array<int, string> Ids of the teams.
     */
    private function teamIdsAs(string $personId, MembershipRole $role, ?DateTimeImmutable $today): array
    {
        $current = $this->currentSeason($today);
        if ($current === null) {
            return [];
        }
        $ids = [];
        foreach ($this->membershipDao->findByPerson($personId) as $membership) {
            if ($membership->getRole() === $role
                && $membership->getSeasonId() === $current->getId()
                && $membership->hasNotLeftOn($today)) {
                $ids[(string) $membership->getGroupId()] = true;
            }
        }

        return array_keys($ids);
    }

    /**
     * Lists the groups of a person in the current season only (what the person
     * sees of its own memberships).
     *
     * @param string                 $personId Id of the person (UUID).
     * @param DateTimeImmutable|null $today    The reference day; defaults to today.
     *
     * @return array{memberships: array<int, array<string, mixed>>, derived: array<int, array<string, mixed>>}
     */
    public function currentGroupsOf(string $personId, ?DateTimeImmutable $today = null): array
    {
        $current = $this->currentSeason($today);
        $all     = $this->groupsOf($personId);
        if ($current === null) {
            return ['memberships' => [], 'derived' => []];
        }
        $inCurrent = static fn (array $row): bool => $row['seasonId'] === $current->getId();

        return [
            'memberships' => array_values(array_filter($all['memberships'], $inCurrent)),
            'derived'     => array_values(array_filter($all['derived'], $inCurrent)),
        ];
    }

    /**
     * Lists the members of a group in a season.
     *
     * Direct memberships come first; persons who belong to the group only via a
     * child group appear once with the names of those child groups. Persons who
     * have left (exit date reached) are marked `former` and only listed on request.
     *
     * @param Group                  $group         The group.
     * @param Season                 $season        The season.
     * @param bool                   $includeFormer Whether to include members who have left, and
     *                                              persons of other seasons in `previousSeasons`.
     * @param DateTimeImmutable|null $today         The reference day; defaults to today.
     *
     * @return array{members: array<int, array<string, mixed>>, previousSeasons: array<int, array<string, mixed>>}
     */
    public function membersOf(
        Group $group,
        Season $season,
        bool $includeFormer = false,
        ?DateTimeImmutable $today = null
    ): array {
        $today    = ($today ?? new DateTimeImmutable('today'))->setTime(0, 0);
        $groupId  = (string) $group->getId();
        $hierarchy = $this->hierarchy();
        $groups    = $this->groupsById();
        $seasons   = $this->seasonsById();

        $descendantIds = $hierarchy->descendantsOf($groupId);
        $all           = $this->membershipDao->findByGroups(array_merge([$groupId], $descendantIds));

        $rows          = [];
        $directPersons = [];
        $derived       = [];
        foreach ($all as $membership) {
            if ($membership->getSeasonId() !== $season->getId()) {
                continue;
            }
            if ($membership->getGroupId() === $groupId) {
                $directPersons[$membership->getPersonId()] = true;
                $rows[] = ['membership' => $membership, 'via' => [], 'exitDate' => $membership->getExitDate()];
                continue;
            }
            $derived[(string) $membership->getPersonId()][] = $membership;
        }
        foreach ($derived as $personId => $memberships) {
            if (isset($directPersons[$personId])) {
                continue;
            }
            $via = [];
            foreach ($memberships as $membership) {
                $via[(string) $groups[$membership->getGroupId()]?->getName()] = true;
            }
            $rows[] = [
                'membership' => $memberships[0],
                'via'        => array_keys($via),
                'exitDate'   => self::effectiveExitDate($memberships),
            ];
        }

        $members = [];
        foreach ($rows as $row) {
            $entry = $this->describe($row['membership'], $row['exitDate'], $row['via'], $season, $today);
            if ($entry === null) {
                continue;
            }
            if ($entry['former'] && !$includeFormer) {
                continue;
            }
            $members[] = $entry;
        }
        usort($members, static function (array $a, array $b) use ($group): int {
            $order = [MembershipRole::COACH->value => 0, MembershipRole::PLAYER->value => 1, MembershipRole::MEMBER->value => 2];
            if ($group->isTeam() && $a['role'] !== $b['role']) {
                return $order[$a['role']] <=> $order[$b['role']];
            }

            return strcmp($a['sortKey'], $b['sortKey']);
        });

        $previous = [];
        if ($includeFormer) {
            $shown = array_column($members, 'personId');
            $names = [];
            foreach ($all as $membership) {
                $personId = (string) $membership->getPersonId();
                if ($membership->getSeasonId() === $season->getId() || in_array($personId, $shown, true)) {
                    continue;
                }
                $names[$personId][(string) $seasons[$membership->getSeasonId()]?->getName()] = $membership->getExitDate();
            }
            foreach ($names as $personId => $seasonNames) {
                $person = $this->personDao->find($personId);
                if ($person === null) {
                    continue;
                }
                $previous[] = [
                    'personId'    => $personId,
                    'displayName' => $person->getDisplayName(),
                    'personType'  => $person->getPersonType()->value,
                    'seasons'     => array_keys($seasonNames),
                    'sortKey'     => self::sortKey($person),
                ];
            }
            usort($previous, static fn (array $a, array $b): int => strcmp($a['sortKey'], $b['sortKey']));
        }

        return ['members' => $members, 'previousSeasons' => $previous];
    }

    /**
     * Returns the names of the groups every person belongs to in the current season (not left),
     * including the parent groups. Reads all memberships at once, for lists of persons.
     *
     * @param DateTimeImmutable|null $today The reference day; defaults to today.
     *
     * @return array<string, array<int, string>> Sorted group names by person id.
     */
    public function groupNamesByPerson(?DateTimeImmutable $today = null): array
    {
        $current = $this->currentSeason($today);
        $groups  = $this->groupsById();
        if ($current === null || $groups === []) {
            return [];
        }
        $hierarchy = $this->hierarchy();
        $names     = [];
        foreach ($this->membershipDao->findByGroups(array_map('strval', array_keys($groups)), $current->getId()) as $membership) {
            if (!$membership->hasNotLeftOn($today)) {
                continue;
            }
            $groupId = (string) $membership->getGroupId();
            foreach (array_merge([$groupId], $hierarchy->ancestorsOf($groupId)) as $id) {
                $name = (string) $groups[$id]?->getName();
                $names[(string) $membership->getPersonId()][$name] = $name;
            }
        }

        return array_map(static function (array $own): array {
            sort($own, SORT_NATURAL | SORT_FLAG_CASE);

            return $own;
        }, $names);
    }

    /**
     * Lists the groups of a person: the direct memberships and the memberships
     * derived from child groups, all seasons.
     *
     * @param string $personId Id of the person (UUID).
     *
     * @return array{memberships: array<int, array<string, mixed>>, derived: array<int, array<string, mixed>>}
     */
    public function groupsOf(string $personId): array
    {
        $hierarchy = $this->hierarchy();
        $groups    = $this->groupsById();
        $seasons   = $this->seasonsById();
        $direct    = $this->membershipDao->findByPerson($personId);

        $directKeys = [];
        $memberships = [];
        foreach ($direct as $membership) {
            $directKeys[$membership->getGroupId() . '-' . $membership->getSeasonId()] = true;
            $season = $seasons[$membership->getSeasonId()] ?? null;
            $group  = $groups[$membership->getGroupId()] ?? null;
            $memberships[] = $membership->toArray() + [
                'groupName'   => $group?->getName(),
                'groupType'   => $group?->getGroupType()?->value,
                'seasonName'  => $season?->getName(),
                'seasonStart' => $season?->getStartDate()?->format('Y-m-d'),
                'seasonEnd'   => $season?->getEndDate()?->format('Y-m-d'),
            ];
        }

        $buckets = [];
        foreach ($direct as $membership) {
            foreach ($hierarchy->ancestorsOf((string) $membership->getGroupId()) as $ancestorId) {
                $key = $ancestorId . '-' . $membership->getSeasonId();
                if (isset($directKeys[$key])) {
                    continue;
                }
                $buckets[$key]['groupId']   = $ancestorId;
                $buckets[$key]['seasonId']  = $membership->getSeasonId();
                $buckets[$key]['entries'][] = $membership;
            }
        }
        $derived = [];
        foreach ($buckets as $bucket) {
            $via = [];
            foreach ($bucket['entries'] as $membership) {
                $via[(string) ($groups[$membership->getGroupId()]?->getName())] = true;
            }
            $season    = $seasons[$bucket['seasonId']] ?? null;
            $derived[] = [
                'groupId'     => $bucket['groupId'],
                'groupName'   => $groups[$bucket['groupId']]?->getName(),
                'seasonId'    => $bucket['seasonId'],
                'seasonName'  => $season?->getName(),
                'seasonStart' => $season?->getStartDate()?->format('Y-m-d'),
                'via'         => array_keys($via),
                'exitDate'    => self::effectiveExitDate($bucket['entries'])?->format('Y-m-d'),
            ];
        }

        $byRecent = static fn (array $a, array $b): int => strcmp((string) $b['seasonStart'], (string) $a['seasonStart']);
        usort($memberships, $byRecent);
        usort($derived, $byRecent);

        return ['memberships' => $memberships, 'derived' => $derived];
    }

    /**
     * Returns the exit date a derived membership has: the person stays a member
     * of the parent group as long as one child membership lasts.
     *
     * @param array<int, Membership> $memberships The memberships in the child groups.
     *
     * @return DateTimeImmutable|null The latest exit date, or null when one membership has none.
     */
    public static function effectiveExitDate(array $memberships): ?DateTimeImmutable
    {
        $latest = null;
        foreach ($memberships as $membership) {
            $exit = $membership->getExitDate();
            if ($exit === null) {
                return null;
            }
            if ($latest === null || $exit > $latest) {
                $latest = $exit;
            }
        }

        return $latest;
    }

    /**
     * Builds one row of a member list.
     *
     * @param Membership             $membership Membership the row is based on.
     * @param DateTimeImmutable|null $exitDate   Effective exit date.
     * @param array<int, string>     $via        Names of the child groups for a derived membership.
     * @param Season                 $season     The season.
     * @param DateTimeImmutable      $today      The reference day.
     *
     * @return array<string, mixed>|null The row, or null when the person no longer exists.
     */
    private function describe(
        Membership $membership,
        ?DateTimeImmutable $exitDate,
        array $via,
        Season $season,
        DateTimeImmutable $today
    ): ?array {
        $person = $this->personDao->find((string) $membership->getPersonId());
        if ($person === null) {
            return null;
        }
        $former = $season->isCurrent($today) && $exitDate !== null && $exitDate < $today;

        return [
            'membershipId' => $via === [] ? $membership->getId() : null,
            'derived'      => $via !== [],
            'via'          => $via,
            'personId'     => $person->getId(),
            'displayName'  => $person->getDisplayName(),
            'firstName'    => $person instanceof NaturalPerson ? ($person->getFirstName() ?? '') : '',
            'lastName'     => $person instanceof NaturalPerson ? ($person->getLastName() ?? '') : $person->getDisplayName(),
            'personType'   => $person->getPersonType()->value,
            'role'         => $via === [] ? $membership->getRole()->value : MembershipRole::MEMBER->value,
            'roleLabel'    => $via === [] ? $membership->getRole()->label() : MembershipRole::MEMBER->label(),
            'function'     => $via === [] ? $membership->getFunction() : null,
            'shirtNumber'  => $via === [] ? $membership->getShirtNumber() : null,
            'exitDate'     => $exitDate?->format('Y-m-d'),
            'former'       => $former,
            'sortKey'      => self::sortKey($person),
        ];
    }

    /**
     * Returns the key by which persons are sorted: last name, then first name.
     *
     * @param \Clubhuesli\Model\AbstractPerson $person The person.
     *
     * @return string The sort key.
     */
    private static function sortKey(\Clubhuesli\Model\AbstractPerson $person): string
    {
        if ($person instanceof NaturalPerson) {
            return mb_strtolower(($person->getLastName() ?? '') . ' ' . ($person->getFirstName() ?? ''));
        }

        return mb_strtolower($person->getDisplayName());
    }

    /**
     * Returns all groups keyed by id.
     *
     * @return array<int, Group> The groups.
     */
    private function groupsById(): array
    {
        $groups = [];
        foreach ($this->groupDao->findAll() as $group) {
            $groups[(string) $group->getId()] = $group;
        }

        return $groups;
    }

    /**
     * Returns all seasons keyed by id.
     *
     * @return array<int, Season> The seasons.
     */
    private function seasonsById(): array
    {
        $seasons = [];
        foreach ($this->seasonDao->findAll() as $season) {
            $seasons[(int) $season->getId()] = $season;
        }

        return $seasons;
    }
}
