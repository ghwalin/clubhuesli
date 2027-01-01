<?php

declare(strict_types=1);

namespace Clubhuesli\Controller;

use Clubhuesli\Dao\GroupDao;
use Clubhuesli\Dao\HelperEventDao;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Http\HttpException;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\EventKind;
use Clubhuesli\Model\HelperAssignment;
use Clubhuesli\Model\HelperEvent;
use Clubhuesli\Model\HelperEventStatus;
use Clubhuesli\Model\NaturalPerson;
use Clubhuesli\Model\Participation;
use Clubhuesli\Model\PersonType;
use Clubhuesli\Model\Role;
use Clubhuesli\Model\TeamEvent;
use Clubhuesli\Model\User;
use Clubhuesli\Service\HelperQuotaService;
use Clubhuesli\Service\HelperSignupService;
use Clubhuesli\Service\HelperStatistics;
use Clubhuesli\Service\MembershipReader;
use Clubhuesli\Service\ParticipationService;

/**
 * REST endpoints that show the assignments per event: the list for every account, the statistics and the print view
 * for the helper coordinator and the admin.
 *
 * Names, substitutes and remarks of other helpers are only delivered to the managers.
 */
final class HelperOverviewController
{
    /** Name of the group of the active members. */
    private const ACTIVE_MEMBER_GROUP = 'Aktivmitglied';

    /**
     * @param HelperEventDao       $events        Data access for helper events.
     * @param PersonDao            $personDao     Data access for persons.
     * @param HelperSignupService  $service       The rules of the registration.
     * @param ParticipationService $participation Answers to trainings and matches (for the collision).
     * @param HelperStatistics     $statistics    The numbers of an event.
     * @param Session              $session       Session of the current request.
     * @param HelperQuotaService   $quota         The mandatory assignments of the players.
     * @param MembershipReader     $reader        Current memberships.
     * @param GroupDao             $groupDao      Data access for groups.
     */
    public function __construct(
        private readonly HelperEventDao $events,
        private readonly PersonDao $personDao,
        private readonly HelperSignupService $service,
        private readonly ParticipationService $participation,
        private readonly HelperStatistics $statistics,
        private readonly Session $session,
        private readonly HelperQuotaService $quota,
        private readonly MembershipReader $reader,
        private readonly GroupDao $groupDao,
    ) {
    }

    /**
     * Lists the events with their assignments: `GET /api/helper/available`.
     *
     * Query: `from`, `to` (a given `from` shows past events with all shifts), `seasonId`, `includeCancelled=1`,
     * `includeConflicts=1`, `onlyOpen=1`. Without `from` only upcoming events and shifts that are not over are shown.
     *
     * @param Request $request The request.
     *
     * @return Response The events with shifts, assignments and the coverage.
     */
    public function events(Request $request): Response
    {
        $user    = $this->session->requireUser();
        $manager = $this->isManager($user);
        $now     = $this->service->now();
        $from    = $this->day($request->getQueryParam('from'));
        $to      = $this->day($request->getQueryParam('to'));
        $season  = $request->getQueryParam('seasonId');
        $cancelled = $request->getQueryParam('includeCancelled') === '1';
        $conflicts = $request->getQueryParam('includeConflicts') === '1';
        $onlyOpen  = $request->getQueryParam('onlyOpen') === '1';
        $busy      = $manager ? [] : $this->busyDays((string) $user->getPersonId(), $from ?? $now->format('Y-m-d'), $to);

        $list = [];
        foreach ($this->events->findAll($from ?? $now->format('Y-m-d')) as $event) {
            if (($to !== null && (string) $event->getDate() > $to) || ($season !== null && $season !== '' && (string) $event->getSeasonId() !== $season)) {
                continue;
            }
            if ($event->getStatus() === HelperEventStatus::CANCELLED && !$cancelled) {
                continue;
            }
            $collides = isset($busy[(string) $event->getDate()]);
            if ($collides && !$conflicts) {
                continue;
            }
            $shifts = [];
            foreach ($event->getShifts() as $shift) {
                if ($from === null && $this->service->shiftEnd($event, $shift) < $now) {
                    continue;
                }
                $assignments = [];
                foreach ($shift->getAssignments() as $assignment) {
                    if ($onlyOpen && $assignment->hasHelper()) {
                        continue;
                    }
                    $assignments[] = $this->describe($event, $assignment, $user, $manager);
                }
                $shifts[] = [
                    'number' => $shift->getNumber(), 'startTime' => $shift->getStartTime(), 'endTime' => $shift->getEndTime(),
                    'assignments' => $assignments,
                ];
            }
            if ($shifts === []) {
                continue;
            }
            $numbers = $this->statistics->of($event);
            $list[]  = $event->toArray() + [
                'covered'  => $numbers['registered'],
                'total'    => $numbers['planned'],
                'conflict' => $collides,
                'shifts'   => $shifts,
            ];
        }

        return Response::ok(['events' => $list]);
    }

