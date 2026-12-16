<?php

declare(strict_types=1);

namespace Clubhuesli\Controller;

use Clubhuesli\Dao\GroupDao;
use Clubhuesli\Dao\HelperAssignmentTypeDao;
use Clubhuesli\Http\HttpException;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\HelperAssignmentType;
use Clubhuesli\Model\Role;
use Clubhuesli\Validation\ValidationException;

/**
 * REST endpoints for the assignment types (Einsatzarten) of the helper assignments.
 * Only the helper coordinator and the admin may use them.
 */
final class HelperAssignmentTypeController
{
    /**
     * @param HelperAssignmentTypeDao $types   Data access for assignment types.
     * @param GroupDao                $groupDao Data access for groups (requirement of an assignment type).
     * @param Session                 $session Session of the current request.
     */
    public function __construct(
        private readonly HelperAssignmentTypeDao $types,
        private readonly GroupDao $groupDao,
        private readonly Session $session,
    ) {
    }

    /**
     * Lists the assignment types: `GET /api/helper/assignment-types`.
     *
     * @param Request $request Request; the query parameter `status` (`aktiv` or `inaktiv`) filters the list.
     *
     * @return Response The types with their groups and whether they are in use.
     */
    public function index(Request $request): Response
    {
        $this->requireManager();
        $status = $request->getQueryParam('status');
        $list   = array_values(array_filter(
            $this->types->findAll(),
            static fn (HelperAssignmentType $type): bool => $status === null || $status === '' || $type->getStatus()->value === $status
        ));

        return Response::ok(['assignmentTypes' => array_map(fn (HelperAssignmentType $type): array => $this->serialise($type), $list)]);
    }

    /**
     * Creates an assignment type: `POST /api/helper/assignment-types`.
     *
     * @param Request $request Request with the attributes of the type.
     *
     * @return Response The created type.
     *
     * @throws ValidationException When a rule is violated.
     */
    public function store(Request $request): Response
    {
        $this->requireManager();
        $type = HelperAssignmentType::fromArray($request->getBody());
        $this->check($type, []);
        $this->types->save($type);

        return Response::created(['assignmentType' => $this->serialise($type)]);
    }

    /**
     * Updates an assignment type: `PUT /api/helper/assignment-types/{id}`.
     *
     * Existing events keep their copy of the assignment; the change only counts for assignments generated later.
     *
     * @param Request               $request    Request with the attributes of the type.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The updated type.
     *
     * @throws HttpException       When the type does not exist.
     * @throws ValidationException When a rule is violated.
     */
    public function update(Request $request, array $parameters): Response
    {
        $this->requireManager();
        $existing = $this->load($parameters['id']);

        $type = HelperAssignmentType::fromArray($request->getBody());
        $type->setId($existing->getId());
        $this->check($type, $existing->getGroupIds());
        $this->types->save($type);

        return Response::ok(['assignmentType' => $this->serialise($type)]);
    }

    /**
     * Deletes an assignment type that nothing refers to: `DELETE /api/helper/assignment-types/{id}`.
     *
     * @param Request               $request    The request.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response An empty response.
     *
     * @throws HttpException When the type does not exist or is still in use.
     */
    public function destroy(Request $request, array $parameters): Response
    {
        $this->requireManager();
        $type = $this->load($parameters['id']);
        if ($this->types->isInUse((string) $type->getId())) {
            throw new HttpException(409, 'Die Einsatzart ist in Verwendung und kann nur deaktiviert werden');
        }
        $this->types->delete((string) $type->getId());

        return Response::noContent();
    }

    /**
     * Checks the rules that need other data: unique label and active groups.
     *
     * @param HelperAssignmentType $type          The type to check; a stored one carries its id.
     * @param array<int, string>   $keptGroupIds  Groups the stored type already has; they stay even when inactive.
     *
     * @throws ValidationException When a rule is violated.
     */
    private function check(HelperAssignmentType $type, array $keptGroupIds): void
    {
        $sameLabel = $this->types->findByLabel((string) $type->getLabel());
        if ($sameLabel !== null && $sameLabel->getId() !== $type->getId()) {
            throw new ValidationException('label', 'Eine Einsatzart mit dieser Bezeichnung existiert bereits');
        }
        foreach ($type->getGroupIds() as $groupId) {
            $group = $this->groupDao->find($groupId);
            if ($group === null) {
                throw new ValidationException('groupIds', 'Die Gruppe existiert nicht');
            }
            if (!$group->isActive() && !in_array($groupId, $keptGroupIds, true)) {
                throw new ValidationException('groupIds', 'Bitte nur aktive Gruppen als Voraussetzung wählen');
            }
        }
    }

    /**
     * Loads an assignment type or fails.
     *
     * @param string $id Id of the type.
     *
     * @return HelperAssignmentType The type.
     *
     * @throws HttpException When the type does not exist.
     */
    private function load(string $id): HelperAssignmentType
    {
        $type = $this->types->find($id);
        if ($type === null) {
            throw HttpException::notFound('Einsatzart nicht gefunden');
        }

        return $type;
    }

    /**
     * Turns a type into the payload of the API: the attributes, the groups with their names and the use.
     *
     * @param HelperAssignmentType $type The type.
     *
     * @return array<string, mixed> The payload.
     */
    private function serialise(HelperAssignmentType $type): array
    {
        $groups = [];
        foreach ($type->getGroupIds() as $groupId) {
            $group    = $this->groupDao->find($groupId);
            $groups[] = ['id' => $groupId, 'name' => $group?->getName(), 'active' => $group?->isActive() ?? false];
        }

        return $type->toArray() + ['groups' => $groups, 'inUse' => $this->types->isInUse((string) $type->getId())];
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
