<?php

declare(strict_types=1);

namespace Clubhuesli\Controller;

use Clubhuesli\Dao\GroupDao;
use Clubhuesli\Dao\JsAttendanceDao;
use Clubhuesli\Dao\JsOfferDao;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Dao\TeamEventDao;
use Clubhuesli\Http\HttpException;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\EventKind;
use Clubhuesli\Model\JsOffer;
use Clubhuesli\Model\Participation;
use Clubhuesli\Model\Role;
use Clubhuesli\Model\TeamEvent;
use Clubhuesli\Model\User;
use Clubhuesli\Service\GuardianshipService;
use Clubhuesli\Service\MembershipReader;
use Clubhuesli\Service\ParticipationService;
use Clubhuesli\Validation\ValidationException;
use DateTimeImmutable;

/**
 * Who takes part in an event, as the team sees it, and the confirmation of the attendance. There is one status per
 * person and event: what was registered or cancelled beforehand is corrected by the coach afterwards and counts
 * as attendance. The attendance of every training and match is confirmed; for the teams of a J+S offer this is the
 * attendance control (AWK) with time, duration and place.
 *
 * The coaches see and change their own teams; J+S coordination, Geschäftsstelle and admin the trainings, matches and training days
 * of the teams in a J+S offer. Reasons and comments are sensitive and only shown to the coaches of the team.
 */
final class AttendanceController
{
    /** Roles that look after the attendance of all teams of the J+S offers. */
    private const MANAGERS = [Role::ADMIN, Role::OFFICE, Role::JS_COORDINATOR];

    /** Longest duration of an activity in minutes. */
    private const MAX_DURATION = 600;

    /**
     * @param ParticipationService $service      The rules of registration and cancellation.
     * @param TeamEventDao         $eventDao     Data access for events.
     * @param GroupDao             $groupDao     Data access for groups.
     * @param PersonDao            $personDao    Data access for persons.
     * @param MembershipReader     $reader       Read service for memberships.
     * @param Session              $session      Session of the current request.
     * @param GuardianshipService  $guardianship Who may act for whom.
     * @param JsOfferDao           $offerDao     Data access for J+S offers.
     * @param JsAttendanceDao      $attendanceDao Data access for the J+S details of events.
     */
    public function __construct(
        private readonly ParticipationService $service,
        private readonly TeamEventDao $eventDao,
        private readonly GroupDao $groupDao,
        private readonly PersonDao $personDao,
        private readonly MembershipReader $reader,
        private readonly Session $session,
        private readonly GuardianshipService $guardianship,
        private readonly JsOfferDao $offerDao,
        private readonly JsAttendanceDao $attendanceDao,
    ) {
    }

    /**
     * Lists players and coaches with their status: `GET /api/events/{id}/participations`.
     *
     * @param Request               $request    The request.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response Players and coaches with their answer (`open` when they did not answer), counted separately;
     *                  `canEdit`, `attendance` with the confirmation or null, and `awk` with the J+S details or null.
     *
     * @throws HttpException When the event does not exist or the person may not see it.
     */
    public function show(Request $request, array $parameters): Response
    {
        $user  = $this->requireUser();
        $event = $this->loadEvent((string) $parameters['id']);

        return Response::ok($this->describe($event, $user, $this->access($event, $user)));
    }

    /**
     * Sets the status of one player or coach: `PUT /api/events/{id}/participations/{personId}`.
     *
     * @param Request               $request    Request with `status` (`attending` or `absent`).
     * @param array<string, string> $parameters Route parameters with the keys `id` and `personId`.
     *
     * @return Response The new list, as {@see self::show()}.
     *
     * @throws HttpException       When not allowed, the person is not in the team, or the event is read-only.
     * @throws ValidationException When the status is invalid.
     */
    public function update(Request $request, array $parameters): Response
    {
        $user   = $this->requireUser();
        $event  = $this->loadEvent((string) $parameters['id']);
        $access = $this->access($event, $user);
        $this->assertEditable($access);

        $lineUp   = $this->service->lineUp($event, $this->teamDay($event, $access['offers']));
        $personId = strtolower((string) $parameters['personId']);
        if (!in_array($personId, array_map('strtolower', [...$lineUp['players'], ...$lineUp['coaches']]), true)) {
            throw HttpException::notFound('Diese Person gehört nicht zum Termin');
        }
        $status = $request->getBody()['status'] ?? null;
        $this->service->setByTeam($event, $personId, is_string($status) ? $status : '', (string) $user->getPersonId());

        return Response::ok($this->describe($event, $user, $access));
    }

