<?php

declare(strict_types=1);

namespace Clubhuesli\Controller;

use Clubhuesli\Dao\HelperAssignmentTypeDao;
use Clubhuesli\Dao\HelperEventTypeDao;
use Clubhuesli\Http\HttpException;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\HelperEventType;
use Clubhuesli\Model\Role;
use Clubhuesli\Validation\ValidationException;

/**
 * REST endpoints for the event types (Anlassarten) of the helper assignments.
 * Only the helper coordinator and the admin may use them.
 */
final class HelperEventTypeController
{
    /**
     * @param HelperEventTypeDao      $eventTypes     Data access for event types.
     * @param HelperAssignmentTypeDao $assignmentTypes Data access for assignment types (the positions).
     * @param Session                 $session        Session of the current request.
     */
    public function __construct(
        private readonly HelperEventTypeDao $eventTypes,
        private readonly HelperAssignmentTypeDao $assignmentTypes,
        private readonly Session $session,
    ) {
    }

    /**
     * Lists the event types: `GET /api/helper/event-types`.
     *
     * @param Request $request Request; the query parameter `status` (`aktiv` or `inaktiv`) filters the list.
     *
     * @return Response The types with their positions.
     */
    public function index(Request $request): Response
    {
        $this->requireManager();
        $status = $request->getQueryParam('status');
        $list   = array_values(array_filter(
            $this->eventTypes->findAll(),
            static fn (HelperEventType $type): bool => $status === null || $status === '' || $type->getStatus()->value === $status
        ));

        return Response::ok(['eventTypes' => array_map(fn (HelperEventType $type): array => $this->serialise($type), $list)]);
    }

    /**
     * Creates an event type: `POST /api/helper/event-types`.
     *
     * @param Request $request Request with the attributes and positions of the type.
     *
     * @return Response The created type.
     *
     * @throws ValidationException When a rule is violated.
     */
    public function store(Request $request): Response
    {
        $this->requireManager();
        $type = HelperEventType::fromArray($request->getBody());
        $this->check($type, []);
        $this->eventTypes->save($type);

        return Response::created(['eventType' => $this->serialise($type)]);
    }

    /**
     * Updates an event type: `PUT /api/helper/event-types/{id}`; the positions are replaced as a whole.
     *
     * Captured events keep their assignments; the change only counts for events captured later.
     *
     * @param Request               $request    Request with the attributes and positions of the type.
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

        $type = HelperEventType::fromArray($request->getBody());
        $type->setId($existing->getId());
        $this->check($type, array_column($existing->getPositions(), 'assignmentTypeId'));
        $this->eventTypes->save($type);

        return Response::ok(['eventType' => $this->serialise($type)]);
    }

    /**
     * Stores a copy of an event type with all positions: `POST /api/helper/event-types/{id}/duplicate`.
     *
     * The copy is called «… (Kopie)» (numbered when that label exists) and has no connection to the original.
     *
     * @param Request               $request    The request.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The copy.
     *
     * @throws HttpException When the type does not exist.
     */
    public function duplicate(Request $request, array $parameters): Response
    {
        $this->requireManager();
        $original = $this->load($parameters['id']);

        $base  = mb_substr((string) $original->getLabel(), 0, 100 - mb_strlen(' (Kopie 99)')) . ' (Kopie';
        $label = $base . ')';
        for ($number = 2; $this->eventTypes->findByLabel($label) !== null; ++$number) {
            $label = $base . ' ' . $number . ')';
        }
        $copy = new HelperEventType();
        $copy->setLabel($label);
        $copy->setStatus($original->getStatus());
        $copy->setPositions($original->getPositions());
        $this->eventTypes->save($copy);

        return Response::created(['eventType' => $this->serialise($copy)]);
    }

    /**
     * Deletes an event type that no event uses: `DELETE /api/helper/event-types/{id}`.
     *
     * @param Request               $request    The request.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response An empty response.
     *
     * @throws HttpException When the type does not exist or is in use.
     */
    public function destroy(Request $request, array $parameters): Response
    {
        $this->requireManager();
        $type = $this->load($parameters['id']);
        if ($this->eventTypes->isInUse((string) $type->getId())) {
            throw new HttpException(409, 'Die Anlassart ist in Verwendung und kann nur deaktiviert werden');
        }
        $this->eventTypes->delete((string) $type->getId());

        return Response::noContent();
    }

    /**
     * Checks the rules that need other data: unique label and existing, active assignment types.
     *
     * @param HelperEventType    $type        The type to check; a stored one carries its id.
     * @param array<int, string> $keptTypeIds Assignment types the stored type already has; they stay even when inactive.
     *
     * @throws ValidationException When a rule is violated.
     */
    private function check(HelperEventType $type, array $keptTypeIds): void
    {
        $sameLabel = $this->eventTypes->findByLabel((string) $type->getLabel());
        if ($sameLabel !== null && $sameLabel->getId() !== $type->getId()) {
            throw new ValidationException('label', 'Eine Anlassart mit dieser Bezeichnung existiert bereits');
        }
        foreach ($type->getPositions() as $position) {
            $assignmentType = $this->assignmentTypes->find($position['assignmentTypeId']);
            if ($assignmentType === null) {
                throw new ValidationException('positions', 'Die Einsatzart existiert nicht');
            }
            if (!$assignmentType->isActive() && !in_array($position['assignmentTypeId'], $keptTypeIds, true)) {
                throw new ValidationException('positions', 'Bitte nur aktive Einsatzarten zuordnen');
            }
        }
    }

    /**
     * Loads an event type or fails.
     *
     * @param string $id Id of the type.
     *
     * @return HelperEventType The type.
     *
     * @throws HttpException When the type does not exist.
     */
    private function load(string $id): HelperEventType
    {
        $type = $this->eventTypes->find($id);
        if ($type === null) {
            throw HttpException::notFound('Anlassart nicht gefunden');
        }

        return $type;
    }

    /**
     * Turns a type into the payload of the API: attributes, positions with the label of the assignment type, use.
     *
     * @param HelperEventType $type The type.
     *
     * @return array<string, mixed> The payload.
     */
    private function serialise(HelperEventType $type): array
    {
        $data = $type->toArray();
        foreach ($data['positions'] as $index => $position) {
            $assignmentType = $this->assignmentTypes->find($position['assignmentTypeId']);
            $data['positions'][$index] += [
                'label'  => $assignmentType?->getLabel(),
                'active' => $assignmentType?->isActive() ?? false,
            ];
        }

        return $data + ['inUse' => $this->eventTypes->isInUse((string) $type->getId())];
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
