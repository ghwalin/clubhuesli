<?php

declare(strict_types=1);

namespace Clubhuesli\Controller;

use Clubhuesli\Dao\HelperAssignmentTypeDao;
use Clubhuesli\Dao\HelperEventDao;
use Clubhuesli\Dao\HelperEventTypeDao;
use Clubhuesli\Dao\SeasonDao;
use Clubhuesli\Http\HttpException;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\HelperAssignment;
use Clubhuesli\Model\HelperEvent;
use Clubhuesli\Model\HelperEventStatus;
use Clubhuesli\Model\HelperShift;
use Clubhuesli\Model\Role;
use Clubhuesli\Validation\ValidationException;

/**
 * REST endpoints for the helper events (Anlässe) with their shifts and assignments.
 * Only the helper coordinator and the admin may use them.
 */
final class HelperEventController
{
    /**
     * @param HelperEventDao          $events          Data access for helper events.
     * @param HelperEventTypeDao      $eventTypes      Data access for event types (the template).
     * @param HelperAssignmentTypeDao $assignmentTypes Data access for assignment types.
     * @param SeasonDao               $seasonDao       Data access for seasons (derived from the date).
     * @param Session                 $session         Session of the current request.
     */
    public function __construct(
        private readonly HelperEventDao $events,
        private readonly HelperEventTypeDao $eventTypes,
        private readonly HelperAssignmentTypeDao $assignmentTypes,
        private readonly SeasonDao $seasonDao,
        private readonly Session $session,
    ) {
    }

    /**
     * Lists the events: `GET /api/helper/events`.
     *
     * @param Request $request Request; `from` (date) and `status` filter the list.
     *
     * @return Response The events with the numbers of their assignments.
     */
    public function index(Request $request): Response
    {
        $this->requireManager();
        $list = $this->events->findAll($request->getQueryParam('from'), $request->getQueryParam('status'));

        return Response::ok(['events' => array_map(fn (HelperEvent $event): array => $this->serialise($event, false), $list)]);
    }

    /**
     * Shows an event with its shifts and assignments: `GET /api/helper/events/{id}`.
     *
     * @param Request               $request    The request.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The event.
     */
    public function show(Request $request, array $parameters): Response
    {
        $this->requireManager();

        return Response::ok(['event' => $this->serialise($this->load($parameters['id']), true)]);
    }

    /**
     * Creates an event and generates its assignments: `POST /api/helper/events`.
     *
     * Every shift gets a copy of the assignments of the event type. A date in the past or outside of the seasons is
     * stored but reported in `warnings`.
     *
     * @param Request $request Request with label, eventTypeId, date, startTime, endTime, shiftCount, shifts, location, remark.
     *
     * @return Response The created event.
     *
     * @throws ValidationException When a rule is violated.
     */
    public function store(Request $request): Response
    {
        $this->requireManager();
        $body  = $request->getBody();
        $event = $this->build($body);
        $type  = $this->eventTypes->find((string) $event->getEventTypeId());
        if ($type === null) {
            throw new ValidationException('eventTypeId', 'Die Anlassart existiert nicht');
        }
        if (!$type->isActive()) {
            throw new ValidationException('eventTypeId', 'Bitte nur aktive Anlassarten wählen');
        }
        $times  = $event->shiftTimes($body['shiftCount'] ?? null, $body['shifts'] ?? null);
        $shifts = [];
        foreach ($times as $index => $time) {
            $shift = new HelperShift($index + 1, $time['startTime'], $time['endTime']);
            foreach ($type->getPositions() as $position) {
                $assignmentType = $this->assignmentTypes->find($position['assignmentTypeId']);
                if ($assignmentType === null) {
                    continue;
                }
                for ($count = 0; $count < $position['quantity']; ++$count) {
                    $shift->addAssignment(HelperAssignment::copyOf($assignmentType, $event->shiftStart($shift)));
                }
            }
            $shifts[] = $shift;
        }
        $event->setShifts($shifts);
        $this->events->save($event);

        return Response::created(['event' => $this->serialise($event, true), 'warnings' => $this->warnings($event)]);
    }

