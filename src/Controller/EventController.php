<?php

declare(strict_types=1);

namespace Clubhuesli\Controller;

use Clubhuesli\Dao\GroupDao;
use Clubhuesli\Dao\JsAttendanceDao;
use Clubhuesli\Dao\JsOfferDao;
use Clubhuesli\Dao\TeamEventDao;
use Clubhuesli\Http\HttpException;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\EventKind;
use Clubhuesli\Model\Group;
use Clubhuesli\Model\JsOffer;
use Clubhuesli\Model\Role;
use Clubhuesli\Model\TeamEvent;
use Clubhuesli\Service\MembershipReader;
use Clubhuesli\Service\ParticipationService;
use Clubhuesli\Uuid;
use Clubhuesli\Validation\ValidationException;
use DateTimeImmutable;

/**
 * REST endpoints for the trainings and matches of a team. Only a coach of the team
 * creates, changes, cancels and deletes events (checked here, not only in the
 * user interface); admin and Geschäftsstelle may read the calendar of every team,
 * a coach the one of its own teams.
 */
final class EventController
{
    /** Distance in days between the events of a series, by the value of `repeat`. */
    private const REPEAT_DAYS = ['woechentlich' => 7, 'zweiwoechentlich' => 14];

    /** Value of `scope` for «this event and all following of the series». */
    private const SCOPE_FOLLOWING = 'folgende';

    /**
     * @param TeamEventDao    $eventDao Data access for events.
     * @param GroupDao        $groupDao Data access for groups.
     * @param MembershipReader $reader  Read service for memberships (the teams of a coach).
     * @param Session         $session  Session of the current request.
     * @param ParticipationService $participation Rules of registration (absences of new events, answers of moved or deleted ones).
     */
    public function __construct(
        private readonly TeamEventDao $eventDao,
        private readonly GroupDao $groupDao,
        private readonly MembershipReader $reader,
        private readonly Session $session,
        private readonly ParticipationService $participation,
        private readonly JsOfferDao $offerDao,
        private readonly JsAttendanceDao $attendanceDao,
    ) {
    }

    /**
     * Lists the events of a team: `GET /api/teams/{id}/events`.
     *
     * @param Request               $request    Request with the optional filters `from`, `to` (`YYYY-MM-DD`) and `kind`.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The events in chronological order.
     *
     * @throws HttpException When the team does not exist or the person may not read it.
     */
    public function index(Request $request, array $parameters): Response
    {
        $team = $this->loadTeam((string) $parameters['id']);
        $this->requireReader((string) $team->getId());
        $data = $this->listFor($request, $team)->getData();
        foreach ($data['events'] as &$event) {
            if ($event['kind'] === EventKind::EVENT->value && $this->attendanceDao->find((string) $event['id'])['trainingDay']) {
                $event['trainingDay'] = true;
            }
        }
        unset($event);

        return Response::ok($data + ['canEdit' => $this->mayPlan($this->session->requireUser(), (string) $team->getId())]);
    }

    /**
     * Lists the events of any group: `GET /api/groups/{id}/events`. Only for admin and Geschäftsstelle.
     *
     * @param Request               $request    Request with the optional filters `from`, `to` and `kind`.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The events in chronological order; `coaches` tells whether the person coaches the group and so
     *                  keeps the attendance of its trainings and matches.
     *
     * @throws HttpException When the group does not exist or the person is no admin or Geschäftsstelle.
     */
    public function indexForGroup(Request $request, array $parameters): Response
    {
        $this->session->requireRole([Role::ADMIN, Role::OFFICE]);

        $group    = $this->loadGroup((string) $parameters['id']);
        $response = $this->listFor($request, $group);

        return Response::ok($response->getData() + ['coaches' => $this->coaches($this->session->requireUser(), (string) $group->getId())]);
    }

