<?php

declare(strict_types=1);

namespace Clubhuesli\Controller;

use Clubhuesli\Dao\HelperEventDao;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Dao\SeasonDao;
use Clubhuesli\Http\HttpException;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\HelperAssignment;
use Clubhuesli\Model\HelperEvent;
use Clubhuesli\Model\HelperEventStatus;
use Clubhuesli\Model\HelperShift;
use Clubhuesli\Model\NaturalPerson;
use Clubhuesli\Model\Role;
use Clubhuesli\Model\User;
use Clubhuesli\Service\HelperSignupService;
use Clubhuesli\Validation\ValidationException;
use Clubhuesli\Validation\Validator;
use DateTimeImmutable;

/**
 * REST endpoints for helpers: see open assignments, register, change the credit, withdraw and list the own assignments.
 * Every logged-in person may do this for themselves (basic access); the helper coordinator and the admin may also act
 * for other persons.
 */
final class HelperSignupController
{
    /**
     * @param HelperEventDao      $events    Data access for helper events.
     * @param PersonDao           $personDao Data access for persons.
     * @param SeasonDao           $seasonDao Data access for seasons.
     * @param HelperSignupService $service   The rules of the registration.
     * @param Session             $session   Session of the current request.
     */
    public function __construct(
        private readonly HelperEventDao $events,
        private readonly PersonDao $personDao,
        private readonly SeasonDao $seasonDao,
        private readonly HelperSignupService $service,
        private readonly Session $session,
    ) {
    }

    /**
     * Lists the events that still have assignments to take: `GET /api/helper/available`.
     *
     * No names of other helpers are shown; an assignment is open, taken or the own one.
     *
     * @param Request $request The request.
     *
     * @return Response The upcoming events with their shifts and assignments.
     */
    public function available(Request $request): Response
    {
        $user = $this->session->requireUser();
        $now  = $this->service->now();
        $list = [];
        foreach ($this->events->findAll($now->format('Y-m-d')) as $event) {
            if ($event->getStatus() === HelperEventStatus::CANCELLED) {
                continue;
            }
            $shifts = [];
            foreach ($event->getShifts() as $shift) {
                if ($this->service->shiftEnd($event, $shift) < $now) {
                    continue;
                }
                $assignments = [];
                foreach ($shift->getAssignments() as $assignment) {
                    $assignments[] = $this->describe($event, $assignment, $user);
                }
                $shifts[] = [
                    'number' => $shift->getNumber(), 'startTime' => $shift->getStartTime(), 'endTime' => $shift->getEndTime(),
                    'assignments' => $assignments,
                ];
            }
            if ($shifts !== []) {
                $list[] = $event->toArray() + ['shifts' => $shifts];
            }
        }

        return Response::ok(['events' => $list]);
    }

    /**
     * Lists the own assignments: `GET /api/helper/my-assignments`.
     *
     * @param Request $request The request.
     *
     * @return Response The assignments of the logged-in person.
     */
    public function mine(Request $request): Response
    {
        $user = $this->session->requireUser();
        $now  = $this->service->now();
        $rows = [];
        foreach ($this->events->findAssignmentsOfHelper((string) $user->getPersonId()) as $row) {
            $event = $row['event'];
            $shift = $event->shiftOf((string) $row['assignment']->getId());
            if ($shift === null) {
                continue;
            }
            $until  = $this->service->withdrawUntil($event, $shift);
            $rows[] = $row['assignment']->toArray() + [
                'eventId'       => $event->getId(),
                'eventLabel'    => $event->getLabel(),
                'eventStatus'   => $event->getStatus()->value,
                'location'      => $event->getLocation(),
                'creditedName'  => $this->service->nameOf($row['assignment']->getCreditedPersonId()),
                'canWithdraw'   => $event->getStatus() !== HelperEventStatus::CANCELLED && $until > $now,
                'withdrawUntil' => $until->format('Y-m-d H:i'),
            ];
        }

        return Response::ok(['assignments' => $rows]);
    }