    /**
     * Confirms the attendance of a training, match or training day: `POST /api/events/{id}/awk`. Everybody listed in
     * `present` took part, all other players and coaches did not. It may be confirmed again until the J+S offer
     * is closed.
     *
     * @param Request               $request    Request with `present` (ids) and, for the event of a J+S course,
     *                                          depending on the activity `startTime`, `duration` (minutes) and
     *                                          `location`.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The new list, as {@see self::show()}.
     *
     * @throws HttpException       When not allowed, the event takes no confirmation, has not started or the offer
     *                             is closed.
     * @throws ValidationException When a value is invalid.
     */
    public function confirm(Request $request, array $parameters): Response
    {
        $user   = $this->requireUser();
        $event  = $this->loadEvent((string) $parameters['id']);
        $access = $this->access($event, $user);
        $record = $this->attendanceDao->find((string) $event->getId());
        $type   = $access['offers'] === [] ? null : $this->activityType($event, $record);
        if (!$this->takesConfirmation($event, $type)) {
            throw new HttpException(409, 'Für diesen Termin gibt es keine Anwesenheitskontrolle');
        }
        $this->assertEditable($access);
        if ($event->getStatus() === TeamEvent::STATUS_CANCELLED) {
            throw new HttpException(409, 'Der Termin ist abgesagt');
        }
        if (!$this->hasStarted($event)) {
            throw new HttpException(409, 'Der Termin hat noch nicht stattgefunden');
        }

        $body    = $request->getBody();
        $present = $body['present'] ?? null;
        $errors  = [];
        if (!is_array($present)) {
            $errors[] = ['field' => 'present', 'message' => 'Bitte die Anwesenden angeben'];
        }
        $text     = static fn (string $key): string => is_scalar($body[$key] ?? null) ? trim((string) $body[$key]) : '';
        $duration = filter_var($text('duration'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => self::MAX_DURATION]]);
        if ($type !== null && $duration === false) {
            $errors[] = ['field' => 'duration', 'message' => 'Bitte die Dauer in Minuten erfassen'];
        }
        // Time and place exist for trainings only.
        $training = $type === 'training';
        if ($training && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $text('startTime')) !== 1) {
            $errors[] = ['field' => 'startTime', 'message' => 'Bitte die Uhrzeit erfassen'];
        }
        if ($training && ($text('location') === '' || mb_strlen($text('location')) > 150)) {
            $errors[] = ['field' => 'location', 'message' => 'Bitte den Ort erfassen (höchstens 150 Zeichen)'];
        }
        if ($errors !== []) {
            throw ValidationException::fromErrors($errors);
        }

        $lineUp  = $this->service->lineUp($event, $this->teamDay($event, $access['offers']));
        $present = array_map(static fn (mixed $id): string => strtolower((string) $id), $present);
        foreach ([...$lineUp['players'], ...$lineUp['coaches']] as $personId) {
            $status = in_array(strtolower($personId), $present, true) ? Participation::REGISTERED : Participation::CANCELLED;
            $this->service->setByTeam($event, $personId, $status, (string) $user->getPersonId());
        }
        $this->attendanceDao->save((string) $event->getId(), [
            'confirmedAt' => gmdate('Y-m-d\TH:i:s\Z'),
            'confirmedBy' => (string) $user->getPersonId(),
            'startTime'   => $training ? $text('startTime') : null,
            'duration'    => $type === null ? null : $duration,
            'location'    => $training ? $text('location') : null,
        ] + $record);

        return Response::ok($this->describe($event, $user, $access));
    }

    /**
     * Marks an event of a team as J+S training day or removes the mark: `PUT /api/events/{id}/training-day`.
     *
     * @param Request               $request    Request with `trainingDay` (bool).
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The mark.
     *
     * @throws HttpException       When not allowed, the event belongs to no course or the offer is closed.
     * @throws ValidationException When the value is missing.
     */
    public function trainingDay(Request $request, array $parameters): Response
    {
        $this->session->requireRole(self::MANAGERS);
        $event  = $this->loadEvent((string) $parameters['id']);
        $offers = $this->offersOf($event);
        if ($event->getKind() !== EventKind::EVENT || $offers === []) {
            throw new HttpException(409, 'Nur ein Anlass eines Kursteams kann ein Trainingstag sein');
        }
        $this->assertEditable(['offers' => $offers, 'canEdit' => true]);
        $value = $request->getBody()['trainingDay'] ?? null;
        if (!is_bool($value)) {
            throw new ValidationException('trainingDay', 'Bitte angeben, ob es ein Trainingstag ist');
        }
        $id = (string) $event->getId();
        $this->attendanceDao->save($id, ['trainingDay' => $value] + $this->attendanceDao->find($id));

        return Response::ok(['trainingDay' => $value]);
    }

    /**
     * Lists the attendance controls of the J+S courses: `GET /api/awk`. Coaches get their own teams, J+S
     * coordination and admin all, plus the events that could be marked as training day.
     *
     * @param Request $request Request; with `filter=all` also the confirmed ones, otherwise only the open ones.
     *
     * @return Response `events` (newest first) and `outings`.
     *
     * @throws HttpException When not allowed.
     */
    public function index(Request $request): Response
    {
        $user    = $this->requireUser();
        $manages = $user->hasAnyRole(self::MANAGERS);
        if (!$manages && !$user->hasRole(Role::COACH)) {
            throw HttpException::forbidden();
        }
        $all     = $request->getQueryParam('filter') === 'all';
        $own     = array_map('strtolower', $this->reader->coachedTeamIds((string) $user->getPersonId()));
        $events  = [];
        $outings = [];
        foreach ($this->offerDao->findAll() as $offer) {
            $closed = $offer->status === JsOffer::CLOSED;
            if ($closed && !$all) {
                continue;
            }
            foreach ($offer->teamIds as $teamId) {
                if (!$manages && !in_array(strtolower($teamId), $own, true)) {
                    continue;
                }
                $teamName = $this->groupDao->find($teamId)?->getName();
                foreach ($this->eventDao->findByTeam($teamId, $offer->startDate, $offer->endDate) as $event) {
                    if ($event->getStatus() === TeamEvent::STATUS_CANCELLED) {
                        continue;
                    }
                    $id     = (string) $event->getId();
                    $record = $this->attendanceDao->find($id);
                    $type   = $this->activityType($event, $record);
                    $row    = $event->toArray() + ['teamName' => $teamName];
                    if ($manages && !$closed && $event->getKind() === EventKind::EVENT) {
                        $outings[$id] = $row + ['trainingDay' => $record['trainingDay']];
                    }
                    if ($type === null || !$this->hasStarted($event)) {
                        continue;
                    }
                    // Confirmed before the team had an offer: the duration is still missing.
                    $confirmed = $record['confirmedAt'] !== null && $record['duration'] !== null;
                    if ($all || !$confirmed) {
                        $events[$id] = $row + ['activityType' => $type, 'confirmed' => $confirmed, 'readOnly' => $closed];
                    }
                }
            }
        }
        $newest = static fn (array $a, array $b): int => [$b['date'], $b['startTime']] <=> [$a['date'], $a['startTime']];
        usort($events, $newest);
        usort($outings, $newest);

        return Response::ok(['events' => $events, 'outings' => $outings]);
    }

    /**
     * Decides what the user may do with the participation of an event.
     *
     * @param TeamEvent $event The event.
     * @param User      $user  The account.
     *
     * @return array{offers: array<int, JsOffer>, canEdit: bool, reasons: bool} The offers that cover the event,
     *         whether the status may be changed and whether reasons are visible.
     *
     * @throws HttpException When the user may not even see it.
     */
    private function access(TeamEvent $event, User $user): array
    {
        $offers = $this->offersOf($event);
        $own    = array_map('strtolower', $this->reader->coachedTeamIds((string) $user->getPersonId()));
        $coach  = $user->hasRole(Role::COACH) && in_array(strtolower((string) $event->getTeamId()), $own, true);
        $counts = $offers !== [] && $this->activityType($event, $this->attendanceDao->find((string) $event->getId())) !== null;
        $manages = $counts && $user->hasAnyRole(self::MANAGERS);

        if ($event->getKind() === EventKind::EVENT) {
            // Events of a group are looked after by admin and Geschäftsstelle; a training day also by the coaches.
            $office = $user->hasAnyRole([Role::ADMIN, Role::OFFICE]);
            $canEdit = $manages || ($counts && $coach);
            if (!$office && !$canEdit) {
                throw HttpException::forbidden();
            }

            return ['offers' => $offers, 'canEdit' => $canEdit, 'reasons' => $office || $coach];
        }
        if (!$coach && !$manages) {
            throw HttpException::forbidden();
        }

        return ['offers' => $offers, 'canEdit' => true, 'reasons' => $coach];
    }

    /**
     * @param array{offers: array<int, JsOffer>, canEdit: bool} $access Result of {@see self::access()}.
     *
     * @throws HttpException When the status may not be changed.
     */
    private function assertEditable(array $access): void
    {
        if (!$access['canEdit']) {
            throw HttpException::forbidden();
        }
        if ($this->isClosed($access['offers'])) {
            throw new HttpException(409, 'Das J+S-Angebot ist abgeschlossen');
        }
    }

    /**
     * @param array<int, JsOffer> $offers Offers of an event.
     *
     * @return bool True when one of them is closed.
     */
    private function isClosed(array $offers): bool
    {
        return array_filter($offers, static fn (JsOffer $offer): bool => $offer->status === JsOffer::CLOSED) !== [];
    }

    /**
     * @param TeamEvent $event The event.
     *
     * @return array<int, JsOffer> Offers whose courses include the team and whose period includes the day.
     */
    private function offersOf(TeamEvent $event): array
    {
        $teamId = strtolower((string) $event->getTeamId());

        return array_values(array_filter(
            $this->offerDao->findAll(),
            static fn (JsOffer $offer): bool => in_array($teamId, array_map('strtolower', $offer->teamIds), true)
                && $event->getDate() >= $offer->startDate
                && $event->getDate() <= $offer->endDate
        ));
    }

    /**
     * @param TeamEvent            $event  The event.
     * @param array<string, mixed> $record Its J+S details.
     *
     * @return string|null `training`, `match` or `training_day`; null when J+S does not count the event.
     */
    private function activityType(TeamEvent $event, array $record): ?string
    {
        return match ($event->getKind()) {
            EventKind::TRAINING => 'training',
            EventKind::MATCH => 'match',
            EventKind::EVENT => $record['trainingDay'] ? 'training_day' : null,
        };
    }

    /**
     * Returns the day whose team is listed: for a past training, match or training day the team of that day.
     *
     * @param TeamEvent           $event  The event.
     * @param array<int, JsOffer> $offers Offers of the event.
     *
     * @return DateTimeImmutable|null The day, or null for the team of today.
     */
    private function teamDay(TeamEvent $event, array $offers): ?DateTimeImmutable
    {
        return ($offers !== [] || $event->getKind() !== EventKind::EVENT) && $this->hasStarted($event)
            ? new DateTimeImmutable((string) $event->getDate())
            : null;
    }

    /**
     * @param TeamEvent   $event The event.
     * @param string|null $type  Its J+S activity type; null without a J+S offer.
     *
     * @return bool True when its attendance is confirmed: every training and match, and a training day.
     */
    private function takesConfirmation(TeamEvent $event, ?string $type): bool
    {
        return $type !== null || $event->getKind() !== EventKind::EVENT;
    }

    /**
     * @param TeamEvent $event The event.
     *
     * @return bool True when its start is reached.
     */
    private function hasStarted(TeamEvent $event): bool
    {
        $start = $event->getStart();

        return $start !== null && $start->format('Y-m-d H:i') <= $this->service->now()->format('Y-m-d H:i');
    }

    /**
     * Builds the answer of {@see self::show()}.
     *
     * @param TeamEvent $event  The event.
     * @param User      $user   The account.
     * @param array{offers: array<int, JsOffer>, canEdit: bool, reasons: bool} $access What the user may do.
     *
     * @return array<string, mixed> The data.
     */
    private function describe(TeamEvent $event, User $user, array $access): array
    {
        // An event of a group has no coaches of its own, unless it counts as training day.
        $record = $this->attendanceDao->find((string) $event->getId());
        $type   = $access['offers'] === [] ? null : $this->activityType($event, $record);
        $day    = $this->teamDay($event, $access['offers']);
        if ($day === null && $event->getKind() === EventKind::EVENT && $type !== null) {
            $day = new DateTimeImmutable('today');
        }
        $lineUp = $this->service->lineUp($event, $day);

        [$players, $counts] = $this->answerList($this->service->answersFor($event, $lineUp['players']), $access['reasons']);
        [$coaches, $coachCounts] = $this->answerList($this->service->answersFor($event, $lineUp['coaches']), $access['reasons']);

        $closed    = $this->isClosed($access['offers']);
        $cancelled = $event->getStatus() === TeamEvent::STATUS_CANCELLED;
        // A J+S control without a duration is not complete, see index().
        $confirmed = $type === null || $record['duration'] !== null ? $record['confirmedAt'] : null;

        return [
            'event'       => $event->toArray(),
            'players'     => $players,
            'counts'      => $counts,
            'coaches'     => $coaches,
            'coachCounts' => $coachCounts,
            'canEdit'     => $access['canEdit'] && !$closed && !$cancelled,
            'attendance'  => !$this->takesConfirmation($event, $type) || $cancelled ? null : [
                'started'     => $this->hasStarted($event),
                'confirmedAt' => $confirmed,
                'confirmedBy' => $confirmed === null || $record['confirmedBy'] === null
                    ? null
                    : $this->personDao->find($record['confirmedBy'])?->getDisplayName(),
            ],
            'awk'         => $type === null || $cancelled ? null : [
                'activityType' => $type,
                // Proposal: what the event says, until the attendance is confirmed.
                'startTime'    => $record['startTime'] ?? $event->getStartTime(),
                'duration'     => $record['duration'] ?? $this->minutes($event),
                'location'     => $record['location'] ?? $event->getLocation(),
            ],
        ];
    }

    /**
     * @param TeamEvent $event The event.
     *
     * @return int|null Minutes between start and end.
     */
    private function minutes(TeamEvent $event): ?int
    {
        $start = strtotime('1970-01-01 ' . $event->getStartTime() . ' UTC');
        $end   = strtotime('1970-01-01 ' . $event->getEndTime() . ' UTC');

        return $start === false || $end === false || $end <= $start ? null : intdiv($end - $start, 60);
    }

    /**
     * Describes answers with the names of the persons, ordered by name.
     *
     * @param array<int, array{personId: string, answer: Participation|null}> $rows        The answers.
     * @param bool                                                            $withReasons Whether reasons are shown.
     *
     * @return array{array<int, array<string, mixed>>, array<string, int>} The persons and the numbers by status.
     */
    private function answerList(array $rows, bool $withReasons): array
    {
        $persons = [];
        $counts  = [Participation::REGISTERED => 0, Participation::CANCELLED => 0, Participation::OPEN => 0];
        foreach ($rows as $row) {
            $person = $this->personDao->find($row['personId']);
            $answer = $row['answer'];
            $status = $answer?->status ?? Participation::OPEN;
            ++$counts[$status];
            // Set when somebody else answered for the person: a guardian or the coach.
            $other = $answer?->changedBy !== null && strtolower($answer->changedBy) !== strtolower($answer->personId)
                ? $answer->changedBy
                : null;
            $persons[] = [
                'personId'           => $row['personId'],
                'displayName'        => $person?->getDisplayName() ?? $row['personId'],
                'status'             => $status,
                'answeredBy'         => $other === null ? null : $this->personDao->find($other)?->getDisplayName(),
                'answeredByGuardian' => $other !== null && $this->guardianship->mayActFor($other, $row['personId']),
            ] + ($answer?->toArray($withReasons) ?? []);
        }
        usort($persons, static fn (array $a, array $b): int => strcmp($a['displayName'], $b['displayName']));

        return [$persons, $counts];
    }

    /**
     * @return User The logged-in account with one of the roles that may see participations.
     */
    private function requireUser(): User
    {
        return $this->session->requireRole([Role::COACH, Role::ADMIN, Role::OFFICE, Role::JS_COORDINATOR]);
    }

    /**
     * @param string $id Id of the event.
     *
     * @return TeamEvent The event.
     *
     * @throws HttpException When it does not exist.
     */
    private function loadEvent(string $id): TeamEvent
    {
        return $this->eventDao->find($id) ?? throw HttpException::notFound('Termin nicht gefunden');
    }
}
