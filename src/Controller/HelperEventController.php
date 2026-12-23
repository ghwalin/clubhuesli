<?php

declare(strict_types=1);

namespace Clubhuesli\Controller;

use Clubhuesli\Dao\HelperAssignmentTypeDao;
use Clubhuesli\Dao\GroupDao;
use Clubhuesli\Dao\HelperEventDao;
use Clubhuesli\Dao\TeamEventDao;
use Clubhuesli\Dao\MailQueueDao;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Dao\HelperEventTypeDao;
use Clubhuesli\Dao\SeasonDao;
use Clubhuesli\Http\HttpException;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Service\GuardianshipService;
use Clubhuesli\Model\HelperAssignment;
use Clubhuesli\Model\HelperEvent;
use Clubhuesli\Model\EventKind;
use Clubhuesli\Model\GroupStatus;
use Clubhuesli\Model\GroupType;
use Clubhuesli\Model\HelperEventStatus;
use Clubhuesli\Model\TeamEvent;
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
     * @param PersonDao|null          $persons         Persons (addresses for the cancellation mail).
     * @param MailQueueDao|null       $queue           Queue of the outgoing mails.
     * @param TeamEventDao|null       $teamEvents      Trainings and matches (linked games).
     * @param GroupDao|null           $groups          Groups (names of the teams).
     */
    public function __construct(
        private readonly HelperEventDao $events,
        private readonly HelperEventTypeDao $eventTypes,
        private readonly HelperAssignmentTypeDao $assignmentTypes,
        private readonly SeasonDao $seasonDao,
        private readonly Session $session,
        private readonly ?PersonDao $persons = null,
        private readonly ?MailQueueDao $queue = null,
        private readonly ?TeamEventDao $teamEvents = null,
        private readonly ?GroupDao $groups = null,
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
        if (($body['notify'] ?? true) !== false) {
            $this->notifyRemovedShifts($changed, $removed);
        }

        return Response::ok(['event' => $this->serialise($changed, true), 'warnings' => $this->warnings($changed)]);
    }

    /**
     * Cancels an event: `POST /api/helper/events/{id}/cancel`. The event stays with its registrations; the registered helpers
     * and the persons with a credit (for minors also their guardians) get a mail unless the body says `notify: false`.
     *
     * @param Request               $request    The request (body `notify`, default true).
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The event.
     */
    public function cancel(Request $request, array $parameters): Response
    {
        $this->requireManager();
        $event  = $this->load($parameters['id']);
        $wasActive = $event->getStatus() === HelperEventStatus::ACTIVE;
        $response  = $this->setStatus($parameters['id'], HelperEventStatus::CANCELLED);
        if ($wasActive && ($request->getBody()['notify'] ?? true) !== false) {
            $this->notifyCancellation($event);
        }

        return $response;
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
     * Removes one assignment: `DELETE /api/helper/assignments/{id}`.
     *
     * As soon as somebody is registered for an assignment of that kind in the shift, the number of places can only be raised
     * (adding), no longer reduced.
     *
     * @param Request               $request    The request.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The event.
     *
     * @throws HttpException When somebody is registered for this assignment or for another place of the same assignment in the shift.
     */
    public function removeAssignment(Request $request, array $parameters): Response
    {
        $this->requireManager();
        [$event, $assignment] = $this->loadAssignment($parameters['id']);
        foreach ($event->getShifts() as $shift) {
            $ids = array_map(static fn (HelperAssignment $other): ?string => $other->getId(), $shift->getAssignments());
            if (!in_array($assignment->getId(), $ids, true)) {
                continue;
            }
            foreach ($shift->getAssignments() as $sibling) {
                if ($sibling->getLabel() === $assignment->getLabel() && $sibling->hasHelper()) {
                    throw new HttpException(409, 'Für diesen Einsatz gibt es schon Anmeldungen; die Platzanzahl lässt sich nur noch erhöhen');
                }
            }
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
     * Lists the upcoming matches of the active teams that can be linked to a helper event: `GET /api/helper/games`.
     *
     * @param Request $request Request; `from` (date, default today).
     *
     * @return Response The matches with team, date, time, place and the helper event they already belong to.
     */
    public function games(Request $request): Response
    {
        $this->requireManager();
        $from  = is_string($request->getQueryParam('from')) && $request->getQueryParam('from') !== '' ? (string) $request->getQueryParam('from') : date('Y-m-d');
        $games = [];
        foreach ($this->groups?->findAll() ?? [] as $group) {
            if ($group->getGroupType() !== GroupType::TEAM || $group->getStatus() !== GroupStatus::ACTIVE) {
                continue;
            }
            foreach ($this->teamEvents?->findByTeam((string) $group->getId(), $from, null, EventKind::MATCH) ?? [] as $match) {
                if ($match->getStatus() === TeamEvent::STATUS_CANCELLED) {
                    continue;
                }
                $linked  = $this->events->eventIdOfGame((string) $match->getId());
                $games[] = $this->describeGame($match, (string) $group->getName()) + [
                    'linkedEventId' => $linked, 'linkedEventLabel' => $linked === null ? null : $this->events->find($linked)?->getLabel(),
                ];
            }
        }
        usort($games, static fn (array $a, array $b): int => [$a['date'], $a['startTime']] <=> [$b['date'], $b['startTime']]);

        return Response::ok(['games' => $games]);
    }

    /**
     * Notes the date, start and status of a match.
     *
     * @param TeamEvent|null $match The match.
     *
     * @return array{date: string, startTime: string, status: string}|null The state, null without a match.
     */
    private function stateOf(?TeamEvent $match): ?array
    {
        return $match === null ? null : [
            'date' => (string) $match->getDate(), 'startTime' => (string) $match->getStartTime(), 'status' => $match->getStatus(),
        ];
    }

    /**
     * Lists what changed at the linked matches since the coordinator last saw them. Nothing is adapted automatically.
     *
     * @param HelperEvent $event The event.
     *
     * @return array<int, string> One hint per changed match.
     */
    private function gameWarnings(HelperEvent $event): array
    {
        $warnings = [];
        foreach ($event->getGameIds() as $gameId) {
            $match = $this->teamEvents?->find($gameId);
            $seen  = $event->getSeenGames()[$gameId] ?? null;
            if ($match === null || $seen === null) {
                continue;
            }
            $name = $match->getTitle() ?? $match->getOpponent() ?? 'Spiel';
            if ($match->getStatus() === TeamEvent::STATUS_CANCELLED && $seen['status'] !== TeamEvent::STATUS_CANCELLED) {
                $warnings[] = "Das Spiel «{$name}» wurde abgesagt";
            } elseif ($seen['date'] !== $match->getDate() || $seen['startTime'] !== $match->getStartTime()) {
                $warnings[] = "Das Spiel «{$name}» wurde verschoben: {$seen['date']} {$seen['startTime']} → {$match->getDate()} {$match->getStartTime()}";
            }
        }

        return $warnings;
    }

    /**
     * Confirms the hints about the linked matches: `POST /api/helper/events/{id}/games/acknowledge`.
     *
     * @param Request               $request    The request.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The event without hints.
     */
    public function acknowledgeGames(Request $request, array $parameters): Response
    {
        $this->requireManager();
        $event = $this->load($parameters['id']);
        $seen  = [];
        foreach ($event->getGameIds() as $gameId) {
            $seen[$gameId] = $this->stateOf($this->teamEvents?->find($gameId));
        }
        $event->setSeenGames(array_filter($seen));
        $this->events->save($event);

        return Response::ok(['event' => $this->serialise($event, true)]);
    }

    /**
     * Describes a match for the lists.
     *
     * @param TeamEvent $match    The match.
     * @param string    $teamName Name of the team.
     *
     * @return array<string, mixed> id, team, title, opponent, date, startTime, endTime, location.
     */
    private function describeGame(TeamEvent $match, string $teamName): array
    {
        return [
            'id' => $match->getId(), 'team' => $teamName, 'title' => $match->getTitle(), 'opponent' => $match->getOpponent(),
            'date' => $match->getDate(), 'startTime' => $match->getStartTime(), 'endTime' => $match->getEndTime(),
            'location' => $match->getLocation(), 'status' => $match->getStatus(),
        ];
    }

    /**
     * Checks that the linked games are matches that exist and do not belong to another helper event.
     *
     * @param HelperEvent $event The event.
     *
     * @throws ValidationException When a game is unknown, not a match or already linked elsewhere.
     */
    private function checkGames(HelperEvent $event): void
    {
        foreach ($event->getGameIds() as $gameId) {
            $match = $this->teamEvents?->find($gameId);
            if ($match === null || $match->getKind() !== EventKind::MATCH) {
                throw new ValidationException('gameIds', 'Es lassen sich nur bestehende Spiele verknüpfen');
            }
            $other = $this->events->eventIdOfGame($gameId);
            if ($other !== null && $other !== $event->getId()) {
                throw new ValidationException('gameIds', 'Ein Spiel kann nicht zu zwei Helferanlässen gehören');
            }
        }
    }

    /**
     * Queues the mails about a cancelled event for the registered helpers and the persons with a credit.
     *
     * @param HelperEvent $event The cancelled event.
     */
    private function notifyCancellation(HelperEvent $event): void
    {
        $this->mailParticipants(
            $event->getShifts(),
            "Anlass abgesagt: {$event->getLabel()} am {$event->getDate()}",
            static fn (HelperShift $shift, HelperAssignment $assignment, bool $credit, ?string $child): string => "Der Anlass {$event->getLabel()} am {$event->getDate()} wurde abgesagt. "
                . match (true) {
                    $child === null => $credit ? 'Der Einsatz, für den du die Gutschrift erhältst, entfällt.' : 'Dein Einsatz entfällt.',
                    $credit         => "Der Einsatz, für den {$child} die Gutschrift erhält, entfällt.",
                    default         => "Der Einsatz von {$child} entfällt.",
                } . "\n"
        );
    }

    /**
     * Queues the mails about shifts that were removed for their registered helpers and the persons with a credit.
     *
     * @param HelperEvent            $event   The event.
     * @param array<int, HelperShift> $removed The removed shifts.
     */
    private function notifyRemovedShifts(HelperEvent $event, array $removed): void
    {
        $this->mailParticipants(
            $removed,
            "Schicht entfällt: {$event->getLabel()} am {$event->getDate()}",
            static fn (HelperShift $shift, HelperAssignment $assignment, bool $credit, ?string $child): string => "Beim Anlass {$event->getLabel()} am {$event->getDate()} entfällt die Schicht {$shift->getNumber()} ({$shift->getStartTime()}–{$shift->getEndTime()}). "
                . match (true) {
                    $child === null => $credit ? "Der Einsatz «{$assignment->getLabel()}», für den du die Gutschrift erhältst, entfällt." : "Dein Einsatz «{$assignment->getLabel()}» entfällt.",
                    $credit         => "Der Einsatz «{$assignment->getLabel()}», für den {$child} die Gutschrift erhält, entfällt.",
                    default         => "Der Einsatz «{$assignment->getLabel()}» von {$child} entfällt.",
                }
                . " Du kannst dich im Clubhüsli unter «Helfereinsätze» für einen anderen offenen Einsatz anmelden.\n"
        );
    }

    /**
     * Queues one mail per address for the registered helpers and the persons with a credit of some shifts.
     *
     * @param array<int, HelperShift> $shifts  The shifts.
     * @param string                  $subject Subject of the mails.
     * @param callable                $body    Builds the text: (shift, assignment, true for the person with the credit, name of
     *                                         the child when the mail goes to a guardian, else null).
     */
    private function mailParticipants(array $shifts, string $subject, callable $body): void
    {
        if ($this->persons === null || $this->queue === null) {
            return;
        }
        $guardianship = new GuardianshipService($this->persons);
        $mails        = [];
        $add          = static function (?string $email, string $text) use (&$mails, $subject): void {
            if ($email === null || $email === '') {
                return;
            }
            $key = strtolower($email);
            if (!isset($mails[$key])) {
                $mails[$key] = ['to' => $email, 'subject' => $subject, 'body' => $text];
            } elseif (!str_contains($mails[$key]['body'], $text)) {
                $mails[$key]['body'] .= "\n" . $text;
            }
        };
        foreach ($shifts as $shift) {
            foreach ($shift->getAssignments() as $assignment) {
                if (!$assignment->hasHelper()) {
                    continue;
                }
                $helperId = $assignment->getHelperId();
                foreach ([[$helperId, false], [$assignment->getCreditedPersonId(), true]] as [$personId, $credit]) {
                    $person = $personId === null ? null : $this->persons->find($personId);
                    if ($person === null) {
                        continue;
                    }
                    $add($person->getEmail(), $body($shift, $assignment, $credit, null));
                    // A player who helps for the own credit is one assignment: the guardians read about it once.
                    if ($credit && $personId === $helperId) {
                        continue;
                    }
                    foreach ($guardianship->guardiansOfMinor($personId) as $guardian) {
                        $add($guardian->getEmail(), $body($shift, $assignment, $credit, $person->getDisplayName()));
                    }
                }
            }
        }
        $this->queue->enqueue(array_values($mails));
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
            // The reminder to the coordinator is armed again when the date changes.
            $event->setReminderSentAt($existing->getDate() === $event->getDate() ? $existing->getReminderSentAt() : null);
        }
        $event->setSeasonId($this->seasonOf((string) $event->getDate()));
        if ($existing !== null && !array_key_exists('gameIds', $body)) {
            $event->setGameIds($existing->getGameIds());
        }
        $this->checkGames($event);
        $seen = $existing?->getSeenGames() ?? [];
        foreach ($event->getGameIds() as $gameId) {
            $seen[$gameId] ??= $this->stateOf($this->teamEvents?->find($gameId));
        }
        $event->setSeenGames(array_filter($seen));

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
        $games = [];
        foreach ($event->getGameIds() as $gameId) {
            $match = $this->teamEvents?->find($gameId);
            if ($match !== null) {
                $games[] = $this->describeGame($match, (string) $this->groups?->find((string) $match->getTeamId())?->getName());
            }
        }
        $data = $event->toArray() + [
            'games'           => $games,
            'gameWarnings'    => $this->gameWarnings($event),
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
