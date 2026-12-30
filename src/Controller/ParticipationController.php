<?php

declare(strict_types=1);

namespace Clubhuesli\Controller;

use Clubhuesli\Dao\GroupDao;
use Clubhuesli\Dao\HelperEventDao;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Dao\TeamEventDao;
use Clubhuesli\Http\HttpException;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\EventKind;
use Clubhuesli\Model\HelperAssignmentStatus;
use Clubhuesli\Model\HelperEventStatus;
use Clubhuesli\Model\Participation;
use Clubhuesli\Model\Role;
use Clubhuesli\Model\TeamEvent;
use Clubhuesli\Service\GuardianshipService;
use Clubhuesli\Service\MembershipReader;
use Clubhuesli\Service\ParticipationService;
use Clubhuesli\Validation\ValidationException;
use DateTimeImmutable;

/**
 * REST endpoints for registration and cancellation. Players answer for themselves, for the
 * events of the teams they play in, and guardians for their minor children; the coaches of a team see all answers of the team with
 * reasons and comments ({@see AttendanceController}), other players only the number of registrations.
 */
final class ParticipationController
{
    /**
     * @param ParticipationService $service  The rules of registration and cancellation.
     * @param TeamEventDao         $eventDao Data access for events.
     * @param GroupDao             $groupDao Data access for groups.
     * @param PersonDao            $personDao Data access for persons.
     * @param MembershipReader     $reader   Read service for memberships.
     * @param Session              $session  Session of the current request.
     * @param GuardianshipService  $guardianship Who may act for whom.
     * @param HelperEventDao       $helperEventDao Data access for the helper assignments.
     */
    public function __construct(
        private readonly ParticipationService $service,
        private readonly TeamEventDao $eventDao,
        private readonly GroupDao $groupDao,
        private readonly PersonDao $personDao,
        private readonly MembershipReader $reader,
        private readonly Session $session,
        private readonly GuardianshipService $guardianship,
        private readonly HelperEventDao $helperEventDao,
    ) {
    }

    /**
     * Lists the minor children the person may answer for: `GET /api/me/children`.
     *
     * @return Response The children with id and name.
     */
    public function children(): Response
    {
        return Response::ok(['children' => $this->guardianship->childrenOf($this->personId())]);
    }

    /**
     * Lists the coming events of the teams the person plays in or coaches, with the own answer: `GET /api/me/events`.
     *
     * @param Request $request Request with the optional filters `from` (default: today) and `to` (`YYYY-MM-DD`), and
     *                         `childId` for the events of a minor child.
     *
     * @return Response The events, each with `myStatus` (offen, angemeldet, abgemeldet), the own reason and comment,
     *                  `registeredCount`, `cancelledCount`, `openCount` (players), `coachRegisteredCount`, `coachCount`,
     *                  `canRespond` and `canRegister`.
     *
     * @throws HttpException       When the person may not act for the child.
     * @throws ValidationException When a date is invalid.
     */
    public function calendar(Request $request): Response
    {
        $personId = $this->subjectId($request->getQueryParam('childId'));
        $from     = $this->day($request->getQueryParam('from'), 'from') ?? $this->service->now()->format('Y-m-d');
        $to       = $this->day($request->getQueryParam('to'), 'to');

        $events = [];
        $names = [];
        foreach ($this->service->eventsOf($personId, $from, $to) as $event) {
            $events[] = $this->describe($event, $personId, $names);
        }
        usort($events, static fn (array $a, array $b): int => [$a['date'], $a['startTime']] <=> [$b['date'], $b['startTime']]);

        return Response::ok(['events' => $events]);
    }

