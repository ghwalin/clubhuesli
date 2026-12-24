<?php

declare(strict_types=1);

namespace Clubhuesli\Controller;

use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Http\HttpException;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\License;
use Clubhuesli\Model\NaturalPerson;
use Clubhuesli\Model\PersonType;
use Clubhuesli\Model\Role;
use Clubhuesli\Model\TeamMember;
use Clubhuesli\Service\MembershipReader;
use Clubhuesli\Validation\ValidationException;

/**
 * The view «Offene Lizenzen» of admin and office: players whose licence the office still has to apply for,
 * the mark «beantragt» and the grant of the licence. Coaches have no access.
 */
final class LicenseController
{
    /**
     * @param PersonDao        $personDao Data access for persons.
     * @param MembershipReader $reader    Read service for memberships (the team of a player).
     * @param Session          $session   Session of the current request.
     */
    public function __construct(
        private readonly PersonDao $personDao,
        private readonly MembershipReader $reader,
        private readonly Session $session,
    ) {
    }

    /**
     * Lists the players with a licence that needs an application: `GET /api/licenses?open=1` (default) lists the
     * open ones, `open=0` those already marked as applied for.
     *
     * @param Request $request The request.
     *
     * @return Response `{"licenses": [...]}`.
     *
     * @throws HttpException When the account is neither admin nor office.
     */
    public function index(Request $request): Response
    {
        $this->session->requireRole([Role::ADMIN, Role::OFFICE]);
        $open = $request->getQueryParam('open', '1') !== '0';

        $rows = [];
        foreach ($this->personDao->findAll(null, PersonType::NATURAL) as $person) {
            if (!$person instanceof TeamMember || $person->getLicense() === null || !$person->getLicense()->needsApplication()) {
                continue;
            }
            if ($person->isLicenseOpen() !== $open) {
                continue;
            }
            $rows[] = $this->row($person);
        }
        usort($rows, static fn (array $a, array $b): int => strcmp((string) $a['statedAt'], (string) $b['statedAt']));

        return Response::ok(['licenses' => $rows]);
    }

    /**
     * Marks the application of a player as done: `POST /api/persons/{id}/license/applied`.
     *
     * @param Request               $request    The request.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The row of the player.
     *
     * @throws HttpException       When the person does not exist or the role does not fit.
     * @throws ValidationException When the player has no licence that needs an application.
     */
    public function markApplied(Request $request, array $parameters): Response
    {
        $user   = $this->session->requireRole([Role::ADMIN, Role::OFFICE]);
        $person = $this->personDao->find((string) $parameters['id']);
        if ($person === null) {
            throw HttpException::notFound('Person nicht gefunden');
        }
        if (!$person instanceof TeamMember || $person->getLicense() === null || !$person->getLicense()->needsApplication()) {
            throw new ValidationException('licenseType', 'Für diese Person ist kein Lizenzantrag nötig');
        }
        $person->markLicenseApplied((string) $user->getId());
        $this->personDao->save($person);

        return Response::ok(['license' => $this->row($person)]);
    }

    /**
     * Records that the association has granted the licence: `POST /api/persons/{id}/license/granted`. The licence of
     * the player becomes «Lizenz aktiv», so it leaves the view.
     *
     * @param Request               $request    The request.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The row of the player.
     *
     * @throws HttpException       When the person does not exist or the role does not fit.
     * @throws ValidationException When the licence of the player has not been applied for.
     */
    public function markGranted(Request $request, array $parameters): Response
    {
        $user   = $this->session->requireRole([Role::ADMIN, Role::OFFICE]);
        $person = $this->personDao->find((string) $parameters['id']);
        if ($person === null) {
            throw HttpException::notFound('Person nicht gefunden');
        }
        if (!$person instanceof TeamMember || $person->getLicense()?->needsApplication() !== true || $person->isLicenseOpen()) {
            throw new ValidationException('licenseType', 'Für diese Person ist keine Lizenz beantragt');
        }
        $person->setLicense(License::ACTIVE);
        $person->stateLicenseBy((string) $user->getId());
        $this->personDao->save($person);

        return Response::ok(['license' => $this->row($person)]);
    }

    /**
     * Builds a row of the view.
     *
     * @param TeamMember $person The player.
     *
     * @return array<string, mixed> The row.
     */
    private function row(TeamMember $person): array
    {
        $history = $person->getLicenseHistory();
        $teams   = [];
        foreach ($this->reader->currentGroupsOf((string) $person->getId())['memberships'] as $membership) {
            $teams[] = (string) $membership['groupName'];
        }
        $name = fn (?string $id): ?string => $id === null ? null : $this->personDao->find($id)?->getDisplayName();

        return [
            'id'          => $person->getId(),
            'displayName' => $person->getDisplayName(),
            'teams'       => $teams,
            'licenseType'      => $person->getLicense()?->value,
            'licenseTypeLabel' => $person->getLicense()?->label(),
            'statedBy'    => $name($history['statedBy']),
            'statedAt'    => $history['statedAt'],
            'appliedAt'   => $history['appliedAt'],
            'appliedBy'   => $name($history['appliedBy']),
        ];
    }
}
