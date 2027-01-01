<?php

declare(strict_types=1);

namespace Clubhuesli\Service;

use Clubhuesli\Dao\GroupDao;
use Clubhuesli\Dao\MembershipDao;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Model\AbstractPerson;
use Clubhuesli\Model\HelperAssignment;
use Clubhuesli\Model\HelperEvent;
use Clubhuesli\Model\HelperShift;
use Clubhuesli\Model\MembershipRole;
use Clubhuesli\Model\NaturalPerson;
use DateTimeImmutable;
use DateTimeZone;

/**
 * The rules of the registration for helper assignments: group requirement (hard), minimum age (warning with a
 * substitute), overlapping shifts (warning), players for the credit and the time limits. All times are local times.
 */
final class HelperSignupService
{
    /** Days before the start of the shift until a helper may withdraw on their own. */
    public const WITHDRAW_DAYS = 10;

    /**
     * @param MembershipReader $reader        Reader of the group hierarchy.
     * @param MembershipDao    $membershipDao Data access for memberships.
     * @param GroupDao         $groupDao      Data access for groups.
     * @param PersonDao        $personDao     Data access for persons.
     */
    public function __construct(
        private readonly MembershipReader $reader,
        private readonly MembershipDao $membershipDao,
        private readonly GroupDao $groupDao,
        private readonly PersonDao $personDao,
    ) {
    }