    /**
     * Tells what a registration needs: `GET /api/helper/assignments/{id}/signup-check`.
     *
     * @param Request               $request    Request; managers may pass `helperId`.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The group block, the age warning, the overlap and the players for the credit.
     */
    public function check(Request $request, array $parameters): Response
    {
        $user                       = $this->session->requireUser();
        [$event, $shift, $assignment] = $this->load($parameters['id']);
        $helperId                   = $this->helperFor($user, ['helperId' => $request->getQueryParam('helperId')]);
        $block                      = $this->service->groupBlock($event, $assignment, $helperId);
        $reason                     = $this->openingProblem($event, $shift, $assignment, $user);

        return Response::ok([
            'canSignUp'      => $reason === null && $block === null,
            'reason'         => $reason ?? $block,
            'groupBlock'     => $block,
            'age'            => $this->service->ageWarning($event, $assignment, $helperId),
            'overlap'        => $this->service->overlaps($assignment, $helperId, $this->events),
            'hasRequirement' => $assignment->getMinimumAge() !== null || $assignment->getGroupIds() !== [],
            'players'        => $this->service->players($event),
            'ownPlayerId'    => $this->service->isPlayer($event, $helperId) ? $helperId : null,
        ]);
    }

    /**
     * Registers for an assignment: `POST /api/helper/assignments/{id}/signup`.
     *
     * @param Request               $request    Request with creditedPersonId, substituteName, substitutePhone, ageConfirmed,
     *                                          substituteConfirmed, confirmOverlap, remark and (managers only) helperId.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The assignment.
     *
     * @throws HttpException       When the assignment cannot be taken.
     * @throws ValidationException When a value is invalid or a confirmation is missing.
     */
    public function signup(Request $request, array $parameters): Response
    {
        $user                       = $this->session->requireUser();
        [$event, $shift, $assignment] = $this->load($parameters['id']);
        $body                       = $request->getBody();
        $helperId                   = $this->helperFor($user, $body);

        $problem = $this->openingProblem($event, $shift, $assignment, $user);
        if ($problem !== null) {
            throw new HttpException(409, $problem);
        }
        $block = $this->service->groupBlock($event, $assignment, $helperId);
        if ($block !== null) {
            throw HttpException::forbidden($block);
        }

        $errors = [];
        $text   = static fn (string $key): ?string => is_scalar($body[$key] ?? null) ? trim((string) $body[$key]) : null;
        $flag   = static fn (string $key): bool => ($body[$key] ?? false) === true;
        $age    = $this->service->ageWarning($event, $assignment, $helperId);
        $name   = $text('substituteName');
        $name   = $name === '' ? null : $name;
        if ($age !== null) {
            if (!$flag('ageConfirmed')) {
                $errors[] = ['field' => 'ageConfirmed', 'message' => $age['text']];
            }
            if ($name === null) {
                $errors[] = ['field' => 'substituteName', 'message' => 'Bitte den Namen der Person erfassen, die den Einsatz übernimmt'];
            }
        }
        if ($name !== null && mb_strlen($name) > 100) {
            $errors[] = ['field' => 'substituteName', 'message' => 'Der Name der Vertretung darf höchstens 100 Zeichen lang sein'];
        }
        $needsConfirmation = $assignment->getMinimumAge() !== null || $assignment->getGroupIds() !== [];
        if ($name !== null && $needsConfirmation && !$flag('substituteConfirmed')) {
            $errors[] = ['field' => 'substituteConfirmed', 'message' => 'Bitte bestätigen: Meine Vertretung erfüllt diese Voraussetzungen'];
        }
        $phone = null;
        try {
            $phone = Validator::optionalPhone($text('substitutePhone'), 'substitutePhone');
        } catch (ValidationException $exception) {
            array_push($errors, ...$exception->getErrors());
        }
        $credit = $text('creditedPersonId');
        $credit = $credit === '' ? null : $credit;
        if ($credit !== null && !$this->service->isPlayer($event, $credit)) {
            $errors[] = ['field' => 'creditedPersonId', 'message' => 'Bitte eine Spielerin dieser Saison wählen'];
        }
        $remark = $text('remark');
        $remark = $remark === '' ? null : $remark;
        if ($remark !== null && mb_strlen($remark) > 500) {
            $errors[] = ['field' => 'remark', 'message' => 'Die Bemerkung darf höchstens 500 Zeichen lang sein'];
        }
        if ($this->service->overlaps($assignment, $helperId, $this->events) && !$flag('confirmOverlap')) {
            $errors[] = ['field' => 'confirmOverlap', 'message' => 'Du bist zu dieser Zeit bereits für einen anderen Einsatz angemeldet'];
        }
        if ($errors !== []) {
            throw ValidationException::fromErrors($errors);
        }

        $taken = $this->events->register((string) $assignment->getId(), [
            'helperId'            => $helperId,
            'creditedPersonId'    => $credit,
            'substituteName'      => $name,
            'substitutePhone'     => $name === null ? null : $phone,
            'ageConfirmed'        => $age !== null,
            'substituteConfirmed' => $name !== null && $needsConfirmation,
            'remark'              => $remark,
            'signedUpAt'          => gmdate('Y-m-d H:i:s'),
        ]);
        if (!$taken) {
            throw new HttpException(409, 'Dieser Einsatz ist bereits besetzt');
        }
        [, , $stored] = $this->load((string) $assignment->getId());

        return Response::created(['assignment' => $stored->toArray()]);
    }