    /**
     * Lists the events of a group.
     *
     * @param Request $request Request with the optional filters.
     * @param Group   $team    The group.
     *
     * @return Response The events.
     */
    private function listFor(Request $request, Group $team): Response
    {

        $kind = EventKind::tryFrom(strtolower((string) $request->getQueryParam('kind', '')));
        $from = $this->optionalDay($request->getQueryParam('from'), 'from');
        $to   = $this->optionalDay($request->getQueryParam('to'), 'to');
        $events = $this->eventDao->findByTeam((string) $team->getId(), $from, $to, $kind);

        return Response::ok([
            'team'   => $team->toArray(),
            'events' => array_map(static fn (TeamEvent $event): array => $event->toArray(), $events),
        ]);
    }

    /**
     * Returns when a team reminds of its events: `GET /api/teams/{id}/reminders`. Only for its coaches.
     *
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response `{"days": [10, 5]}`; empty when nobody is reminded.
     *
     * @throws HttpException When the team does not exist or the person is not a coach of it.
     */
    public function reminders(array $parameters): Response
    {
        $team = $this->loadTeam((string) $parameters['id']);
        $this->requireCoachOf((string) $team->getId());

        return Response::ok(['days' => $this->groupDao->reminderSetting((string) $team->getId())['days']]);
    }

    /**
     * Sets when a team reminds of its events: `PUT /api/teams/{id}/reminders`. Only for its coaches.
     *
     * @param Request               $request    Request with `days`: text like `10, 5`; empty switches the reminders off.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The stored days.
     *
     * @throws HttpException       When the team does not exist or the person is not a coach of it.
     * @throws ValidationException When the days are not valid.
     */
    public function updateReminders(Request $request, array $parameters): Response
    {
        $team = $this->loadTeam((string) $parameters['id']);
        $this->requireCoachOf((string) $team->getId());

        $value = $request->getBody()['days'] ?? null;
        $parts = is_string($value) ? preg_split('/[\s,;]+/', $value, -1, PREG_SPLIT_NO_EMPTY) : null;
        $valid = $parts !== null && count($parts) <= 5;
        foreach ($parts ?? [] as $part) {
            $valid = $valid && ctype_digit($part) && (int) $part >= 1 && (int) $part <= 60;
        }
        if (!$valid) {
            throw new ValidationException('days', 'Bitte höchstens 5 Zahlen zwischen 1 und 60 erfassen, z. B. «10, 5»');
        }
        $days = array_values(array_unique(array_map('intval', $parts)));
        rsort($days);
        $this->groupDao->saveReminderSetting((string) $team->getId(), $days, $this->participation->now()->format('Y-m-d'));

        return Response::ok(['days' => $days]);
    }

    /**
     * Creates a training (possibly a weekly or fortnightly series) or a match: `POST /api/teams/{id}/events`.
     *
     * @param Request               $request    Request with `art` (`training` or `match`), `date`, `startTime`, `endTime`,
     *                                          `location` and optionally `title`, `description`, `maxParticipants`,
     *                                          `deadline`; matches need `opponent` and `home`; trainings may have
     *                                          `repeat` (`keine`, `woechentlich` or `zweiwoechentlich`) and `repeatUntil`.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The created events (several for a series).
     *
     * @throws HttpException       When the team does not exist or the person is not a coach of it.
     * @throws ValidationException When a rule is violated.
     */
    public function store(Request $request, array $parameters): Response
    {
        $team = $this->loadTeam((string) $parameters['id']);
        $user = $this->requirePlanner((string) $team->getId());

        return $this->create($request, $team, $user, false);
    }

    /**
     * Creates an event for any group, possibly a weekly or fortnightly series: `POST /api/groups/{id}/events`.
     * Only for admin and Geschäftsstelle.
     *
     * @param Request               $request    Request with `title`, `date`, `startTime`, `endTime`, `location` and optionally
     *                                          `description`, `maxParticipants`, `deadline`, `repeat` and `repeatUntil`.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The created events (several for a series).
     *
     * @throws HttpException       When the group does not exist or the person is no admin or Geschäftsstelle.
     * @throws ValidationException When a rule is violated.
     */
    public function storeForGroup(Request $request, array $parameters): Response
    {
        $user  = $this->session->requireRole([Role::ADMIN, Role::OFFICE]);
        $group = $this->loadGroup((string) $parameters['id']);

        return $this->create($request, $group, $user, true);
    }