    /**
     * Shows the numbers of every event: `GET /api/helper/statistics` (managers only).
     *
     * Query: `seasonId`, `from`, `to`, `onlyOpen=1` (only events with open assignments).
     *
     * @param Request $request The request.
     *
     * @return Response One row per event.
     */
    public function overview(Request $request): Response
    {
        $this->requireManager();
        $from   = $this->day($request->getQueryParam('from'));
        $to     = $this->day($request->getQueryParam('to'));
        $season = $request->getQueryParam('seasonId');
        $rows   = [];
        foreach ($this->events->findAll($from) as $event) {
            if (($to !== null && (string) $event->getDate() > $to) || ($season !== null && $season !== '' && (string) $event->getSeasonId() !== $season)) {
                continue;
            }
            $numbers = $this->statistics->of($event);
            if ($request->getQueryParam('onlyOpen') === '1' && $numbers['open'] === 0) {
                continue;
            }
            unset($numbers['byShift'], $numbers['byType']);
            $rows[] = $event->toArray() + $numbers;
        }

        return Response::ok(['events' => $rows]);
    }

    /**
     * Lists the contact data of members: `GET /api/helper/members` (managers only).
     *
     * By default only the players with mandatory assignments in the current season are listed, with
     * `includeActive=1` also all members of the group «Aktivmitglied» (including its child groups).
     *
     * Query: `search`, `includeActive=1`. Only name, e-mail address, phone and age are delivered (the age matters for some assignments);
     * address, birth date, person number, AHV and J+S number, note and consent never leave this endpoint.
     *
     * @param Request $request The request.
     *
     * @return Response `members`, one entry per natural person.
     */
    public function members(Request $request): Response
    {
        $this->requireManager();
        $shown   = $this->shownMemberIds($request->getQueryParam('includeActive') === '1');
        $members = [];
        foreach ($this->personDao->findAll($request->getQueryParam('search'), PersonType::NATURAL) as $person) {
            if (!$person instanceof NaturalPerson || !isset($shown[strtolower((string) $person->getId())])) {
                continue;
            }
            $members[] = [
                'id'          => $person->getId(),
                'displayName' => $person->getDisplayName(),
                'email'       => $person->getMailAddress(),
                'phone'       => $person->getPhone(),
                'age'         => $person->getAge(),
            ];
        }

        return Response::ok(['members' => $members]);
    }

    /**
     * Returns the persons of the member list in the current season.
     *
     * @param bool $includeActive Whether to add all active members.
     *
     * @return array<string, true> Ids of the persons as keys.
     */
    private function shownMemberIds(bool $includeActive): array
    {
        $season = $this->reader->currentSeason($this->service->now());
        if ($season === null) {
            return [];
        }
        $ids = [];
        foreach ($this->quota->standOf((int) $season->getId(), $this->service->now())['players'] as $player) {
            if ($player['required'] > 0) {
                $ids[strtolower($player['personId'])] = true;
            }
        }
        if (!$includeActive) {
            return $ids;
        }
        foreach ($this->groupDao->findAll() as $group) {
            if ($group->getName() === self::ACTIVE_MEMBER_GROUP) {
                foreach ($this->reader->currentMemberIds((string) $group->getId(), $this->service->now()) as $id) {
                    $ids[strtolower($id)] = true;
                }
            }
        }

        return $ids;
    }

    /**
     * Shows the numbers of one event by assignment type and shift: `GET /api/helper/events/{id}/statistics`.
     *
     * @param Request               $request    The request.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The event with its numbers.
     */
    public function statistics(Request $request, array $parameters): Response
    {
        $this->requireManager();
        $event = $this->event($parameters['id']);

        return Response::ok(['event' => $event->toArray(), 'statistics' => $this->statistics->of($event)]);
    }

    /**
     * Returns the data of the print view of an event: `GET /api/helper/events/{id}/print` (managers only).
     *
     * @param Request               $request    The request.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The event with shifts and all assignments with names, no phone numbers or e-mail addresses.
     */
    public function print(Request $request, array $parameters): Response
    {
        $user  = $this->requireManager();
        $event = $this->event($parameters['id']);
        $shifts = [];
        foreach ($event->getShifts() as $shift) {
            $shifts[] = [
                'number' => $shift->getNumber(), 'startTime' => $shift->getStartTime(), 'endTime' => $shift->getEndTime(),
                'assignments' => array_map(
                    fn (HelperAssignment $assignment): array => $this->describe($event, $assignment, $user, true),
                    $shift->getAssignments()
                ),
            ];
        }

        return Response::ok(['event' => $event->toArray() + ['shifts' => $shifts]]);
    }