    /**
     * Changes the remark or the credit of a registration: `PUT /api/helper/assignments/{id}/signup`.
     *
     * The helper may change the credit until the event starts; afterwards only the helper coordinator can, and every such
     * change is logged.
     *
     * @param Request               $request    Request with `creditedPersonId` and/or `remark`.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The assignment with `warnings`.
     *
     * @throws HttpException       When the registration belongs to somebody else or the time has passed.
     * @throws ValidationException When a value is invalid.
     */
    public function update(Request $request, array $parameters): Response
    {
        $user                       = $this->session->requireUser();
        [$event, , $assignment]     = $this->load($parameters['id']);
        $this->requireOwnerOrManager($user, $assignment);
        $body     = $request->getBody();
        $manager  = $this->isManager($user);
        $warnings = [];

        if (array_key_exists('creditedPersonId', $body)) {
            $credit = is_string($body['creditedPersonId']) && trim($body['creditedPersonId']) !== '' ? strtolower(trim($body['creditedPersonId'])) : null;
            if ($credit !== $assignment->getCreditedPersonId()) {
                $started = $this->service->eventStart($event) <= $this->service->now();
                if ($started && !$manager) {
                    throw HttpException::forbidden('Nach dem Anlass kann nur die Helferkoordinatorin die Gutschrift ändern');
                }
                if ($credit !== null && !$this->service->isPlayer($event, $credit)) {
                    throw new ValidationException('creditedPersonId', 'Bitte eine Spielerin dieser Saison wählen');
                }
                if ($started) {
                    $this->events->logChange(
                        (string) $assignment->getId(),
                        'gutschrift',
                        $assignment->getCreditedPersonId(),
                        $credit,
                        $user->getPersonId()
                    );
                    $season = $event->getSeasonId() === null ? null : $this->seasonDao->find($event->getSeasonId());
                    if ($season !== null && $season->getEndDate() !== null && $season->getEndDate() < new DateTimeImmutable('today')) {
                        $warnings[] = 'Die Saison ist abgeschlossen; die Bilanz der Vorsaison ist betroffen';
                    }
                }
                $assignment->setCreditedPersonId($credit);
            }
        }
        if (array_key_exists('remark', $body)) {
            $assignment->setRemark(is_scalar($body['remark']) ? (string) $body['remark'] : null);
        }
        $this->events->save($event);

        return Response::ok(['assignment' => $assignment->toArray(), 'warnings' => $warnings]);
    }

    /**
     * Withdraws a registration: `DELETE /api/helper/assignments/{id}/signup`.
     *
     * A helper may withdraw until 10 days before the shift starts; the helper coordinator any time.
     *
     * @param Request               $request    The request.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The open assignment.
     *
     * @throws HttpException When the registration belongs to somebody else or the withdrawal is too late.
     */
    public function withdraw(Request $request, array $parameters): Response
    {
        $user                       = $this->session->requireUser();
        [$event, $shift, $assignment] = $this->load($parameters['id']);
        $this->requireOwnerOrManager($user, $assignment);
        if (!$this->isManager($user) && $this->service->withdrawUntil($event, $shift) <= $this->service->now()) {
            throw new HttpException(
                409,
                'Die Anmeldung lässt sich nur bis ' . HelperSignupService::WITHDRAW_DAYS
                . ' Tage vor Schichtbeginn selbst zurückziehen. Bitte die Helferkoordinatorin kontaktieren'
            );
        }
        if ($this->isManager($user) && $this->service->eventStart($event) <= $this->service->now()) {
            $this->events->logChange((string) $assignment->getId(), 'helfer', $assignment->getHelperId(), null, $user->getPersonId());
        }
        $assignment->release();
        $this->events->save($event);

        return Response::ok(['assignment' => $assignment->toArray()]);
    }