    /**
     * Creates the events of a request.
     *
     * @param Request                  $request The request.
     * @param Group                    $team    The group the events are for.
     * @param \Clubhuesli\Model\User $user    The account that creates them.
     * @param bool                     $groupEvent  Whether it is an event of a group (otherwise a training or match).
     *
     * @return Response The created events.
     */
    private function create(Request $request, Group $team, \Clubhuesli\Model\User $user, bool $groupEvent): Response
    {
        if (!$team->isActive()) {
            throw new ValidationException('teamId', 'Für eine inaktive Gruppe können keine Termine erfasst werden');
        }

        $data = $request->getBody();
        $kind = $groupEvent
            ? EventKind::EVENT
            : EventKind::tryFrom(strtolower(is_string($data['kind'] ?? null) ? $data['kind'] : ''));
        if ($kind === null || (!$groupEvent && $kind === EventKind::EVENT)) {
            throw new ValidationException('kind', 'Bitte Training oder Match wählen');
        }
        $event = new TeamEvent();
        $event->setTeamId((string) $team->getId());
        $event->setKind($kind);
        $event->setCreatedBy($user->getPersonId());
        $event->fillFromArray($data);
        // Trainings and matches may be recorded afterwards, events of a group may not.
        $errors = $event->validate($groupEvent);

        $repeat = strtolower(is_string($data['repeat'] ?? null) ? $data['repeat'] : 'keine');
        $dates  = [];
        $step   = self::REPEAT_DAYS[$repeat] ?? null;
        if ($step !== null && $kind !== EventKind::MATCH) {
            $until = is_string($data['repeatUntil'] ?? null) ? trim($data['repeatUntil']) : '';
            $first = $event->getDate() !== null ? DateTimeImmutable::createFromFormat('!Y-m-d', $event->getDate()) : false;
            if ($until === '') {
                $errors[] = ['field' => 'repeatUntil', 'message' => 'Bitte das Enddatum der Wiederholung erfassen'];
            } elseif (($end = DateTimeImmutable::createFromFormat('!Y-m-d', $until)) === false) {
                $errors[] = ['field' => 'repeatUntil', 'message' => 'Bitte gültiges Datum eingeben (JJJJ-MM-TT)'];
            } elseif ($first !== false && $end < $first) {
                $errors[] = ['field' => 'repeatUntil', 'message' => 'Das Enddatum der Wiederholung darf nicht vor dem ersten Termin liegen'];
            } elseif ($first !== false) {
                for ($day = $first; $day <= $end; $day = $day->modify('+' . $step . ' days')) {
                    $dates[] = $day;
                }
                if (count($dates) > TeamEvent::MAX_SERIES) {
                    $errors[] = [
                        'field'   => 'repeatUntil',
                        'message' => 'Eine Serie darf höchstens ' . TeamEvent::MAX_SERIES . ' Termine umfassen',
                    ];
                }
            }
        } elseif ($repeat !== 'keine' && !isset(self::REPEAT_DAYS[$repeat])) {
            $errors[] = ['field' => 'repeat', 'message' => 'Bitte «keine», «wöchentlich» oder «zweiwöchentlich» wählen'];
        }
        if ($errors === [] && !$groupEvent) {
            $days = $dates === [] ? [(string) $event->getDate()] : array_map(static fn (DateTimeImmutable $day): string => $day->format('Y-m-d'), $dates);
            if ($this->isInClosedOffer((string) $team->getId(), $days)) {
                $errors[] = ['field' => 'date', 'message' => 'Für diesen Zeitraum ist das J+S-Angebot abgeschlossen'];
            }
        }
        if ($errors !== []) {
            throw ValidationException::fromErrors($errors);
        }
        if ($event->getDeadline() === null) {
            $event->setDeadline($event->defaultDeadline());
        }

        $events = [$event];
        if (count($dates) > 1) {
            $seriesId = Uuid::generate();
            $events   = [];
            $first    = $dates[0];
            foreach ($dates as $day) {
                $copy = $event->movedByDays((int) $first->diff($day)->days);
                $copy->setSeriesId($seriesId);
                $events[] = $copy;
            }
        }
        $this->eventDao->saveAll($events);
        // Players who are absent in this period are cancelled for the new events.
        $this->participation->applyAbsences($events);

        return Response::created([
            'events' => array_map(static fn (TeamEvent $item): array => $item->toArray(), $events),
        ]);
    }

