<?php

declare(strict_types=1);

namespace Clubhuesli\Controller;

use Clubhuesli\Dao\GroupDao;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Dao\SeasonDao;
use Clubhuesli\Http\HttpException;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\AbstractPerson;
use Clubhuesli\Model\Group;
use Clubhuesli\Model\MembershipRole;
use Clubhuesli\Model\NaturalPerson;
use Clubhuesli\Model\Role;
use Clubhuesli\Model\Season;
use Clubhuesli\Model\TeamMember;
use Clubhuesli\Service\GroupPdfBuilder;
use Clubhuesli\Service\MembershipReader;
use DateTimeImmutable;

/**
 * PDF exports of a group: the member list and the data sheets of the players. Admin and office may
 * export every group; a coach may export the member list of the teams it coaches, but no data sheets.
 */
final class GroupExportController
{
    /**
     * @param GroupDao         $groupDao  Data access for groups.
     * @param SeasonDao        $seasonDao Data access for seasons.
     * @param PersonDao        $personDao Data access for persons.
     * @param MembershipReader $reader    Read service for members.
     * @param Session          $session   Session of the current request.
     * @param GroupPdfBuilder  $builder   Layout of the documents.
     */
    public function __construct(
        private readonly GroupDao $groupDao,
        private readonly SeasonDao $seasonDao,
        private readonly PersonDao $personDao,
        private readonly MembershipReader $reader,
        private readonly Session $session,
        private readonly GroupPdfBuilder $builder = new GroupPdfBuilder(),
    ) {
    }

    /**
     * Exports the member list: `GET /api/groups/{id}/members.pdf`.
     *
     * Columns: role / function, name, address, e-mail, phone. Members who have left are not listed.
     *
     * @param Request               $request    Request with the optional `seasonId` (default: the current season).
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The PDF.
     *
     * @throws HttpException When the group or season does not exist or a coach asks for a foreign team.
     */
    public function memberList(Request $request, array $parameters): Response
    {
        [$group, $season] = $this->load($request, (string) $parameters['id']);

        $rows = [];
        foreach ($this->reader->membersOf($group, $season)['members'] as $member) {
            $person = $this->personDao->find((string) $member['personId']);
            if ($person === null) {
                continue;
            }
            $contact = $this->contactOf($person);
            $role    = $group->isTeam() && $member['via'] === [] ? (string) $member['roleLabel'] : '';
            $rows[]  = [
                'role'    => trim($role . ($role !== '' && ($member['function'] ?? '') !== '' ? ' / ' : '') . ($member['function'] ?? '')),
                'name'    => $person->getDisplayName(),
                'address' => $contact['address'],
                'email'   => $contact['email'],
                'phone'   => $contact['phone'],
            ];
        }

        return $this->pdf(
            $this->builder->memberList($group->getName() ?? '', $season->getName() ?? '', $this->today(), $rows),
            'Mitgliederliste ' . $group->getName() . ' ' . $season->getName()
        );
    }

    /**
     * Exports the data sheets of the players of a team: `GET /api/groups/{id}/datasheets.pdf`.
     *
     * One page per player with name, street, zip and city, birth date, phone, e-mail, J+S number and licence
     * number; for a minor also the photo consent and the data of the guardians. Only admin and office may export them.
     *
     * @param Request               $request    Request with the optional `seasonId` and `personId` (one player only).
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The PDF.
     *
     * @throws HttpException When the group is no team, the group or season does not exist or a coach asks for a foreign team.
     */
    public function dataSheets(Request $request, array $parameters): Response
    {
        [$group, $season] = $this->load($request, (string) $parameters['id'], false);
        if (!$group->isTeam()) {
            throw new HttpException(409, 'Datenblätter gibt es nur für Teams');
        }
        $only = $request->getQueryParam('personId');

        $players = [];
        foreach ($this->reader->membersOf($group, $season)['members'] as $member) {
            if ($member['role'] !== MembershipRole::PLAYER->value || $member['via'] !== []) {
                continue;
            }
            if (is_string($only) && $only !== '' && strtolower($only) !== strtolower((string) $member['personId'])) {
                continue;
            }
            $person = $this->personDao->find((string) $member['personId']);
            if (!$person instanceof NaturalPerson) {
                continue;
            }
            $contact   = $this->contactOf($person, false);
            $guardians = [];
            if ($person instanceof TeamMember && $person->isMinor()) {
                foreach ($this->personDao->findGuardiansOf((string) $person->getId()) as $guardian) {
                    $guardians[] = ['name' => $guardian->getDisplayName()]
                        + $this->addressLinesOf($guardian) + $this->contactOf($guardian, false);
                }
            }
            $players[] = [
                'guardians'     => $guardians,
                'name'          => $person->getDisplayName(),
                ...$this->addressLinesOf($person),
                'birthDate'     => $person->getBirthDate()?->format('d.m.Y') ?? '',
                'phone'         => $contact['phone'],
                'email'         => $contact['email'],
                'jsNumber'      => $person instanceof TeamMember ? ($person->getJsNumber() ?? '') : '',
                'licenseNumber' => $person instanceof TeamMember ? ($person->getLicenseNumber() ?? '') : '',
                // Consent is only captured for minors; null leaves the line out.
                'photoConsent'  => $person instanceof TeamMember && $person->isMinor()
                    ? ($person->hasPhotoConsent() ? 'Ja' : 'Nein')
                    : null,
            ];
        }

        return $this->pdf(
            $this->builder->dataSheets($group->getName() ?? '', $season->getName() ?? '', $this->today(), $players),
            'Datenblätter ' . $group->getName() . ' ' . $season->getName()
        );
    }