    /**
     * Updates an event: `PUT /api/helper/events/{id}`.
     *
     * The event type stays. A new number of shifts adds shifts (with the assignments of shift 1 as template) or removes
     * the last ones; shifts with registered helpers are only removed when `confirm` is true. Moving the date or the start of
     * a shift moves its assignments with it.
     *
     * @param Request               $request    Request with the attributes; `shifts` lists the times of all shifts.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The updated event.
     *
     * @throws HttpException       When the event does not exist or helpers would lose their registration unconfirmed.
     * @throws ValidationException When a rule is violated.
     */
    public function update(Request $request, array $parameters): Response
    {
        $this->requireManager();
        $existing = $this->load($parameters['id']);
        $body     = $request->getBody();

        $changed = $this->build($body + ['eventTypeId' => $existing->getEventTypeId()], $existing);
        $changed->setStatus($existing->getStatus());
        $oldStarts = [];
        foreach ($existing->getShifts() as $shift) {
            $oldStarts[$shift->getNumber()] = $existing->shiftStart($shift);
        }
        if (!isset($body['shifts']) && !isset($body['shiftCount']) && count($existing->getShifts()) === 1) {
            // a single shift always has the times of the event
            $body['shiftCount'] = 1;
        } elseif (!isset($body['shifts']) && !isset($body['shiftCount'])) {
            $body['shifts'] = array_map(
                static fn (HelperShift $shift): array => ['startTime' => $shift->getStartTime(), 'endTime' => $shift->getEndTime()],
                $existing->getShifts()
            );
        }
        $times = $changed->shiftTimes($body['shiftCount'] ?? null, $body['shifts'] ?? null);

        $removed = array_slice($existing->getShifts(), count($times));
        $helpers = array_sum(array_map(static fn (HelperShift $shift): int => $shift->countHelpers(), $removed));
        if ($helpers > 0 && ($body['confirm'] ?? false) !== true) {
            throw new HttpException(409, "In dieser Schicht sind {$helpers} Helfer angemeldet");
        }

        $first  = $existing->getShifts()[0] ?? null;
        $shifts = [];
        foreach ($times as $index => $time) {
            $number = $index + 1;
            $old    = $existing->getShifts()[$index] ?? null;
            if ($old !== null) {
                $old->setTimes($time['startTime'], $time['endTime']);
                $shift = $old;
                $delta = (int) round(((new \DateTimeImmutable($changed->shiftStart($shift)))->getTimestamp()
                    - (new \DateTimeImmutable($oldStarts[$number]))->getTimestamp()) / 60);
                if ($delta !== 0) {
                    foreach ($shift->getAssignments() as $assignment) {
                        $assignment->move($delta);
                    }
                }
            } else {
                $shift = new HelperShift($number, $time['startTime'], $time['endTime']);
                foreach ($first?->getAssignments() ?? [] as $template) {
                    $shift->addAssignment($template->copyToShift($changed->shiftStart($first), $changed->shiftStart($shift)));
                }
            }
            $shifts[] = $shift;
        }
        $changed->setShifts($shifts);
        $this->events->save($changed);

        return Response::ok(['event' => $this->serialise($changed, true), 'warnings' => $this->warnings($changed)]);
    }

    /**
     * Cancels an event: `POST /api/helper/events/{id}/cancel`. The event stays with its registrations.
     *
     * @param Request               $request    The request.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The event.
     */
    public function cancel(Request $request, array $parameters): Response
    {
        return $this->setStatus($parameters['id'], HelperEventStatus::CANCELLED);
    }

    /**
     * Takes the cancellation back: `POST /api/helper/events/{id}/reactivate`.
     *
     * @param Request               $request    The request.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The event.
     */
    public function reactivate(Request $request, array $parameters): Response
    {
        return $this->setStatus($parameters['id'], HelperEventStatus::ACTIVE);
    }

    /**
     * Deletes an event without registered helpers: `DELETE /api/helper/events/{id}`.
     *
     * @param Request               $request    The request.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response An empty response.
     *
     * @throws HttpException When the event does not exist or has registered helpers.
     */
    public function destroy(Request $request, array $parameters): Response
    {
        $this->requireManager();
        $event = $this->load($parameters['id']);
        if ($event->countHelpers() > 0) {
            throw new HttpException(409, 'Der Anlass hat angemeldete Helfer und kann nur abgesagt werden');
        }
        $this->events->delete((string) $event->getId());

        return Response::noContent();
    }