    /**
     * Returns the current local time.
     *
     * @return DateTimeImmutable Now in Europe/Zurich.
     */
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('Europe/Zurich'));
    }

    /**
     * Returns the start of a shift.
     *
     * @param HelperEvent $event The event.
     * @param HelperShift $shift The shift.
     *
     * @return DateTimeImmutable Local start.
     */
    public function shiftStart(HelperEvent $event, HelperShift $shift): DateTimeImmutable
    {
        return new DateTimeImmutable($event->shiftStart($shift), new DateTimeZone('Europe/Zurich'));
    }

    /**
     * Returns the end of a shift.
     *
     * @param HelperEvent $event The event.
     * @param HelperShift $shift The shift.
     *
     * @return DateTimeImmutable Local end.
     */
    public function shiftEnd(HelperEvent $event, HelperShift $shift): DateTimeImmutable
    {
        return new DateTimeImmutable($event->getDate() . ' ' . $shift->getEndTime(), new DateTimeZone('Europe/Zurich'));
    }

    /**
     * Returns the start of the event itself.
     *
     * @param HelperEvent $event The event.
     *
     * @return DateTimeImmutable Local start.
     */
    public function eventStart(HelperEvent $event): DateTimeImmutable
    {
        return new DateTimeImmutable($event->getDate() . ' ' . $event->getStartTime(), new DateTimeZone('Europe/Zurich'));
    }

    /**
     * Returns the last moment of a self-service withdrawal.
     *
     * @param HelperEvent $event The event.
     * @param HelperShift $shift The shift.
     *
     * @return DateTimeImmutable Ten days before the start of the shift.
     */
    public function withdrawUntil(HelperEvent $event, HelperShift $shift): DateTimeImmutable
    {
        return $this->shiftStart($event, $shift)->modify('-' . self::WITHDRAW_DAYS . ' days');
    }

    /**
     * Returns the message when a person lacks the groups of an assignment.
     *
     * One of the groups is enough; groups count with their sub-groups, in the season of the event.
     *
     * @param HelperEvent      $event      The event.
     * @param HelperAssignment $assignment The assignment.
     * @param string           $personId   Id of the person.
     *
     * @return string|null The message, or null when the person may take the assignment.
     */
    public function groupBlock(HelperEvent $event, HelperAssignment $assignment, string $personId): ?string
    {
        $required = $assignment->getGroupIds();
        if ($required === []) {
            return null;
        }
        if (array_intersect($required, $this->groupIdsOf($event, $personId)) !== []) {
            return null;
        }
        $names = array_map(fn (string $id): string => '«' . ($this->groupDao->find($id)?->getName() ?? '?') . '»', $required);

        return 'Für diesen Einsatz bist du nicht berechtigt (erforderlich: Gruppe ' . implode(' oder ', $names) . ')';
    }

    /**
     * Tells whether the minimum age is not met on the day of the event.
     *
     * @param HelperEvent      $event      The event.
     * @param HelperAssignment $assignment The assignment.
     * @param string           $personId   Id of the person.
     *
     * @return array{minimumAge: int, birthDateMissing: bool, text: string}|null The warning, or null when no warning applies.
     */
    public function ageWarning(HelperEvent $event, HelperAssignment $assignment, string $personId): ?array
    {
        $minimum = $assignment->getMinimumAge();
        if ($minimum === null) {
            return null;
        }
        $person    = $this->personDao->find($personId);
        $birthDate = $person instanceof NaturalPerson ? $person->getBirthDate() : null;
        if ($birthDate !== null && $birthDate->diff(new DateTimeImmutable((string) $event->getDate()))->y >= $minimum) {
            return null;
        }
        $text = "Für diesen Einsatz musst du mindestens {$minimum} Jahre alt sein. "
            . 'Akzeptiere nur, wenn ein Freund oder Familienmitglied den Einsatz für dich übernimmt';

        return [
            'minimumAge'       => $minimum,
            'birthDateMissing' => $birthDate === null,
            'text'             => $birthDate === null ? $text . ' (bei dir ist kein Geburtsdatum erfasst)' : $text,
        ];
    }

    /**
     * Tells whether a person is already registered for an assignment at the same time (touching times do not overlap).
     *
     * @param HelperAssignment $assignment The assignment to take.
     * @param string           $personId   Id of the person.
     * @param \Clubhuesli\Dao\HelperEventDao $events Data access for events.
     *
     * @return bool True when another assignment of the person overlaps.
     */
    public function overlaps(HelperAssignment $assignment, string $personId, \Clubhuesli\Dao\HelperEventDao $events): bool
    {
        foreach ($events->findAssignmentsOfHelper($personId) as $row) {
            $other = $row['assignment'];
            if ($other->getId() === $assignment->getId() || $row['event']->getStatus()->value === 'cancelled') {
                continue;
            }
            if ($other->getStartAt() < $assignment->getEndAt() && $assignment->getStartAt() < $other->getEndAt()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Lists the players of the season of an event: those who may receive a credit. Minors appear with their
     * first name and the initial of their last name only.
     *
     * @param HelperEvent $event The event.
     *
     * @return array<int, array{id: string, name: string, team: string}> The players ordered by name.
     */
    public function players(HelperEvent $event): array
    {
        if ($event->getSeasonId() === null) {
            return [];
        }
        $teams = [];
        foreach ($this->groupDao->findAll() as $group) {
            if ($group->isTeam()) {
                $teams[(string) $group->getId()] = (string) $group->getName();
            }
        }
        $day     = new DateTimeImmutable((string) $event->getDate());
        $players = [];
        foreach ($this->membershipDao->findByGroups(array_keys($teams), $event->getSeasonId()) as $membership) {
            if ($membership->getRole() !== MembershipRole::PLAYER || !$membership->hasNotLeftOn($day)) {
                continue;
            }
            $id = (string) $membership->getPersonId();
            if (isset($players[$id])) {
                continue;
            }
            $person = $this->personDao->find($id);
            if ($person !== null) {
                $players[$id] = ['id' => $id, 'name' => $this->creditName($person), 'team' => $teams[(string) $membership->getGroupId()] ?? ''];
            }
        }
        $list = array_values($players);
        usort($list, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

        return $list;
    }

    /**
     * Returns the name of the person who gets a credit, as shown to the helper.
     *
     * @param string|null $personId Id of the person.
     *
     * @return string|null The name (shortened for minors), or null.
     */
    public function creditNameOf(?string $personId): ?string
    {
        $person = $personId === null ? null : $this->personDao->find($personId);

        return $person === null ? null : $this->creditName($person);
    }

    /**
     * Returns the name under which a player appears as a credit.
     *
     * @param AbstractPerson $person The player.
     *
     * @return string First name and initial for minors, the display name otherwise.
     */
    private function creditName(AbstractPerson $person): string
    {
        if (!$person instanceof NaturalPerson || !$person->isMinor() || (string) $person->getLastName() === '') {
            return $person->getDisplayName();
        }

        return trim($person->getFirstName() . ' ' . mb_substr((string) $person->getLastName(), 0, 1) . '.');
    }

    /**
     * Tells whether a person is a player in the season of an event.
     *
     * @param HelperEvent $event    The event.
     * @param string      $personId Id of the person.
     *
     * @return bool True for a player.
     */
    public function isPlayer(HelperEvent $event, string $personId): bool
    {
        return in_array(strtolower($personId), array_column($this->players($event), 'id'), true);
    }

    /**
     * Returns the display name of a person.
     *
     * @param string|null $personId Id of the person.
     *
     * @return string|null The name, or null.
     */
    public function nameOf(?string $personId): ?string
    {
        return $personId === null ? null : $this->personDao->find($personId)?->getDisplayName();
    }

    /**
     * Returns the ids of the groups a person belongs to in the season of an event, including all parent groups.
     *
     * @param HelperEvent $event    The event.
     * @param string      $personId Id of the person.
     *
     * @return array<int, string> The group ids.
     */
    private function groupIdsOf(HelperEvent $event, string $personId): array
    {
        if ($event->getSeasonId() === null) {
            return [];
        }
        $day       = new DateTimeImmutable((string) $event->getDate());
        $hierarchy = $this->reader->hierarchy();
        $ids       = [];
        foreach ($this->membershipDao->findByPerson($personId) as $membership) {
            if ($membership->getSeasonId() !== $event->getSeasonId() || !$membership->hasNotLeftOn($day)) {
                continue;
            }
            $groupId       = (string) $membership->getGroupId();
            $ids[$groupId] = true;
            foreach ($hierarchy->ancestorsOf($groupId) as $ancestor) {
                $ids[$ancestor] = true;
            }
        }

        return array_keys($ids);
    }
}
