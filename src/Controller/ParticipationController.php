<?php

declare(strict_types=1);

namespace Clubhuesli\Controller;

use Clubhuesli\Dao\GroupDao;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Dao\TeamEventDao;
use Clubhuesli\Http\HttpException;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\EventKind;
use Clubhuesli\Model\Participation;
use Clubhuesli\Model\Role;
use Clubhuesli\Model\TeamEvent;
use Clubhuesli\Service\MembershipReader;
use Clubhuesli\Service\ParticipationService;
use Clubhuesli\Validation\ValidationException;
use DateTimeImmutable;

/**
 * REST endpoints for registration and cancellation. Players answer for themselves, for the
 * events of the teams they play in; the coaches of a team see all answers of the team with
 * reasons and comments, other players only the number of registrations.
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
     */
    public function __construct(
        private readonly ParticipationService $service,
        private readonly TeamEventDao $eventDao,
        private readonly GroupDao $groupDao,
        private readonly PersonDao $personDao,
        private readonly MembershipReader $reader,
        private readonly Session $session,
    ) {
    }

    /**
     * Lists the coming events of the teams the person plays in, with the own answer: `GET /api/me/termine`.
     *
     * @param Request $request Request with the optional filters `von` (default: today) and `bis` (`YYYY-MM-DD`).
     *
     * @return Response The events, each with `myStatus` (offen, angemeldet, abgemeldet), the own reason and comment,
     *                  `registeredCount`, `cancelledCount`, `openCount`, `canRespond` and `canRegister`.
     *
     * @throws ValidationException When a date is invalid.
     */
    public function calendar(Request $request): Response
    {
        $personId = $this->personId();
        $from     = $this->day($request->getQueryParam('von'), 'von') ?? $this->service->now()->format('Y-m-d');
        $to       = $this->day($request->getQueryParam('bis'), 'bis');

        $events = [];
        $names = [];
        foreach ($this->service->eventsOf($personId, $from, $to) as $event) {
            $events[] = $this->describe($event, $personId, $names);
        }
        usort($events, static fn (array $a, array $b): int => [$a['date'], $a['startTime']] <=> [$b['date'], $b['startTime']]);

        return Response::ok(['events' => $events]);
    }

    /**
     * Returns one event with the own answer: `GET /api/me/termine/{id}`. Used by the link in the calendar subscription.
     *
     * @param Request               $request    The request.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The event, in the same form as in the list `GET /api/me/termine`.
     *
     * @throws HttpException When the event does not exist or the person is not addressed by it.
     */
    public function event(Request $request, array $parameters): Response
    {
        $personId = $this->personId();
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

        return $event->toArray() + [
            'teamName'        => $names[$groupId],
            'myStatus'        => $answer?->status ?? Participation::OPEN,
            'myAnswer'        => $answer?->toArray(),
            'registeredCount' => $counts['registered'],
            'cancelledCount'  => $counts['cancelled'],
            'openCount'       => $counts['open'],
            'canRespond'      => $this->service->isOpen($event),
            'canRegister'     => $this->service->isOpen($event) && !$this->service->isDeadlinePassed($event),
        ];
    }

    /**
     * Registers or cancels the logged-in player for an event: `PUT /api/termine/{id}/teilnahme`.
     *
     * @param Request               $request    Request with `status` (`angemeldet` or `abgemeldet`), and for a cancellation
     *                                          `reason` (`krank`, `verletzt`, `schule_arbeit`, `ferien`, `anderes`) and
     *                                          optionally `comment`.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The answer.
     *
     * @throws HttpException       When the event does not exist, the person does not play in the team, or the event is closed.
     * @throws ValidationException When a value is invalid.
     */
    public function respond(Request $request, array $parameters): Response
    {
        $personId = $this->personId();
        $event    = $this->loadEvent((string) $parameters['id']);
        if (!$this->service->isAddressedTo($event, $personId)) {
            throw HttpException::forbidden();
        }
        $body   = $request->getBody();
        $text   = static fn (mixed $value): ?string => is_string($value) ? $value : null;
        $answer = $this->service->respond(
            $event,
            $personId,
            (string) $text($body['status'] ?? null),
            $text($body['reason'] ?? null),
            $text($body['comment'] ?? null),
            $personId
        );

        return Response::ok([
            'participation' => $answer->toArray(),
            'registeredCount' => $this->service->counts($event)['registered'],
        ]);
    }

    /**
     * Cancels the logged-in player for a period: `POST /api/me/abwesenheiten`.
     *
     * @param Request $request Request with `from`, `to` (`YYYY-MM-DD`), `reason` and optionally `comment`.
     *
     * @return Response The number of events the player was cancelled for.
     *
     * @throws ValidationException When a value is invalid.
     */
    public function absence(Request $request): Response
    {
        $personId = $this->personId();
        $body     = $request->getBody();
        $text     = static fn (mixed $value): ?string => is_string($value) ? $value : null;
        $count    = $this->service->absent(
            $personId,
            $text($body['from'] ?? null),
            $text($body['to'] ?? null),
            $text($body['reason'] ?? null),
            $text($body['comment'] ?? null)
        );

        return Response::created(['cancelled' => $count]);
    }

    /**
     * Lists the answers of all players of the team: `GET /api/termine/{id}/teilnahmen`. Only for the coaches of the team,
     * because the reasons (illness, injury) are sensitive.
     *
     * @param Request               $request    The request.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The players with their answer (`offen` when they did not answer) and the counts.
     *
     * @throws HttpException When the event does not exist or the person is not a coach of the team.
     */
    public function answers(Request $request, array $parameters): Response
    {
        $user  = $this->session->requireRole([Role::COACH, Role::ADMIN, Role::OFFICE]);
        $event = $this->loadEvent((string) $parameters['id']);
        if ($event->getKind() === EventKind::ANLASS) {
            // Events of a group are looked after by admin and Geschäftsstelle.
            if (!$user->hasAnyRole([Role::ADMIN, Role::OFFICE])) {
                throw HttpException::forbidden();
            }
        } else {
            $own = array_map('strtolower', $this->reader->coachedTeamIds((string) $user->getPersonId()));
            if (!$user->hasRole(Role::COACH) || !in_array(strtolower((string) $event->getTeamId()), $own, true)) {
                throw HttpException::forbidden();
            }
        }

        $players = [];
        $counts  = [Participation::REGISTERED => 0, Participation::CANCELLED => 0, Participation::OPEN => 0];
        foreach ($this->service->answersOfTeam($event) as $row) {
            $person = $this->personDao->find($row['personId']);
            $answer = $row['answer'];
            $status = $answer?->status ?? Participation::OPEN;
            ++$counts[$status];
            $players[] = [
                'personId'    => $row['personId'],
                'displayName' => $person?->getDisplayName() ?? $row['personId'],
                'status'      => $status,
            ] + ($answer?->toArray() ?? []);
        }
        usort($players, static fn (array $a, array $b): int => strcmp($a['displayName'], $b['displayName']));

        return Response::ok(['event' => $event->toArray(), 'players' => $players, 'counts' => $counts]);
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