    /**
     * Describes an assignment for the list of open assignments without naming the helper.
     *
     * @param HelperEvent      $event      The event.
     * @param HelperAssignment $assignment The assignment.
     * @param User             $user       The logged-in account.
     *
     * @return array<string, mixed> The description.
     */
    private function describe(HelperEvent $event, HelperAssignment $assignment, User $user): array
    {
        $personId = (string) $user->getPersonId();
        $own      = $assignment->getHelperId() === strtolower($personId);
        $block    = $assignment->hasHelper() ? null : $this->service->groupBlock($event, $assignment, $personId);

        return [
            'id'          => $assignment->getId(),
            'label'       => $assignment->getLabel(),
            'startAt'     => $assignment->getStartAt(),
            'endAt'       => $assignment->getEndAt(),
            'description' => $assignment->getDescription(),
            'infoUrl'     => $assignment->getInfoUrl(),
            'minimumAge'  => $assignment->getMinimumAge(),
            'state'       => $own ? 'meiner' : ($assignment->hasHelper() ? 'besetzt' : 'offen'),
            'eligible'    => $block === null,
            'blockReason' => $block,
        ];
    }

    /**
     * Returns the problem that keeps an assignment from being taken, if any.
     *
     * @param HelperEvent      $event      The event.
     * @param HelperShift      $shift      The shift.
     * @param HelperAssignment $assignment The assignment.
     * @param User             $user       The logged-in account.
     *
     * @return string|null The message, or null when the assignment is open for the registration.
     */
    private function openingProblem(HelperEvent $event, HelperShift $shift, HelperAssignment $assignment, User $user): ?string
    {
        if ($event->getStatus() === HelperEventStatus::CANCELLED) {
            return 'Der Anlass wurde abgesagt; Anmeldungen sind nicht mehr möglich';
        }
        if (!$this->isManager($user) && $this->service->shiftEnd($event, $shift) < $this->service->now()) {
            return 'Die Schicht ist bereits zu Ende; Anmeldungen trägt nur noch die Helferkoordinatorin nach';
        }
        if ($assignment->hasHelper()) {
            return 'Dieser Einsatz ist bereits besetzt';
        }

        return null;
    }

    /**
     * Returns the person who registers: the logged-in one, or for a manager the one named in `helperId`.
     *
     * @param User                 $user The logged-in account.
     * @param array<string, mixed> $body Request data.
     *
     * @return string The person id.
     *
     * @throws HttpException When a person is named that does not exist or is no natural person.
     */
    private function helperFor(User $user, array $body): string
    {
        $named = is_string($body['helperId'] ?? null) ? trim($body['helperId']) : '';
        if ($named !== '' && $this->isManager($user)) {
            if (!$this->personDao->find($named) instanceof NaturalPerson) {
                throw HttpException::notFound('Person nicht gefunden');
            }

            return strtolower($named);
        }

        return strtolower((string) $user->getPersonId());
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

    /**
     * Requires the helper of the assignment or a manager.
     *
     * @param User             $user       The account.
     * @param HelperAssignment $assignment The assignment.
     *
     * @throws HttpException When the assignment belongs to somebody else.
     */
    private function requireOwnerOrManager(User $user, HelperAssignment $assignment): void
    {
        $own = $assignment->getHelperId() !== null && $assignment->getHelperId() === strtolower((string) $user->getPersonId());
        if (!$own && !$this->isManager($user)) {
            throw HttpException::forbidden();
        }
    }

    /**
     * Loads an assignment with its event and shift.
     *
     * @param string $assignmentId Id of the assignment.
     *
     * @return array{0: HelperEvent, 1: HelperShift, 2: HelperAssignment} Event, shift and assignment.
     *
     * @throws HttpException When the assignment does not exist.
     */
    private function load(string $assignmentId): array
    {
        $event = $this->events->findByAssignment($assignmentId);
        $shift = $event?->shiftOf(strtolower($assignmentId));
        foreach ($shift?->getAssignments() ?? [] as $assignment) {
            if ($assignment->getId() === strtolower($assignmentId)) {
                return [$event, $shift, $assignment];
            }
        }
        throw HttpException::notFound('Einsatz nicht gefunden');
    }
}