    /**
     * Lists the helper assignments a person signed up for, for the calendar: `GET /api/me/helper-assignments`.
     * Assignments of cancelled events are left out.
     *
     * @param Request $request Request with the optional filters `from` (default: today) and `to` (`YYYY-MM-DD`), and
     *                         `childId` for the assignments of a minor child.
     *
     * @return Response The assignments ordered by start, each with `date`, `startTime`, `endTime`, `label`,
     *                  `eventLabel` and `location`.
     *
     * @throws HttpException       When the person may not act for the child.
     * @throws ValidationException When a date is invalid.
     */
    public function helperAssignments(Request $request): Response
    {
        $personId = $this->subjectId($request->getQueryParam('childId'));
        $from     = $this->day($request->getQueryParam('from'), 'from') ?? $this->service->now()->format('Y-m-d');
        $to       = $this->day($request->getQueryParam('to'), 'to');

        $assignments = [];
        foreach ($this->helperEventDao->findAssignmentsOfHelper($personId) as ['event' => $event, 'assignment' => $assignment]) {
            $committed = $assignment->getStatus() === HelperAssignmentStatus::REGISTERED
                || $assignment->getStatus() === HelperAssignmentStatus::DONE;
            $date = substr((string) $assignment->getStartAt(), 0, 10);
            if (!$committed || $event->getStatus() === HelperEventStatus::CANCELLED || $date < $from || ($to !== null && $date > $to)) {
                continue;
            }
            $assignments[] = [
                'id'         => $assignment->getId(),
                'date'       => $date,
                'startTime'  => substr((string) $assignment->getStartAt(), 11, 5),
                'endTime'    => substr((string) $assignment->getEndAt(), 11, 5),
                'label'      => $assignment->getLabel(),
                'eventLabel' => $event->getLabel(),
                'location'   => $event->getLocation(),
            ];
        }

        return Response::ok(['assignments' => $assignments]);
    }

    /**
     * Returns one event with the own answer: `GET /api/me/events/{id}`. Used by the link in the calendar subscription.
     *
     * @param Request               $request    Request with the optional `childId` for the event of a minor child.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The event, in the same form as in the list `GET /api/me/events`.
     *
     * @throws HttpException When the event does not exist or the person is not addressed by it.
     */
    public function event(Request $request, array $parameters): Response
    {
        $personId = $this->subjectId($request->getQueryParam('childId'));
        $event    = $this->loadEvent((string) $parameters['id']);
        if (!$this->service->isAddressedTo($event, $personId)) {
            throw HttpException::forbidden();
        }
        $names = [];

        return Response::ok(['event' => $this->describe($event, $personId, $names)]);
    }

    /**
     * Describes an event with the own answer, the counts and the flags for the buttons.
     *
     * @param TeamEvent             $event    The event.
     * @param string                $personId Id of the person.
     * @param array<string, string> $names    Cache of the group names by group id (filled by this method).
     *
     * @return array<string, mixed> The event as in the list.
     */
    private function describe(TeamEvent $event, string $personId, array &$names): array
    {
        $groupId = (string) $event->getTeamId();
        $names[$groupId] ??= $this->groupDao->find($groupId)?->getName();
        $answer = $this->service->answerOf($event, $personId);
        $counts = $this->service->counts($event);
        $coaches = $this->service->coachCounts($event);

        return $event->toArray() + [
            'teamName'        => $names[$groupId],
            'myStatus'        => $answer?->status ?? Participation::OPEN,
            'myAnswer'        => $answer?->toArray(),
            'registeredCount' => $counts['registered'],
            'cancelledCount'  => $counts['cancelled'],
            'openCount'       => $counts['open'],
            'coachRegisteredCount' => $coaches['registered'],
            'coachCount'      => array_sum($coaches),
            'canRespond'      => $this->service->isOpen($event),
            'canRegister'     => $this->service->isOpen($event) && !$this->service->isDeadlinePassed($event),
        ];
    }

    /**
     * Registers or cancels a player or coach for an event, the logged-in one or a minor child: `PUT /api/events/{id}/participation`.
     *
     * @param Request               $request    Request with `status` (`angemeldet` or `abgemeldet`), and for a cancellation
     *                                          `reason` (`sick`, `injured`, `school_work`, `vacation`, `other`) and
     *                                          optionally `comment`; `childId` to answer for a minor child.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The answer.
     *
     * @throws HttpException       When the event does not exist, the person neither plays in nor coaches the team, or the event is closed.
     * @throws ValidationException When a value is invalid.
     */
    public function respond(Request $request, array $parameters): Response
    {
        $body     = $request->getBody();
        $personId = $this->subjectId($body['childId'] ?? null);
        $event    = $this->loadEvent((string) $parameters['id']);
        if (!$this->service->isAddressedTo($event, $personId)) {
            throw HttpException::forbidden();
        }
        $text   = static fn (mixed $value): ?string => is_string($value) ? $value : null;
        $answer = $this->service->respond(
            $event,
            $personId,
            (string) $text($body['status'] ?? null),
            $text($body['reason'] ?? null),
            $text($body['comment'] ?? null),
            $this->personId()
        );

        return Response::ok([
            'participation' => $answer->toArray(),
            'registeredCount' => $this->service->counts($event)['registered'],
        ]);
    }