    /**
     * Adds an assignment to a shift: `POST /api/helper/events/{id}/assignments`.
     *
     * @param Request               $request    Request with `assignmentTypeId` and `shiftNumber` (default 1).
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The event.
     *
     * @throws ValidationException When the assignment type or the shift is invalid.
     */
    public function addAssignment(Request $request, array $parameters): Response
    {
        $this->requireManager();
        $event = $this->load($parameters['id']);
        $body  = $request->getBody();

        $type = is_string($body['assignmentTypeId'] ?? null) ? $this->assignmentTypes->find($body['assignmentTypeId']) : null;
        if ($type === null) {
            throw new ValidationException('assignmentTypeId', 'Bitte eine Einsatzart wählen');
        }
        if (!$type->isActive()) {
            throw new ValidationException('assignmentTypeId', 'Bitte nur aktive Einsatzarten wählen');
        }
        $number = (int) ($body['shiftNumber'] ?? 1);
        foreach ($event->getShifts() as $shift) {
            if ($shift->getNumber() === $number) {
                $shift->addAssignment(HelperAssignment::copyOf($type, $event->shiftStart($shift)));
                $this->events->save($event);

                return Response::created(['event' => $this->serialise($event, true)]);
            }
        }
        throw new ValidationException('shiftNumber', 'Die Schicht existiert nicht');
    }

    /**
     * Overrides the times or the remark of one assignment: `PUT /api/helper/assignments/{id}`.
     *
     * @param Request               $request    Request with `startAt` and `endAt` (`YYYY-MM-DD HH:MM`) and/or `remark`.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The event.
     *
     * @throws ValidationException When a value is invalid.
     */
    public function updateAssignment(Request $request, array $parameters): Response
    {
        $this->requireManager();
        [$event, $assignment] = $this->loadAssignment($parameters['id']);
        $body = $request->getBody();

        $errors = [];
        foreach (['startAt', 'endAt'] as $field) {
            if (isset($body[$field]) !== isset($body[$field === 'startAt' ? 'endAt' : 'startAt'])) {
                $errors[] = ['field' => $field, 'message' => 'Bitte Start- und Endzeit angeben'];
            }
        }
        if ($errors !== []) {
            throw ValidationException::fromErrors(array_slice($errors, 0, 1));
        }
        if (isset($body['startAt'], $body['endAt'])) {
            $assignment->setTimes((string) $body['startAt'], (string) $body['endAt']);
        }
        if (array_key_exists('remark', $body)) {
            $assignment->setRemark(is_scalar($body['remark']) ? (string) $body['remark'] : null);
        }
        $this->events->save($event);

        return Response::ok(['event' => $this->serialise($event, true)]);
    }

    /**
     * Removes one assignment: `DELETE /api/helper/assignments/{id}`; with a registered helper only with `?confirm=1`.
     *
     * @param Request               $request    The request.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The event.
     *
     * @throws HttpException When a helper is registered and the removal is not confirmed.
     */
    public function removeAssignment(Request $request, array $parameters): Response
    {
        $this->requireManager();
        [$event, $assignment] = $this->loadAssignment($parameters['id']);
        if ($assignment->hasHelper() && $request->getQueryParam('confirm') !== '1') {
            throw new HttpException(409, 'Für diesen Einsatz ist ein Helfer angemeldet; bitte das Entfernen bestätigen');
        }
        foreach ($event->getShifts() as $shift) {
            $shift->setAssignments(array_filter(
                $shift->getAssignments(),
                static fn (HelperAssignment $other): bool => $other->getId() !== $assignment->getId()
            ));
        }
        $this->events->save($event);

        return Response::ok(['event' => $this->serialise($event, true)]);
    }

    /**
     * Builds an event from a payload and derives the season.
     *
     * @param array<string, mixed> $body     Payload.
     * @param HelperEvent|null     $existing The stored event when updating.
     *
     * @return HelperEvent The event without shifts; a stored one keeps its id.
     *
     * @throws ValidationException When a value is invalid.
     */
    private function build(array $body, ?HelperEvent $existing = null): HelperEvent
    {
        $event = HelperEvent::fromArray($body);
        if ($existing !== null) {
            $event->setId($existing->getId());
        }
        $event->setSeasonId($this->seasonOf((string) $event->getDate()));

        return $event;
    }

