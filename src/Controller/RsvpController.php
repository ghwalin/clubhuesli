<?php

declare(strict_types=1);

namespace Clubhuesli\Controller;

use Clubhuesli\Dao\EventNotificationDao;
use Clubhuesli\Dao\GroupDao;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Dao\TeamEventDao;
use Clubhuesli\Http\HttpException;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Model\TeamEvent;
use Clubhuesli\Service\ParticipationService;

/**
 * Answers an event with the link of a reminder, without login. The token in the link names the event and the person.
 * Opening a link stores nothing (link scanners do that); only the confirmation does, with the rules of the application.
 */
final class RsvpController
{
    /**
     * @param EventNotificationDao $log      The reminders with the hashes of their tokens.
     * @param TeamEventDao         $events   Events.
     * @param GroupDao             $groups   Groups.
     * @param PersonDao            $persons  Persons.
     * @param ParticipationService $service  Stores the answer.
     */
    public function __construct(
        private readonly EventNotificationDao $log,
        private readonly TeamEventDao $events,
        private readonly GroupDao $groups,
        private readonly PersonDao $persons,
        private readonly ParticipationService $service,
    ) {
    }

    /**
     * Tells what a link is for: `POST /api/rsvp/check`.
     *
     * @param Request $request Request with `token`.
     *
     * @return Response The event, the name of the person and its current answer.
     *
     * @throws HttpException When the link is unknown (404) or no longer usable (410).
     */
    public function check(Request $request): Response
    {
        [$event, $personId] = $this->resolve($request);

        return Response::ok([
            'name'     => $this->persons->find($personId)?->getDisplayName(),
            'teamName' => $this->groups->find((string) $event->getTeamId())?->getName(),
            'event'    => $event->toArray(),
            'myStatus' => $this->service->answerOf($event, $personId)?->status ?? 'open',
        ]);
    }

    /**
     * Stores the confirmed answer: `POST /api/rsvp`.
     *
     * @param Request $request Request with `token`, `status` (`attending` or `absent`), `reason` and `comment`.
     *
     * @return Response The stored status.
     *
     * @throws HttpException       When the link is unknown or no longer usable.
     * @throws \Clubhuesli\Validation\ValidationException When the answer is not valid.
     */
    public function respond(Request $request): Response
    {
        [$event, $personId] = $this->resolve($request);
        $text = static fn (string $key): ?string => is_string($request->getBody()[$key] ?? null) ? $request->getBody()[$key] : null;
        $answer = $this->service->respond($event, $personId, (string) $text('status'), $text('reason'), $text('comment'), $personId);

        return Response::ok(['myStatus' => $answer->status]);
    }

    /**
     * @param Request $request Request with `token`.
     *
     * @return array{TeamEvent, string} Event and person of the token.
     *
     * @throws HttpException When the link is unknown (404) or no longer usable (410).
     */
    private function resolve(Request $request): array
    {
        $token = $request->getBody()['token'] ?? null;
        $row   = is_string($token) && $token !== '' ? $this->log->findByTokenHash(hash('sha256', $token)) : null;
        $event = $row === null ? null : $this->events->find($row['eventId']);
        if ($row === null || $event === null || !$this->service->isAddressedTo($event, $row['personId'])) {
            throw new HttpException(404, 'Dieser Link ist ungültig.');
        }
        $gone = match (true) {
            $event->getStatus() === TeamEvent::STATUS_CANCELLED               => 'Der Termin wurde abgesagt.',
            $event->getDate() . ' ' . $event->getStartTime() !== $row['eventStart'] => 'Der Termin wurde verschoben. Der Link gilt nicht mehr.',
            !$this->service->isOpen($event)                                   => 'Der Termin ist vorbei.',
            $this->service->isDeadlinePassed($event)                          => 'Der Anmeldeschluss ist vorbei. Antworten über den Link ist nicht mehr möglich.',
            default                                                           => null,
        };
        if ($gone !== null) {
            throw new HttpException(410, $gone);
        }

        return [$event, $row['personId']];
    }
}