    /**
     * Checks the access and loads group and season.
     *
     * @param Request $request      Request with the optional `seasonId`.
     * @param string  $groupId      Id of the group.
     * @param bool    $coachAllowed Whether a coach may export its own teams.
     *
     * @return array{Group, Season} Group and season.
     *
     * @throws HttpException When the access is denied or something does not exist.
     */
    private function load(Request $request, string $groupId, bool $coachAllowed = true): array
    {
        $user = $this->session->requireRole($coachAllowed ? [Role::ADMIN, Role::OFFICE, Role::COACH] : [Role::ADMIN, Role::OFFICE]);
        if (!$user->hasAnyRole([Role::ADMIN, Role::OFFICE])) {
            $teamIds = array_map('strtolower', $this->reader->coachedTeamIds((string) $user->getPersonId()));
            if (!in_array(strtolower($groupId), $teamIds, true)) {
                throw HttpException::forbidden();
            }
        }
        $group = $this->groupDao->find($groupId);
        if ($group === null) {
            throw HttpException::notFound('Gruppe nicht gefunden');
        }
        $seasonParam = $request->getQueryParam('seasonId');
        $season      = $seasonParam === null || $seasonParam === ''
            ? $this->reader->currentSeason()
            : $this->seasonDao->find((int) $seasonParam);
        if ($season === null) {
            throw HttpException::notFound('Saison nicht gefunden');
        }

        return [$group, $season];
    }

    /**
     * Returns address, e-mail and phone of a person. Minors without own data show those of their
     * guardians, marked with «(Eltern)».
     *
     * @param AbstractPerson $person       The person.
     * @param bool           $withFallback Whether a minor shows the data of the guardians when its own are missing.
     *
     * @return array{address: string, email: string, phone: string} The texts; empty when unknown.
     */
    private function contactOf(AbstractPerson $person, bool $withFallback = true): array
    {
        $contact = [
            'address' => $this->addressOf($person),
            'email'   => (string) ($person->getMailAddress() ?? ''),
            'phone'   => (string) ($person->getPhone() ?? ''),
        ];
        if ($withFallback && $person instanceof TeamMember && $person->isMinor()
            && ($contact['address'] === '' || $contact['email'] === '' || $contact['phone'] === '')) {
            $guardians = $this->personDao->findGuardiansOf((string) $person->getId());
            $collect   = static fn (callable $read): string => implode(', ', array_unique(array_filter(array_map($read, $guardians))));
            $fallback  = [
                'address' => $collect(fn (AbstractPerson $g): string => $this->addressOf($g)),
                'email'   => $collect(static fn (AbstractPerson $g): string => (string) ($g->getMailAddress() ?? '')),
                'phone'   => $collect(static fn (AbstractPerson $g): string => (string) ($g->getPhone() ?? '')),
            ];
            foreach ($fallback as $key => $value) {
                if ($contact[$key] === '' && $value !== '') {
                    $contact[$key] = $value . ' (Eltern)';
                }
            }
        }

        return $contact;
    }

    /**
     * Formats the address as «Strasse, PLZ Ort».
     *
     * @param AbstractPerson $person The person.
     *
     * @return string The address; empty when none is known.
     */
    private function addressOf(AbstractPerson $person): string
    {
        return implode(', ', array_filter($this->addressLinesOf($person)));
    }

    /**
     * Splits the address into the line of the street and the line of zip and city. A foreign country
     * follows the city.
     *
     * @param AbstractPerson $person The person.
     *
     * @return array{street: string, city: string} The lines; empty when unknown.
     */
    private function addressLinesOf(AbstractPerson $person): array
    {
        $street = str_replace("\n", ', ', trim((string) ($person->getAddress() ?? '')));
        $city   = trim(($person->getZip() ?? '') . ' ' . ($person->getCity() ?? ''));
        if ($street !== '' && $person->getCountry() !== 'CH') {
            $city = trim($city . ' (' . $person->getCountry() . ')');
        }

        return ['street' => $street, 'city' => $city];
    }

    /**
     * Wraps the bytes in a download response.
     *
     * @param string $bytes The PDF.
     * @param string $name  Name of the file without extension.
     *
     * @return Response The response.
     */
    private function pdf(string $bytes, string $name): Response
    {
        $ascii = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '_', (string) iconv('UTF-8', 'ASCII//TRANSLIT', $name)), '_');

        return Response::text($bytes, 'application/pdf', [
            'Content-Disposition' => 'attachment; filename="' . ($ascii === '' ? 'export' : $ascii) . '.pdf"',
            'Cache-Control'       => 'no-store',
        ]);
    }

    /**
     * Returns today's date for the footer.
     *
     * @return string Date as `dd.mm.yyyy`.
     */
    private function today(): string
    {
        return (new DateTimeImmutable('today'))->format('d.m.Y');
    }
}
