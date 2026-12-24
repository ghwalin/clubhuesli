<?php

declare(strict_types=1);

namespace Clubhuesli\Controller;

use Clubhuesli\Dao\GroupDao;
use Clubhuesli\Dao\MembershipDao;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Dao\SeasonDao;
use Clubhuesli\Http\HttpException;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\Group;
use Clubhuesli\Model\Membership;
use Clubhuesli\Model\MembershipRole;
use Clubhuesli\Model\Role;
use Clubhuesli\Model\Season;
use Clubhuesli\Service\MembershipReader;
use Clubhuesli\Validation\ValidationException;

/**
 * REST endpoints of the change of season (story «Saisonwechsel durchführen»). Listed are the memberships of the old
 * season without an exit date whose person, group and role are not yet assigned in the new season. Each one is taken
 * over, moved to another group or ended. Admin and office only.
 */
final class SeasonChangeController
{
    public function __construct(
        private readonly GroupDao $groupDao,
        private readonly SeasonDao $seasonDao,
        private readonly MembershipDao $membershipDao,
        private readonly PersonDao $personDao,
        private readonly MembershipReader $reader,
        private readonly Session $session,
    ) {
    }

    /**
     * `GET /api/season-change?from=&to=`: the open memberships. Without parameters the old season is the current one
     * and the new one is the season that follows it.
     */
    public function index(Request $request): Response
    {
        $this->requireManager();
        $seasons = $this->seasonDao->findAll();
        usort($seasons, static fn (Season $a, Season $b): int => $a->getStartDate() <=> $b->getStartDate());

        $from = $this->pick($seasons, $request->getQueryParam('from')) ?? $this->reader->currentSeason();
        $to   = $this->pick($seasons, $request->getQueryParam('to'));
        if ($to === null && $from !== null) {
            foreach ($seasons as $season) {
                if ($season->getStartDate() > $from->getStartDate()) {
                    $to = $season;
                    break;
                }
            }
        }
        if ($from !== null && $to !== null && $to->getStartDate() <= $from->getStartDate()) {
            throw new ValidationException('to', 'Die neue Saison muss nach der alten beginnen');
        }

        $groups = [];
        foreach ($this->groupDao->findAll() as $group) {
            $groups[(string) $group->getId()] = $group;
        }
        $rows = [];
        if ($from !== null && $to !== null) {
            $memberships = $this->membershipDao->findByGroups(array_keys($groups));
            $assigned    = [];
            foreach ($memberships as $membership) {
                if ($membership->getSeasonId() === $to->getId()) {
                    $assigned[self::key($membership)] = true;
                }
            }
            foreach ($memberships as $membership) {
                if ($membership->getSeasonId() !== $from->getId() || $membership->getExitDate() !== null
                    || isset($assigned[self::key($membership)])) {
                    continue;
                }
                $group  = $groups[(string) $membership->getGroupId()];
                $rows[] = [
                    'membershipId' => $membership->getId(),
                    'personId'     => $membership->getPersonId(),
                    'name'         => (string) $this->personDao->find((string) $membership->getPersonId())?->getDisplayName(),
                    'groupId'      => $membership->getGroupId(),
                    'groupName'    => $group->getName(),
                    'groupActive'  => $group->isActive(),
                    'team'         => $group->isTeam(),
                    'role'         => $membership->getRole()->value,
                    'roleLabel'    => $membership->getRole()->label(),
                    'function'     => $membership->getFunction(),
                    'shirtNumber'  => $membership->getShirtNumber(),
                ];
            }
            usort($rows, static fn (array $a, array $b): int => [$a['groupName'], $a['name']] <=> [$b['groupName'], $b['name']]);
        }

        return Response::ok([
            'seasons' => array_map(static fn (Season $season): array => $season->toArray(), $seasons),
            'fromId'  => $from?->getId(),
            'toId'    => $to?->getId(),
            'rows'    => $rows,
            'groups'  => array_values(array_map(
                static fn (Group $group): array => ['id' => $group->getId(), 'name' => $group->getName(), 'team' => $group->isTeam()],
                array_filter($groups, static fn (Group $group): bool => $group->isActive())
            )),
        ]);
    }

    /** `POST /api/season-change/{id}/take-over` with `toSeasonId`: same group, role, function and shirt number. */
    public function takeOver(Request $request, array $parameters): Response
    {
        [$old, , $to] = $this->open($request, $parameters);
        $this->assign($old, (string) $old->getGroupId(), $to, [
            'role' => $old->getRole()->value, 'function' => $old->getFunction(), 'shirtNumber' => $old->getShirtNumber(),
        ]);

        return Response::noContent();
    }

