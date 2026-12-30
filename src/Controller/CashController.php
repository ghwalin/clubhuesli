<?php

declare(strict_types=1);

namespace Clubhuesli\Controller;

use Clubhuesli\Dao\GroupDao;
use Clubhuesli\Http\HttpException;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\Group;
use Clubhuesli\Model\GroupType;
use Clubhuesli\Model\Role;
use Clubhuesli\Service\MembershipReader;
use Clubhuesli\Service\CashService;

/**
 * REST endpoints of the team cash. Every change needs the role of the treasurer of the team, assigning that role
 * needs a coach of the team. Admin and office have no special rights.
 */
final class CashController
{
    public function __construct(
        private readonly CashService $service,
        private readonly GroupDao $groupDao,
        private readonly Session $session,
        private readonly MembershipReader $reader,
    ) {
    }

    /** `GET /api/me/cash`: the teams whose cash the person may open. */
    public function teams(): Response
    {
        $teams = [];
        $allTeams = $this->coachesAll() ? $this->reader->teamIdsCoachedBy($this->session->requireUser()) : [];
        foreach ($this->service->teamIdsFor($this->personId(), $allTeams) as $id) {
            $group = $this->groupDao->find($id);
            if ($group?->getGroupType() === GroupType::TEAM) {
                $teams[] = ['id' => $id, 'name' => $group->getName()];
            }
        }
        usort($teams, static fn (array $a, array $b): int => strcoll((string) $a['name'], (string) $b['name']));

        return Response::ok(['teams' => $teams]);
    }

    /** `GET /api/teams/{id}/cash`: the cash as far as the person may see it. */
    public function show(array $parameters): Response
    {
        $team     = $this->team($parameters['id']);
        $personId = $this->personId();
        $access   = $this->service->accessOf((string) $team->getId(), $personId, $this->coachesAll());
        if (!$access['member'] && $access['subjects'] === []) {
            throw HttpException::forbidden();
        }

        return Response::ok(['team' => ['id' => $team->getId(), 'name' => $team->getName()]]
            + $this->service->overview((string) $team->getId(), $personId, $this->coachesAll()));
    }

    /** `PUT|DELETE /api/teams/{id}/cash/treasurers/{personId}` (coaches of the team). */
    public function treasurer(array $parameters, bool $treasurer): Response
    {
        $teamId = (string) $this->team($parameters['id'])->getId();
        if (!$this->service->accessOf($teamId, $this->personId(), $this->coachesAll())['coach']) {
            throw HttpException::forbidden();
        }
        $this->service->setTreasurer($teamId, strtolower($parameters['personId']), $treasurer);

        return Response::noContent();
    }

    /** `PUT /api/teams/{id}/cash/settings`. */
    public function settings(Request $request, array $parameters): Response
    {
        $this->service->savePaymentInfo((string) $this->managedTeam($parameters)->getId(), $request->getBody());

        return Response::noContent();
    }

    /** `POST /api/teams/{id}/cash/fine-types` and `PUT …/fine-types/{typeId}`. */
    public function fineType(Request $request, array $parameters): Response
    {
        $teamId = (string) $this->managedTeam($parameters)->getId();
        if (!$this->service->saveFineType($teamId, $parameters['typeId'] ?? null, $request->getBody())) {
            throw HttpException::notFound('Strafe nicht gefunden');
        }

        return Response::noContent();
    }

    /** `POST /api/teams/{id}/cash/fines`. */
    public function fine(Request $request, array $parameters): Response
    {
        $team = $this->managedTeam($parameters);
        $this->service->fine((string) $team->getId(), (string) $team->getName(), $this->personId(), $request->getBody());

        return Response::noContent();
    }

    /** `POST /api/teams/{id}/cash/payments`. */
    public function payment(Request $request, array $parameters): Response
    {
        $this->service->pay((string) $this->managedTeam($parameters)->getId(), $this->personId(), $request->getBody());

        return Response::noContent();
    }

    /** `POST /api/teams/{id}/cash/expenses`. */
    public function expense(Request $request, array $parameters): Response
    {
        $this->service->spend((string) $this->managedTeam($parameters)->getId(), $this->personId(), $request->getBody());

        return Response::noContent();
    }

    /** `POST /api/teams/{id}/cash/{fines|payments|expenses}/{entryId}/cancel`. */
    public function cancel(Request $request, array $parameters, string $kind): Response
    {
        $team = $this->managedTeam($parameters);
        $done = $this->service->cancel(
            (string) $team->getId(),
            (string) $team->getName(),
            $kind,
            strtolower($parameters['entryId']),
            $this->personId(),
            $request->getBody()
        );
        if (!$done) {
            throw HttpException::notFound('Eintrag nicht gefunden');
        }

        return Response::noContent();
    }

    /** `POST /api/teams/{id}/cash/reminders`. */
    public function remind(Request $request, array $parameters): Response
    {
        $team = $this->managedTeam($parameters);

        return Response::ok($this->service->remind((string) $team->getId(), (string) $team->getName(), $request->getBody()));
    }

    /** `POST /api/teams/{id}/cash/takeover`. */
    public function takeOver(Request $request, array $parameters): Response
    {
        $this->service->takeOver((string) $this->managedTeam($parameters)->getId(), $this->personId(), $request->getBody());

        return Response::noContent();
    }

    private function managedTeam(array $parameters): Group
    {
        $team = $this->team($parameters['id']);
        if (!$this->service->accessOf((string) $team->getId(), $this->personId())['treasurer']) {
            throw HttpException::forbidden();
        }

        return $team;
    }

    private function team(string $id): Group
    {
        $group = $this->groupDao->find(strtolower($id));
        if ($group === null || $group->getGroupType() !== GroupType::TEAM) {
            throw HttpException::notFound('Team nicht gefunden');
        }

        return $group;
    }

    /** @return bool True for a sports manager, who has the rights of a coach for every team. */
    private function coachesAll(): bool
    {
        return $this->session->requireUser()->hasRole(Role::SPORTS_MANAGER);
    }

    private function personId(): string
    {
        return strtolower((string) $this->session->requireUser()->getPersonId());
    }
}
