<?php

declare(strict_types=1);

namespace Clubhuesli\Controller;

use Clubhuesli\Dao\HelperEventDao;
use Clubhuesli\Dao\HelperQuotaDao;
use Clubhuesli\Dao\MembershipDao;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Dao\SeasonDao;
use Clubhuesli\Http\HttpException;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\HelperAssignmentStatus;
use Clubhuesli\Model\MembershipRole;
use Clubhuesli\Model\Role;
use Clubhuesli\Model\User;
use Clubhuesli\Service\HelperQuotaService;
use Clubhuesli\Service\HelperSignupService;
use Clubhuesli\Service\MembershipReader;
use Clubhuesli\Validation\ValidationException;

/**
 * REST endpoints for the mandatory assignments: the number per team, the override per player, the stand of the players
 * and the final status of an assignment (done, no-show).
 */
final class HelperQuotaController
{
    /**
     * @param HelperQuotaDao      $quotas      Numbers and overrides.
     * @param HelperQuotaService  $service     The calculation of the stand.
     * @param HelperSignupService $signup      Times of the assignments.
     * @param HelperEventDao      $events      Helper events.
     * @param SeasonDao           $seasonDao   Seasons.
     * @param MembershipDao       $memberships Memberships.
     * @param PersonDao           $personDao   Persons.
     * @param MembershipReader    $reader      Current memberships.
     * @param Session             $session     Session of the current request.
     */
    public function __construct(
        private readonly HelperQuotaDao $quotas,
        private readonly HelperQuotaService $service,
        private readonly HelperSignupService $signup,
        private readonly HelperEventDao $events,
        private readonly SeasonDao $seasonDao,
        private readonly MembershipDao $memberships,
        private readonly PersonDao $personDao,
        private readonly MembershipReader $reader,
        private readonly Session $session,
    ) {
    }

    /**
     * Lists the active teams with their number: `GET /api/helper/quotas?seasonId=` (managers only).
     *
     * @param Request $request The request; `seasonId` defaults to the current season.
     *
     * @return Response The season and its teams.
     */
    public function index(Request $request): Response
    {
        $this->requireManager();
        $season = $this->season($request->getQueryParam('seasonId'));

        return Response::ok([
            'seasonId' => $season,
            'seasons'  => array_map(static fn ($item): array => $item->toArray(), $this->seasonDao->findAll()),
            'teams'    => $this->service->teams($season),
        ]);
    }

    /**
     * Sets the number of a team: `PUT /api/helper/quotas/{seasonId}/{groupId}` (managers only).
     *
     * An existing value of the same season and team is changed.
     *
     * @param Request               $request    Request with `requiredAssignments`.
     * @param array<string, string> $parameters Route parameters `seasonId` and `groupId`.
     *
     * @return Response The teams of the season.
     */
    public function setTeam(Request $request, array $parameters): Response
    {
        $this->requireManager();
        $season = $this->season($parameters['seasonId']);
        $teams  = array_column($this->service->teams($season), null, 'groupId');
        if (!isset($teams[strtolower($parameters['groupId'])])) {
            throw new ValidationException('groupId', 'Bitte ein aktives Team wählen');
        }
        $this->quotas->saveQuota($season, strtolower($parameters['groupId']), $this->count($request->getBody()));

        return Response::ok(['seasonId' => $season, 'teams' => $this->service->teams($season)]);
    }

    /**
     * Overrides the number of a player: `PUT /api/helper/quotas/{seasonId}/players/{personId}` (managers only).
     *
     * @param Request               $request    Request with `requiredAssignments` (0 = exempt) and `reason`.
     * @param array<string, string> $parameters Route parameters `seasonId` and `personId`.
     *
     * @return Response The override.
     */
    public function setOverride(Request $request, array $parameters): Response
    {
        $this->requireManager();
        $season = $this->season($parameters['seasonId']);
        $person = strtolower($parameters['personId']);
        if (!$this->isPlayer($season, $person)) {
            throw new ValidationException('personId', 'Bitte eine Spielerin oder einen Spieler dieser Saison wählen');
        }
        $body   = $request->getBody();
        $reason = is_scalar($body['reason'] ?? null) ? trim((string) $body['reason']) : '';
        if (mb_strlen($reason) > 200) {
            throw new ValidationException('reason', 'Der Grund darf höchstens 200 Zeichen lang sein');
        }
        $required = $this->count($body);
        $this->quotas->saveOverride($season, $person, $required, $reason === '' ? null : $reason);

        return Response::ok(['override' => ['personId' => $person, 'required' => $required, 'reason' => $reason === '' ? null : $reason]]);
    }

    /**
     * Removes the override of a player: `DELETE /api/helper/quotas/{seasonId}/players/{personId}` (managers only).
     *
     * @param Request               $request    The request.
     * @param array<string, string> $parameters Route parameters `seasonId` and `personId`.
     *
     * @return Response Empty answer.
     */
    public function removeOverride(Request $request, array $parameters): Response
    {
        $this->requireManager();
        if (!$this->quotas->deleteOverride($this->season($parameters['seasonId']), strtolower($parameters['personId']))) {
            throw HttpException::notFound('Es ist keine Überschreibung erfasst');
        }

        return Response::noContent();
    }