    /**
     * Cancels a player for a period, the logged-in one or a minor child: `POST /api/me/absences`.
     *
     * @param Request $request Request with `from`, `to` (`YYYY-MM-DD`), `reason`, optionally `comment`, and
     *                         `childId` to cancel a minor child.
     *
     * @return Response The number of events the player was cancelled for.
     *
     * @throws HttpException       When the person may not act for the child.
     * @throws ValidationException When a value is invalid.
     */
    public function absence(Request $request): Response
    {
        $body = $request->getBody();

        return $this->storeAbsence($this->subjectId($body['childId'] ?? null), $body);
    }

    /**
     * Lists the current and coming absences of the players of a team: `GET /api/groups/{id}/absences`.
     * Only for the coaches of the team.
     *
     * @param Request               $request    The request.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response `playerIds` (the current players) and their `absences`.
     *
     * @throws HttpException When the account does not coach the team.
     */
    public function teamAbsences(Request $request, array $parameters): Response
    {
        $playerIds = $this->coachedPlayerIds((string) $parameters['id']);

        return Response::ok([
            'playerIds' => $playerIds,
            'absences'  => $this->describeAbsences($this->service->absencesOf($playerIds)),
        ]);
    }

    /**
     * Cancels a player of a coached team for a period: `POST /api/groups/{id}/absences`. The absence counts for
     * all teams of the player, like the one the player enters.
     *
     * @param Request               $request    Request with `personId`, `from`, `to` (`YYYY-MM-DD`), `reason` and
     *                                          optionally `comment`.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The number of events the player was cancelled for.
     *
     * @throws HttpException       When the account does not coach the team or the person does not play in it.
     * @throws ValidationException When a value is invalid.
     */
    public function teamAbsence(Request $request, array $parameters): Response
    {
        $playerIds = $this->coachedPlayerIds((string) $parameters['id']);
        $body      = $request->getBody();
        $personId  = is_string($body['personId'] ?? null) ? strtolower($body['personId']) : '';
        if (!in_array($personId, array_map('strtolower', $playerIds), true)) {
            throw HttpException::forbidden();
        }

        return $this->storeAbsence($personId, $body);
    }

    /**
     * Deletes an absence of a player of a coached team, whoever entered it: `DELETE /api/groups/{id}/absences/{absenceId}`.
     * Only absences that have not ended can be deleted.
     *
     * @param Request               $request    The request.
     * @param array<string, string> $parameters Route parameters with the keys `id` and `absenceId`.
     *
     * @return Response No content.
     *
     * @throws HttpException When the account does not coach the team or no player of it has this absence.
     */
    public function deleteTeamAbsence(Request $request, array $parameters): Response
    {
        return $this->removeAbsenceOf($this->coachedPlayerIds((string) $parameters['id']), (string) $parameters['absenceId']);
    }

    /**
     * Lists the current and coming absences of the logged-in person or a minor child: `GET /api/me/absences`.
     *
     * @param Request $request Request with the optional `childId`.
     *
     * @return Response The `absences`.
     *
     * @throws HttpException When the person may not act for the child.
     */
    public function absences(Request $request): Response
    {
        $personId = $this->subjectId($request->getQueryParam('childId'));

        return Response::ok(['absences' => $this->describeAbsences($this->service->absencesOf([$personId]))]);
    }