    /** `POST /api/season-change/{id}/exit` with `toSeasonId`: the exit date is the end of the old season. */
    public function leave(Request $request, array $parameters): Response
    {
        [$old, $from] = $this->open($request, $parameters);
        $this->end($old, $from);

        return Response::noContent();
    }

    /**
     * `POST /api/season-change/{id}/switch` with `toSeasonId`, `groupId`, `role`, `shirtNumber`: assigns another group
     * in the new season and ends the old membership.
     */
    public function move(Request $request, array $parameters): Response
    {
        [$old, $from, $to] = $this->open($request, $parameters);
        $body              = $request->getBody();
        $groupId           = is_string($body['groupId'] ?? null) ? $body['groupId'] : '';
        $role              = is_string($body['role'] ?? null) ? $body['role'] : '';
        $group             = $this->groupDao->find($groupId);
        if ($group === null) {
            throw new ValidationException('groupId', 'Bitte eine Gruppe wählen');
        }
        $role = $group->isTeam() ? $role : MembershipRole::MEMBER->value;
        if ($groupId === $old->getGroupId() && $role === $old->getRole()->value) {
            throw new ValidationException('groupId', 'Bitte eine andere Gruppe oder Rolle wählen');
        }
        $this->assign($old, $groupId, $to, [
            'role'        => $role,
            'shirtNumber' => $role === MembershipRole::PLAYER->value ? ($body['shirtNumber'] ?? null) : null,
        ]);
        $this->end($old, $from);

        return Response::noContent();
    }

    /**
     * Loads an entry of the list and the two seasons.
     *
     * @return array{Membership, Season, Season} The membership, the old and the new season.
     *
     * @throws HttpException 409 when the entry was decided in the meantime.
     */
    private function open(Request $request, array $parameters): array
    {
        $this->requireManager();
        $handled = new HttpException(409, 'Der Eintrag wurde inzwischen bearbeitet');
        $old     = $this->membershipDao->find((int) $parameters['id']) ?? throw $handled;
        $from    = $this->seasonDao->find((int) $old->getSeasonId());
        $to      = $this->seasonDao->find((int) ($request->getBody()['toSeasonId'] ?? 0));
        if ($from === null || $to === null || $to->getStartDate() <= $from->getStartDate()) {
            throw new ValidationException('toSeasonId', 'Die neue Saison muss nach der alten beginnen');
        }
        $same = clone $old;
        $same->setId(null);
        $same->setSeasonId($to->getId());
        if ($old->getExitDate() !== null || $this->membershipDao->findDuplicate($same) !== null) {
            throw $handled;
        }

        return [$old, $from, $to];
    }

    /** Creates the membership of the new season with the same rules as a manual assignment. */
    private function assign(Membership $old, string $groupId, Season $to, array $values): void
    {
        $group  = $this->groupDao->find($groupId) ?? throw HttpException::notFound('Gruppe nicht gefunden');
        $person = $this->personDao->find((string) $old->getPersonId()) ?? throw HttpException::notFound('Person nicht gefunden');
        if (!$group->isActive()) {
            throw new ValidationException('groupId', 'Die Gruppe ist inaktiv');
        }
        $membership = new Membership();
        $membership->setGroupId($group->getId());
        $membership->setPersonId($person->getId());
        $membership->setSeasonId($to->getId());
        $membership->fillFromArray($values);

        $errors = $membership->validateAgainst($group, $to, $person);
        if ($errors !== []) {
            throw ValidationException::fromErrors($errors);
        }
        if ($this->membershipDao->findDuplicate($membership) !== null) {
            throw new ValidationException('groupId', sprintf('%s ist in der neuen Saison bereits dieser Gruppe zugeordnet', $person->getDisplayName()));
        }
        $this->membershipDao->save($membership);
    }

    private function end(Membership $membership, Season $season): void
    {
        $membership->setExitDate($season->getEndDate());
        $this->membershipDao->save($membership);
    }

    /** @param array<int, Season> $seasons */
    private function pick(array $seasons, ?string $id): ?Season
    {
        foreach ($seasons as $season) {
            if ((string) $season->getId() === $id) {
                return $season;
            }
        }

        return null;
    }

    private static function key(Membership $membership): string
    {
        return $membership->getGroupId() . '/' . $membership->getPersonId() . '/' . $membership->getRole()->value;
    }

    private function requireManager(): void
    {
        $this->session->requireRole([Role::ADMIN, Role::OFFICE]);
    }
}