    /**
     * Tells whether one of the days belongs to a closed J+S offer of the team; its activities are settled.
     *
     * @param string             $teamId Id of the team.
     * @param array<int, string> $days   Days (`JJJJ-MM-TT`).
     *
     * @return bool True when one does.
     */
    private function isInClosedOffer(string $teamId, array $days): bool
    {
        foreach ($this->offerDao->findAll() as $offer) {
            if ($offer->status === JsOffer::CLOSED
                && in_array(strtolower($teamId), array_map('strtolower', $offer->teamIds), true)
                && array_filter($days, static fn (string $day): bool => $day >= $offer->startDate && $day <= $offer->endDate) !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * Changes an event: `PATCH /api/events/{id}`. Of a series only this event changes, unless the query parameter
     * `scope` is `folgende`: then this and all following events of the series change.
     *
     * @param Request               $request    Request with the fields to change (as for creating) and the optional
     *                                          query parameter `scope` (`dieser` or `folgende`).
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The changed event (`event`) and all changed events (`events`).
     *
     * @throws HttpException       When the event does not exist, is not of the person's team or lies in the past.
     * @throws ValidationException When a rule is violated.
     */
    public function update(Request $request, array $parameters): Response
    {
        $stored = $this->loadEvent((string) $parameters['id']);
        $this->requireManagerOf($stored);
        $this->assertChangeable($stored);

        $data    = $request->getBody();
        $targets = $this->targets($stored, $request);

        // Days the date moves (the following events keep their distance), 0 when the date stays.
        $shift = 0;
        if (array_key_exists('date', $data) && is_string($data['date']) && $stored->getDate() !== null) {
            $new   = DateTimeImmutable::createFromFormat('!Y-m-d', trim($data['date']));
            $old   = DateTimeImmutable::createFromFormat('!Y-m-d', $stored->getDate());
            $shift = $new !== false && $old !== false ? (int) $old->diff($new)->format('%r%a') : 0;
        }

        $changed = [];
        foreach ($targets as $target) {
            $event   = clone $target;
            $payload = $data;
            if ($target !== $stored) {
                $distance = (int) (new DateTimeImmutable((string) $stored->getDate()))
                    ->diff(new DateTimeImmutable((string) $target->getDate()))->format('%r%a');
                unset($payload['date']);
                if (array_key_exists('date', $data)) {
                    $payload['date'] = (new DateTimeImmutable((string) $target->getDate()))
                        ->modify(sprintf('%+d days', $shift))->format('Y-m-d');
                }
                if (isset($data['deadline']) && is_string($data['deadline']) && trim($data['deadline']) !== '') {
                    $deadline = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', trim($data['deadline']))
                        ?: DateTimeImmutable::createFromFormat('!Y-m-d H:i', trim($data['deadline']));
                    if ($deadline !== false) {
                        $payload['deadline'] = $deadline->modify(sprintf('%+d days', $distance + $shift))->format('Y-m-d H:i');
                    }
                }
            }
            $event->fillFromArray($payload);
            // A deadline that followed the start (default) moves along when date or time change.
            $moved = $event->getDate() !== $target->getDate() || $event->getStartTime() !== $target->getStartTime();
            if (!array_key_exists('deadline', $payload) && $moved && $target->getDeadline() === $target->defaultDeadline()
                && $event->defaultDeadline() !== null) {
                $event->setDeadline($event->defaultDeadline());
            }
            if ($event->getDeadline() === null) {
                $event->setDeadline($event->defaultDeadline());
            }
            $errors = $event->validate(true);
            if ($errors !== []) {
                throw ValidationException::fromErrors($errors);
            }
            $changed[] = [$event, $moved];
        }

        $saved = [];
        foreach ($changed as [$event, $moved]) {
            $this->eventDao->save($event);
            if ($moved) {
                // A moved event needs new answers: everybody is «offen» again.
                $this->participation->reset($event);
            }
            $saved[] = $event;
        }

        return Response::ok([
            'event'  => $saved[0]->toArray(),
            'events' => array_map(static fn (TeamEvent $item): array => $item->toArray(), $saved),
        ]);
    }

    /**
     * Cancels an event: `POST /api/events/{id}/cancel`. It stays in the calendar. Of a series only this event is
     * cancelled, unless the query parameter `scope` is `folgende`: then this and all following events.
     *
     * @param Request               $request    Request with the optional query parameter `scope` (`dieser` or `folgende`).
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The cancelled event (`event`) and all cancelled events (`events`).
     *
     * @throws HttpException When the event does not exist, is not of the person's team or lies in the past.
     */
    public function cancel(Request $request, array $parameters): Response
    {
        $stored = $this->loadEvent((string) $parameters['id']);
        $this->requireManagerOf($stored);
        $this->assertChangeable($stored);

        $cancelled = [];
        foreach ($this->targets($stored, $request) as $target) {
            $event = clone $target;
            $event->setStatus(TeamEvent::STATUS_CANCELLED);
            $this->eventDao->save($event);
            $cancelled[] = $event;
        }

        return Response::ok([
            'event'  => $cancelled[0]->toArray(),
            'events' => array_map(static fn (TeamEvent $item): array => $item->toArray(), $cancelled),
        ]);
    }

    /**
     * Deletes an event for good: `DELETE /api/events/{id}`. An event with at least one answer (registration or
     * cancellation) cannot be deleted, only cancelled. Of a series only this event goes, unless the query parameter
     * `scope` is `folgende`: then this and all following events are deleted; those with answers are cancelled instead.
     *
     * @param Request               $request    Request with the optional query parameter `scope` (`dieser` or `folgende`).
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response An empty response for one event; the numbers `deleted` and `cancelled` for a series.
     *
     * @throws HttpException When the event does not exist, is not of the person's team or has answers; for a past event
     *                       when the attendance is confirmed or the J+S offer is closed.
     */
    public function destroy(Request $request, array $parameters): Response
    {
        $event = $this->loadEvent((string) $parameters['id']);
        $this->requireManagerOf($event);
        if ($event->isPast() && $event->getKind() !== EventKind::EVENT) {
            $this->deletePast($event);

            return Response::noContent();
        }
        $this->assertChangeable($event);

        $targets = $this->targets($event, $request);
        if (!$this->isFollowing($event, $request)) {
            if ($this->participation->hasAnswers($event)) {
                throw new HttpException(409, 'Der Termin hat Teilnahmen und kann nur abgesagt, nicht gelöscht werden');
            }
            $this->eventDao->delete((string) $event->getId());

            return Response::noContent();
        }

        $deleted   = 0;
        $cancelled = 0;
        foreach ($targets as $target) {
            if ($this->participation->hasAnswers($target)) {
                if ($target->getStatus() !== TeamEvent::STATUS_CANCELLED) {
                    $copy = clone $target;
                    $copy->setStatus(TeamEvent::STATUS_CANCELLED);
                    $this->eventDao->save($copy);
                }
                ++$cancelled;
            } else {
                $this->eventDao->delete((string) $target->getId());
                ++$deleted;
            }
        }

        return Response::ok(['deleted' => $deleted, 'cancelled' => $cancelled]);
    }

    /**
     * Deletes a past training or match that was recorded by mistake, with its registrations and cancellations. Only
     * this one, also when it belongs to a series.
     *
     * @param TeamEvent $event The event.
     *
     * @throws HttpException When the attendance is confirmed or the J+S offer is closed.
     */
    private function deletePast(TeamEvent $event): void
    {
        $record = $this->attendanceDao->find((string) $event->getId());
        if (($record['confirmedAt'] ?? null) !== null) {
            throw new HttpException(409, 'Die Teilnahme ist bestätigt, der Termin kann nicht mehr gelöscht werden');
        }
        if ($this->isInClosedOffer((string) $event->getTeamId(), [(string) $event->getDate()])) {
            throw new HttpException(409, 'Das J+S-Angebot ist abgeschlossen');
        }
        $this->eventDao->delete((string) $event->getId());
    }

    /**
     * Tells whether the request addresses this and all following events of a series.
     *
     * @param TeamEvent $event   The event.
     * @param Request   $request The request with the optional query parameter `scope`.
     *
     * @return bool True for `scope=folgende` and an event that belongs to a series.
     *
     * @throws ValidationException When `scope` has an unknown value.
     */
    private function isFollowing(TeamEvent $event, Request $request): bool
    {
        $scope = strtolower((string) $request->getQueryParam('scope', 'dieser'));
        if ($scope !== 'dieser' && $scope !== self::SCOPE_FOLLOWING) {
            throw new ValidationException('scope', 'Bitte «dieser» oder «folgende» wählen');
        }

        return $scope === self::SCOPE_FOLLOWING && $event->getSeriesId() !== null;
    }

    /**
     * Returns the events a change applies to: the event itself, or with `scope=folgende` this and all
     * following events of its series.
     *
     * @param TeamEvent $event   The event the request addresses.
     * @param Request   $request The request with the optional query parameter `scope`.
     *
     * @return array<int, TeamEvent> The events, the addressed one first.
     */
    private function targets(TeamEvent $event, Request $request): array
    {
        if (!$this->isFollowing($event, $request)) {
            return [$event];
        }
        $following = $this->eventDao->findSeriesFrom(
            (string) $event->getSeriesId(),
            (string) $event->getDate(),
            (string) $event->getStartTime()
        );
        $result = [$event];
        foreach ($following as $item) {
            if ($item->getId() !== $event->getId()) {
                $result[] = $item;
            }
        }

        return $result;
    }

    /**
     * Refuses to change an event of the past (the history stays as it was).
     *
     * @param TeamEvent $event The event.
     *
     * @throws HttpException When the event lies in the past.
     */
    private function assertChangeable(TeamEvent $event): void
    {
        if ($event->isPast()) {
            throw new HttpException(409, 'Vergangene Termine können nicht mehr geändert werden');
        }
    }

    /**
     * Lets admin and Geschäftsstelle read every team and a coach its own teams.
     *
     * @param string $teamId Id of the team.
     *
     * @throws HttpException When nobody is logged in or the person may not read the team.
     */
    private function requireReader(string $teamId): void
    {
        $user = $this->session->requireRole([Role::ADMIN, Role::OFFICE, Role::COACH, Role::JS_COORDINATOR]);
        if ($user->hasAnyRole([Role::ADMIN, Role::OFFICE]) || $this->mayPlan($user, $teamId)) {
            return;
        }
        $this->requireCoachOf($teamId);
    }

    /**
     * Checks that the person is a coach of the team in the current season.
     *
     * @param string $teamId Id of the team.
     *
     * @return \Clubhuesli\Model\User The account.
     *
     * @throws HttpException When nobody is logged in or the person does not coach the team.
     */
    private function requireCoachOf(string $teamId): \Clubhuesli\Model\User
    {
        $user = $this->session->requireRole([Role::COACH]);
        $own  = array_map('strtolower', $this->reader->coachedTeamIds((string) $user->getPersonId()));
        if (!in_array(strtolower($teamId), $own, true)) {
            throw HttpException::forbidden();
        }

        return $user;
    }

    /**
     * Checks that the person may change an event: admin and Geschäftsstelle for an event of a group, the coach of
     * the team for a training or match.
     *
     * @param TeamEvent $event The event.
     *
     * @throws HttpException When nobody is logged in or the person is not responsible for the event.
     */
    private function requireManagerOf(TeamEvent $event): void
    {
        if ($event->getKind() === EventKind::EVENT) {
            $this->session->requireRole([Role::ADMIN, Role::OFFICE]);

            return;
        }
        $this->requirePlanner((string) $event->getTeamId());
    }

    /**
     * Checks that the person may create and change the trainings and matches of a team.
     *
     * @param string $teamId Id of the team.
     *
     * @return \Clubhuesli\Model\User The account.
     *
     * @throws HttpException When nobody is logged in or the person may not.
     */
    private function requirePlanner(string $teamId): \Clubhuesli\Model\User
    {
        $user = $this->session->requireUser();
        if (!$this->mayPlan($user, $teamId)) {
            throw HttpException::forbidden();
        }

        return $user;
    }

    /**
     * @param \Clubhuesli\Model\User $user   The account.
     * @param string                 $teamId Id of the team.
     *
     * @return bool True when the person has the role coach and coaches the team.
     */
    private function coaches(\Clubhuesli\Model\User $user, string $teamId): bool
    {
        return $user->hasRole(Role::COACH)
            && in_array(strtolower($teamId), array_map('strtolower', $this->reader->coachedTeamIds((string) $user->getPersonId())), true);
    }

    /**
     * Tells whether a person plans the trainings and matches of a team: its coaches, and the J+S coordination and
     * admin for a team in a J+S offer that is not closed (these events are the J+S activities).
     *
     * @param \Clubhuesli\Model\User $user   The account.
     * @param string                   $teamId Id of the team.
     *
     * @return bool True when allowed.
     */
    private function mayPlan(\Clubhuesli\Model\User $user, string $teamId): bool
    {
        $teamId = strtolower($teamId);
        if ($this->coaches($user, $teamId)) {
            return true;
        }
        if (!$user->hasAnyRole([Role::ADMIN, Role::JS_COORDINATOR])) {
            return false;
        }
        foreach ($this->offerDao->findAll() as $offer) {
            if ($offer->status !== JsOffer::CLOSED && in_array($teamId, array_map('strtolower', $offer->teamIds), true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Loads a group of any type.
     *
     * @param string $id Id of the group.
     *
     * @return Group The group.
     *
     * @throws HttpException When the group does not exist.
     */
    private function loadGroup(string $id): Group
    {
        $group = $this->groupDao->find($id);
        if ($group === null) {
            throw HttpException::notFound('Gruppe nicht gefunden');
        }

        return $group;
    }

    /**
     * Loads a team.
     *
     * @param string $id Id of the group.
     *
     * @return Group The team.
     *
     * @throws HttpException When the group does not exist or is no team.
     */
    private function loadTeam(string $id): Group
    {
        $this->session->requireUser();
        $team = $this->groupDao->find($id);
        if ($team === null || !$team->isTeam()) {
            throw HttpException::notFound('Team nicht gefunden');
        }

        return $team;
    }

    /**
     * Loads an event.
     *
     * @param string $id Id of the event.
     *
     * @return TeamEvent The event.
     *
     * @throws HttpException When nobody is logged in or the event does not exist.
     */
    private function loadEvent(string $id): TeamEvent
    {
        $this->session->requireUser();
        $event = $this->eventDao->find($id);
        if ($event === null) {
            throw HttpException::notFound('Termin nicht gefunden');
        }

        return $event;
    }

    /**
     * Checks an optional day of the query.
     *
     * @param string|null $value The value.
     * @param string      $field Name of the parameter.
     *
     * @return string|null The day, or null when empty.
     *
     * @throws ValidationException When it is no date.
     */
    private function optionalDay(?string $value, string $field): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        if (DateTimeImmutable::createFromFormat('!Y-m-d', trim($value)) === false) {
            throw new ValidationException($field, 'Bitte gültiges Datum eingeben (JJJJ-MM-TT)');
        }

        return trim($value);
    }
}