    /**
     * Names the minimum age of an open assignment; persons who are too young (or without a birth date) also read
     * that they need a substitute.
     *
     * @param HelperEvent      $event      The event.
     * @param HelperAssignment $assignment The assignment.
     * @param string           $personId   Id of the logged-in person.
     *
     * @return string|null The hint, or null for a taken assignment or one without minimum age.
     */
    private function ageHint(HelperEvent $event, HelperAssignment $assignment, string $personId): ?string
    {
        if ($assignment->hasHelper() || $assignment->getMinimumAge() === null) {
            return null;
        }
        $hint = 'Mindestalter ' . $assignment->getMinimumAge() . ' Jahre';

        return $this->service->ageWarning($event, $assignment, $personId) === null ? $hint : $hint . ' – nur mit Vertretung';
    }

    /**
     * Describes an assignment; the helper is only named for managers and for the own assignment.
     *
     * @param HelperEvent      $event      The event.
     * @param HelperAssignment $assignment The assignment.
     * @param User             $user       The logged-in account.
     * @param bool             $manager    True when names may be shown.
     *
     * @return array<string, mixed> The description.
     */
    private function describe(HelperEvent $event, HelperAssignment $assignment, User $user, bool $manager): array
    {
        $personId = (string) $user->getPersonId();
        $own      = $assignment->getHelperId() === strtolower($personId);
        $block    = $assignment->hasHelper() ? null : $this->service->groupBlock($event, $assignment, $personId);
        $data     = [
            'id'          => $assignment->getId(),
            'label'       => $assignment->getLabel(),
            'startAt'     => $assignment->getStartAt(),
            'endAt'       => $assignment->getEndAt(),
            'description' => $assignment->getDescription(),
            'infoUrl'     => $assignment->getInfoUrl(),
            'minimumAge'  => $assignment->getMinimumAge(),
            'state'       => $own ? 'mine' : ($assignment->hasHelper() ? 'taken' : 'open'),
            'eligible'    => $block === null,
            'blockReason' => $block,
            'ageHint'     => $this->ageHint($event, $assignment, $personId),
        ];
        if ($manager || $own) {
            $values = $assignment->toArray();
            $data  += [
                'helperName'     => $this->service->nameOf($assignment->getHelperId()),
                'substituteName' => $values['substituteName'] ?? null,
                'remark'         => $assignment->getRemark(),
                'status'         => $assignment->getStatus()->value,
            ];
        }

        return $data;
    }

    /**
     * Returns the days on which the person (or a child) has a training or match without having cancelled.
     *
     * @param string      $personId Id of the person.
     * @param string      $from     First day.
     * @param string|null $to       Last day.
     *
     * @return array<string, true> The days.
     */
    private function busyDays(string $personId, string $from, ?string $to): array
    {
        $ids = [strtolower($personId)];
        foreach ($this->personDao->findChildrenOf($personId) as $child) {
            $ids[] = strtolower($child['id']);
        }
        $days = [];
        foreach ($ids as $id) {
            foreach ($this->participation->eventsOf($id, $from, $to) as $event) {
                if ($event->getKind() === EventKind::EVENT || $event->getStatus() === TeamEvent::STATUS_CANCELLED) {
                    continue;
                }
                if ($this->participation->answerOf($event, $id)?->status === Participation::CANCELLED) {
                    continue;
                }
                $days[(string) $event->getDate()] = true;
            }
        }

        return $days;
    }

    /**
     * Normalises a `YYYY-MM-DD` query value.
     *
     * @param string|null $value The raw value.
     *
     * @return string|null The day, or null when empty or invalid.
     */
    private function day(?string $value): ?string
    {
        return $value !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : null;
    }

    /**
     * Loads an event.
     *
     * @param string $id Id of the event.
     *
     * @return HelperEvent The event.
     *
     * @throws HttpException When the event does not exist.
     */
    private function event(string $id): HelperEvent
    {
        return $this->events->find($id) ?? throw HttpException::notFound('Anlass nicht gefunden');
    }

    /**
     * Requires the helper coordinator or the admin.
     *
     * @return User The account.
     *
     * @throws HttpException When the account has no right.
     */
    private function requireManager(): User
    {
        return $this->session->requireRole([Role::ADMIN, Role::HELPER_COORDINATOR]);
    }

    /**
     * Tells whether the account manages the helper assignments.
     *
     * @param User $user The account.
     *
     * @return bool True for the helper coordinator and the admin.
     */
    private function isManager(User $user): bool
    {
        return $user->hasAnyRole([Role::ADMIN, Role::HELPER_COORDINATOR]);
    }
}