    /**
     * Deletes an absence of the logged-in person or a minor child, whoever entered it: `DELETE /api/me/absences/{id}`.
     * Only absences that have not ended can be deleted.
     *
     * @param Request               $request    Request with the optional `childId`.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response No content.
     *
     * @throws HttpException When the person may not act for the child or has no such absence.
     */
    public function deleteAbsence(Request $request, array $parameters): Response
    {
        return $this->removeAbsenceOf([$this->subjectId($request->getQueryParam('childId'))], (string) $parameters['id']);
    }

    /**
     * Deletes an absence, provided it belongs to one of some persons and has not ended.
     *
     * @param array<int, string> $personIds  Ids of the persons whose absences may be deleted.
     * @param string             $absenceId  Id of the absence.
     *
     * @return Response No content.
     *
     * @throws HttpException When none of the persons has this absence.
     */
    private function removeAbsenceOf(array $personIds, string $absenceId): Response
    {
        foreach ($this->service->absencesOf($personIds) as $absence) {
            if (strtolower($absence['id']) === strtolower($absenceId)) {
                $this->service->removeAbsence($absence);

                return Response::noContent();
            }
        }
        throw HttpException::notFound('Abwesenheit nicht gefunden');
    }

    /**
     * Prepares absences for the JSON API.
     *
     * @param array<int, array<string, mixed>> $absences The absences as the service returns them.
     *
     * @return array<int, array<string, mixed>> With the reason as value and label, without who entered them.
     */
    private function describeAbsences(array $absences): array
    {
        return array_map(
            static fn (array $absence): array => [
                'reason'      => $absence['reason']->value,
                'reasonLabel' => $absence['reason']->label(),
            ] + array_diff_key($absence, ['createdBy' => true]),
            $absences
        );
    }

    /**
     * Returns the current players of a team the logged-in account coaches.
     *
     * @param string $teamId Id of the team.
     *
     * @return array<int, string> The ids.
     *
     * @throws HttpException When the account does not coach the team.
     */
    private function coachedPlayerIds(string $teamId): array
    {
        $user    = $this->session->requireRole([Role::COACH]);
        $coached = $this->reader->coachedTeamIds((string) $user->getPersonId());
        if (!in_array(strtolower($teamId), array_map('strtolower', $coached), true)) {
            throw HttpException::forbidden();
        }

        return $this->reader->currentPlayerIds($teamId);
    }

    /**
     * Stores an absence of a person, entered by the logged-in one.
     *
     * @param string               $personId Id of the person that is absent.
     * @param array<string, mixed> $body     The body with `from`, `to`, `reason` and `comment`.
     *
     * @return Response The number of events the person was cancelled for.
     *
     * @throws ValidationException When a value is invalid.
     */
    private function storeAbsence(string $personId, array $body): Response
    {
        $text  = static fn (mixed $value): ?string => is_string($value) ? $value : null;
        $count = $this->service->absent(
            $personId,
            $text($body['from'] ?? null),
            $text($body['to'] ?? null),
            $text($body['reason'] ?? null),
            $text($body['comment'] ?? null),
            $this->personId()
        );

        return Response::created(['cancelled' => $count]);
    }

    /**
     * Returns the person a request is about: the logged-in one, or a minor child of it.
     *
     * @param mixed $childId Id of the child from the request, or empty for the own person.
     *
     * @return string The id (UUID).
     *
     * @throws HttpException When nobody is logged in or the person may not act for the child.
     */
    private function subjectId(mixed $childId): string
    {
        $own = $this->personId();
        if ($childId === null || $childId === '') {
            return $own;
        }
        if (!is_string($childId) || !$this->guardianship->mayActFor($own, $childId)) {
            throw HttpException::forbidden();
        }

        return strtolower($childId);
    }

    /**
     * Returns the id of the logged-in person.
     *
     * @return string The id (UUID).
     *
     * @throws HttpException When nobody is logged in.
     */
    private function personId(): string
    {
        return (string) $this->session->requireUser()->getPersonId();
    }

    /**
     * Loads an event.
     *
     * @param string $id Id of the event.
     *
     * @return TeamEvent The event.
     *
     * @throws HttpException When it does not exist.
     */
    private function loadEvent(string $id): TeamEvent
    {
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
    private function day(?string $value, string $field): ?string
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