    /**
     * Finds the season that contains a date.
     *
     * @param string $date Date `YYYY-MM-DD`.
     *
     * @return int|null Id of the season, null when there is none.
     */
    private function seasonOf(string $date): ?int
    {
        foreach ($this->seasonDao->findAll() as $season) {
            if ($season->getStartDate()?->format('Y-m-d') <= $date && $season->getEndDate()?->format('Y-m-d') >= $date) {
                return $season->getId();
            }
        }

        return null;
    }

    /**
     * Lists the warnings of an event that is stored all the same.
     *
     * @param HelperEvent $event The event.
     *
     * @return array<int, string> The warnings.
     */
    private function warnings(HelperEvent $event): array
    {
        $warnings = [];
        if ($event->isInThePast()) {
            $warnings[] = 'Das Datum liegt in der Vergangenheit; Anmeldungen für vergangene Schichten erfasst nur noch die Koordinatorin';
        }
        if ($event->getSeasonId() === null) {
            $warnings[] = 'Das Datum liegt in keiner Saison; der Anlass zählt nicht an die Pflichteinsätze';
        }

        return $warnings;
    }

    /**
     * Sets the status of an event.
     *
     * @param string            $id     Id of the event.
     * @param HelperEventStatus $status The new status.
     *
     * @return Response The event.
     */
    private function setStatus(string $id, HelperEventStatus $status): Response
    {
        $this->requireManager();
        $event = $this->load($id);
        $event->setStatus($status);
        $this->events->save($event);

        return Response::ok(['event' => $this->serialise($event, true)]);
    }

    /**
     * Loads an event or fails.
     *
     * @param string $id Id of the event.
     *
     * @return HelperEvent The event.
     *
     * @throws HttpException When the event does not exist.
     */
    private function load(string $id): HelperEvent
    {
        $event = $this->events->find($id);
        if ($event === null) {
            throw HttpException::notFound('Anlass nicht gefunden');
        }

        return $event;
    }

    /**
     * Loads the event of an assignment together with the assignment.
     *
     * @param string $assignmentId Id of the assignment.
     *
     * @return array{0: HelperEvent, 1: HelperAssignment} Event and assignment.
     *
     * @throws HttpException When the assignment does not exist.
     */
    private function loadAssignment(string $assignmentId): array
    {
        $event = $this->events->findByAssignment($assignmentId);
        $shift = $event?->shiftOf(strtolower($assignmentId));
        foreach ($shift?->getAssignments() ?? [] as $assignment) {
            if ($assignment->getId() === strtolower($assignmentId)) {
                return [$event, $assignment];
            }
        }
        throw HttpException::notFound('Einsatz nicht gefunden');
    }

    /**
     * Turns an event into the payload of the API.
     *
     * @param HelperEvent $event   The event.
     * @param bool        $details True to list the shifts with their assignments.
     *
     * @return array<string, mixed> The payload.
     */
    private function serialise(HelperEvent $event, bool $details): array
    {
        $type   = $this->eventTypes->find((string) $event->getEventTypeId());
        $total  = 0;
        $open   = 0;
        $shifts = [];
        foreach ($event->getShifts() as $shift) {
            $assignments = [];
            foreach ($shift->getAssignments() as $assignment) {
                ++$total;
                $open += $assignment->hasHelper() ? 0 : 1;
                $assignments[] = $assignment->toArray();
            }
            $shifts[] = [
                'id' => $shift->getId(), 'number' => $shift->getNumber(), 'startTime' => $shift->getStartTime(),
                'endTime' => $shift->getEndTime(), 'assignments' => $assignments,
            ];
        }
        $data = $event->toArray() + [
            'eventTypeLabel'  => $type?->getLabel(),
            'assignmentCount' => $total,
            'openCount'       => $open,
            'helperCount'     => $event->countHelpers(),
        ];

        return $details ? $data + ['shifts' => $shifts] : $data;
    }

    /**
     * Checks that the helper coordinator or the admin is logged in.
     *
     * @throws HttpException When nobody is logged in or the role does not match.
     */
    private function requireManager(): void
    {
        $this->session->requireRole([Role::ADMIN, Role::HELPER_COORDINATOR]);
    }
}