    /**
     * Shows the stand of the players of a season: `GET /api/helper/quotas/{seasonId}/status`.
     *
     * The helper coordinator and the admin see all players, a coach the players of the own teams.
     *
     * @param Request               $request    The request.
     * @param array<string, string> $parameters Route parameters with `seasonId`.
     *
     * @return Response The players with duty, done, planned and open, and the assignments without credit.
     */
    public function status(Request $request, array $parameters): Response
    {
        $user   = $this->session->requireRole([Role::ADMIN, Role::HELPER_COORDINATOR, Role::COACH]);
        $season = $this->season($parameters['seasonId']);
        $teams  = $user->hasAnyRole([Role::ADMIN, Role::HELPER_COORDINATOR]) ? null : $this->reader->coachedTeamIds((string) $user->getPersonId());

        return Response::ok(['seasonId' => $season] + $this->service->standOf($season, $this->signup->now(), $teams));
    }

    /**
     * Shows the own stand and the stand of the own children: `GET /api/helper/my-status`.
     *
     * @param Request $request The request.
     *
     * @return Response The players the account may see, for the current season.
     */
    public function mine(Request $request): Response
    {
        $user   = $this->session->requireUser();
        $season = $this->reader->currentSeason()?->getId();
        if ($season === null) {
            return Response::ok(['players' => []]);
        }
        $ids = [strtolower((string) $user->getPersonId())];
        foreach ($this->personDao->findChildrenOf((string) $user->getPersonId()) as $child) {
            $ids[] = strtolower($child['id']);
        }
        $rows = array_values(array_filter(
            $this->service->standOf($season, $this->signup->now())['players'],
            static fn (array $row): bool => in_array($row['personId'], $ids, true)
        ));

        return Response::ok(['seasonId' => $season, 'players' => $rows]);
    }

    /**
     * Sets an assignment to done or no-show (or back to registered): `PUT /api/helper/assignments/{id}/status`.
     *
     * Only for managers, only once the assignment is over; every change is logged.
     *
     * @param Request               $request    Request with `status`.
     * @param array<string, string> $parameters Route parameters with `id`.
     *
     * @return Response The assignment.
     */
    public function setStatus(Request $request, array $parameters): Response
    {
        $user  = $this->requireManager();
        $event = $this->events->findByAssignment($parameters['id']);
        $shift = $event?->shiftOf(strtolower($parameters['id']));
        if ($event === null || $shift === null) {
            throw HttpException::notFound('Einsatz nicht gefunden');
        }
        foreach ($shift->getAssignments() as $assignment) {
            if ($assignment->getId() !== strtolower($parameters['id'])) {
                continue;
            }
            $wanted = HelperAssignmentStatus::tryFrom((string) ($request->getBody()['status'] ?? ''));
            if ($wanted === null || $wanted === HelperAssignmentStatus::OPEN) {
                throw new ValidationException('status', 'Erlaubt sind «angemeldet», «geleistet» und «nicht_erschienen»');
            }
            if (!$assignment->hasHelper()) {
                throw new HttpException(409, 'Der Einsatz ist nicht besetzt');
            }
            if ($wanted !== HelperAssignmentStatus::REGISTERED && $this->signup->shiftEnd($event, $shift) > $this->signup->now()) {
                throw new HttpException(409, 'Der Einsatz hat noch nicht stattgefunden');
            }
            $this->events->logChange((string) $assignment->getId(), 'status', $assignment->getStatus()->value, $wanted->value, $user->getPersonId());
            $assignment->setStatus($wanted);
            $this->events->save($event);

            return Response::ok(['assignment' => $assignment->toArray()]);
        }
        throw HttpException::notFound('Einsatz nicht gefunden');
    }

    /**
     * Reads a whole number >= 0.
     *
     * @param array<string, mixed> $body Request data.
     *
     * @return int The number.
     *
     * @throws ValidationException When missing, negative or not a whole number.
     */
    private function count(array $body): int
    {
        $value = $body['requiredAssignments'] ?? null;
        if (is_string($value) && preg_match('/^\d+$/', $value) === 1) {
            $value = (int) $value;
        }
        if (!is_int($value) || $value < 0 || $value > 1000) {
            throw new ValidationException('requiredAssignments', 'Die Anzahl muss eine ganze Zahl ≥ 0 sein');
        }

        return $value;
    }

    /**
     * Resolves a season id; without one the current season is used.
     *
     * @param string|null $value Raw id.
     *
     * @return int The id.
     *
     * @throws HttpException When the season does not exist.
     */
    private function season(?string $value): int
    {
        $id = $value !== null && ctype_digit($value) ? (int) $value : $this->reader->currentSeason()?->getId();
        if ($id === null || $this->seasonDao->find($id) === null) {
            throw HttpException::notFound('Saison nicht gefunden');
        }

        return $id;
    }

    /**
     * Tells whether a person plays in a team in a season.
     *
     * @param int    $season   Id of the season.
     * @param string $personId Id of the person.
     *
     * @return bool True for a player.
     */
    private function isPlayer(int $season, string $personId): bool
    {
        foreach ($this->memberships->findByPerson($personId) as $membership) {
            if ($membership->getSeasonId() === $season && $membership->getRole() === MembershipRole::PLAYER) {
                return true;
            }
        }

        return false;
    }

    /**
     * Requires the helper coordinator or the admin.
     *
     * @return User The account.
     */
    private function requireManager(): User
    {
        return $this->session->requireRole([Role::ADMIN, Role::HELPER_COORDINATOR]);
    }
}
