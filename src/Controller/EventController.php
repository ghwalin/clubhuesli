<?php

declare(strict_types=1);

namespace Clubhuesli\Controller;

use Clubhuesli\Dao\GroupDao;
use Clubhuesli\Dao\TeamEventDao;
use Clubhuesli\Http\HttpException;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\EventKind;
use Clubhuesli\Model\Group;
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
    ) {
    }

    /**
     * Lists the events of a team: `GET /api/teams/{id}/termine`.
     *
     * @param Request               $request    Request with the optional filters `von`, `bis` (`YYYY-MM-DD`) and `art`.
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

        $kind = EventKind::tryFrom(strtolower((string) $request->getQueryParam('art', '')));
        $from = $this->optionalDay($request->getQueryParam('von'), 'von');
        $to   = $this->optionalDay($request->getQueryParam('bis'), 'bis');
        $events = $this->eventDao->findByTeam((string) $team->getId(), $from, $to, $kind);

        return Response::ok([
            'team'   => $team->toArray(),
            'events' => array_map(static fn (TeamEvent $event): array => $event->toArray(), $events),
        ]);
    }

    /**
     * Creates a training (possibly a weekly series) or a match: `POST /api/teams/{id}/termine`.
     *
     * @param Request               $request    Request with `art` (`training` or `match`), `date`, `startTime`, `endTime`,
     *                                          `location` and optionally `title`, `description`, `maxParticipants`,
     *                                          `deadline`; matches need `opponent` and `home`; trainings may have
     *                                          `repeat` (`keine` or `woechentlich`) and `repeatUntil`.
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
        $user = $this->requireCoachOf((string) $team->getId());
        if (!$team->isActive()) {
            throw new ValidationException('teamId', 'Für ein inaktives Team können keine Termine erfasst werden');
        }

        $data = $request->getBody();
        $kind = EventKind::tryFrom(strtolower(is_string($data['art'] ?? null) ? $data['art'] : ''));
        if ($kind === null) {
            throw new ValidationException('art', 'Bitte Training oder Match wählen');
        }
        $event = new TeamEvent();
        $event->setTeamId((string) $team->getId());
        $event->setKind($kind);
        $event->setCreatedBy($user->getPersonId());
        $event->fillFromArray($data);
        $errors = $event->validate(true);

        $repeat = strtolower(is_string($data['repeat'] ?? null) ? $data['repeat'] : 'keine');
        $dates  = [];
        if ($repeat === 'woechentlich' && $kind === EventKind::TRAINING) {
            $until = is_string($data['repeatUntil'] ?? null) ? trim($data['repeatUntil']) : '';
            $first = $event->getDate() !== null ? DateTimeImmutable::createFromFormat('!Y-m-d', $event->getDate()) : false;
            if ($until === '') {
                $errors[] = ['field' => 'repeatUntil', 'message' => 'Bitte das Enddatum der Wiederholung erfassen'];
            } elseif (($end = DateTimeImmutable::createFromFormat('!Y-m-d', $until)) === false) {
                $errors[] = ['field' => 'repeatUntil', 'message' => 'Bitte gültiges Datum eingeben (JJJJ-MM-TT)'];
            } elseif ($first !== false && $end < $first) {
                $errors[] = ['field' => 'repeatUntil', 'message' => 'Das Enddatum der Wiederholung darf nicht vor dem ersten Termin liegen'];
            } elseif ($first !== false) {
                for ($day = $first; $day <= $end; $day = $day->modify('+7 days')) {
                    $dates[] = $day;
                }
                if (count($dates) > TeamEvent::MAX_SERIES) {
                    $errors[] = [
                        'field'   => 'repeatUntil',
                        'message' => 'Eine Serie darf höchstens ' . TeamEvent::MAX_SERIES . ' Termine umfassen',
                    ];
                }
            }
        } elseif ($repeat !== 'keine' && $repeat !== 'woechentlich') {
            $errors[] = ['field' => 'repeat', 'message' => 'Bitte «keine» oder «wöchentlich» wählen'];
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
     * Changes one event: `PATCH /api/termine/{id}`. Of a series only this event changes.
     *
     * @param Request               $request    Request with the fields to change (as for creating).
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The changed event.
     *
     * @throws HttpException       When the event does not exist, is not of the person's team or lies in the past.
     * @throws ValidationException When a rule is violated.
     */
    public function update(Request $request, array $parameters): Response
    {
        $stored = $this->loadEvent((string) $parameters['id']);
        $this->requireCoachOf((string) $stored->getTeamId());
        $this->assertChangeable($stored);

        $event = clone $stored;
        $data  = $request->getBody();
        $event->fillFromArray($data);
        // A deadline that followed the start (default) moves along when date or time change.
        $moved = $event->getDate() !== $stored->getDate() || $event->getStartTime() !== $stored->getStartTime();
        if (!array_key_exists('deadline', $data) && $moved && $stored->getDeadline() === $stored->defaultDeadline()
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
        $this->eventDao->save($event);
        if ($moved) {
            // A moved event needs new answers: everybody is «offen» again.
            $this->participation->reset($event);
        }

        return Response::ok(['event' => $event->toArray()]);
    }

    /**
     * Cancels an event: `POST /api/termine/{id}/absagen`. It stays in the calendar.
     *
     * @param Request               $request    The request.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The cancelled event.
     *
     * @throws HttpException When the event does not exist, is not of the person's team or lies in the past.
     */
    public function cancel(Request $request, array $parameters): Response
    {
        $stored = $this->loadEvent((string) $parameters['id']);
        $this->requireCoachOf((string) $stored->getTeamId());
        $this->assertChangeable($stored);

        $event = clone $stored;
        $event->setStatus(TeamEvent::STATUS_CANCELLED);
        $this->eventDao->save($event);

        return Response::ok(['event' => $event->toArray()]);
    }

    /**
     * Deletes an event for good: `DELETE /api/termine/{id}`. Of a series only this event goes.
     *
     * @param Request               $request    The request.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response An empty response.
     *
     * @throws HttpException When the event does not exist, is not of the person's team or lies in the past.
     */
    public function destroy(Request $request, array $parameters): Response
    {
        $event = $this->loadEvent((string) $parameters['id']);
        $this->requireCoachOf((string) $event->getTeamId());
        $this->assertChangeable($event);
        $this->participation->reset($event);
        $this->eventDao->delete((string) $event->getId());

        return Response::noContent();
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
        $user = $this->session->requireRole([Role::ADMIN, Role::OFFICE, Role::COACH]);
        if ($user->hasAnyRole([Role::ADMIN, Role::OFFICE])) {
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
