<?php

declare(strict_types=1);

namespace Clubhuesli\Controller;

use Clubhuesli\Dao\CashDao;
use Clubhuesli\Dao\GroupDao;
use Clubhuesli\Dao\MembershipDao;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Dao\PersonNotificationDao;
use Clubhuesli\Dao\RegistrationDao;
use Clubhuesli\Dao\UserDao;
use Clubhuesli\Http\HttpException;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\AbstractPerson;
use Clubhuesli\Model\LegalPerson;
use Clubhuesli\Model\Membership;
use Clubhuesli\Model\License;
use Clubhuesli\Model\NaturalPerson;
use Clubhuesli\Model\PersonType;
use Clubhuesli\Model\Role;
use Clubhuesli\Model\TeamMember;
use Clubhuesli\Model\User;
use Clubhuesli\Service\MembershipReader;
use Clubhuesli\Uuid;
use Clubhuesli\Validation\ValidationException;

/**
 * REST endpoints for the person master data: natural persons, team members and
 * legal persons including their postal and e-mail addresses.
 *
 * The roles admin and office read and write all person master data. A coach captures
 * persons only with an assignment to one of the own teams, and sees and changes name, contact
 * details, birth date and team assignment of the persons of the own teams. In addition it may enter the
 * AHV number of a new player (write-only) and add guardians to a minor player of the own teams, of
 * which it sees the names only.
 * Finance reads name, postal address, e-mail address and groups of all persons and changes nothing.
 */
final class PersonController
{
    /** Keys a coach may send and read; everything else is hidden from a coach. */
    private const COACH_FIELDS = [
        'id', 'personType', 'personTypeLabel', 'displayName', 'firstName', 'lastName', 'birthDate', 'isMinor',
        'teamMember', 'email', 'contactEmail', 'phone', 'address', 'zip', 'city',
        'country',
    ];

    /** Keys finance may read; it may not send any. */
    private const FINANCE_FIELDS = [
        'id', 'personType', 'personTypeLabel', 'displayName', 'firstName', 'lastName', 'name', 'contactFirstName',
        'contactLastName', 'contactName', 'email', 'address', 'zip', 'city', 'country',
    ];

    /** Keys of a payload that a coach may set. */
    private const COACH_INPUT = [
        'licenseType', 'personType', 'teamMember', 'firstName', 'lastName', 'birthDate', 'email', 'contactEmail', 'phone', 'address',
        'zip', 'city', 'country',
    ];

    /**
     * Further keys a coach may send when capturing a person. AHV number, sex, nationality and mother tongue are
     * write-only for a coach: they are entered once and never returned to it.
     */
    private const COACH_CAPTURE_INPUT = ['ahvNumber', 'sex', 'nationality', 'motherTongue', 'newGuardians'];

    /**
     * @param PersonDao $personDao Data access for persons.
     * @param Session   $session   Session of the current request.
     * @param InvitationController|null $invitations Creates the invitation link of a new natural person.
     * @param MembershipReader|null     $reader      Tells the teams of a coach.
     * @param MembershipDao|null        $membershipDao Data access for memberships (the team of a new person).
     * @param GroupDao|null             $groupDao    Data access for groups.
     * @param PersonNotificationDao|null $notifications Queue of the mails to the office.
     */
    public function __construct(
        private readonly PersonDao $personDao,
        private readonly Session $session,
        private readonly ?InvitationController $invitations = null,
        private readonly ?MembershipReader $reader = null,
        private readonly ?MembershipDao $membershipDao = null,
        private readonly ?GroupDao $groupDao = null,
        private readonly ?PersonNotificationDao $notifications = null,
        private readonly ?RegistrationDao $registrations = null,
        private readonly ?UserDao $accounts = null,
        private readonly ?CashDao $cash = null,
        private readonly ?\Clubhuesli\Service\SensitiveData $sensitiveData = null,
        private readonly ?\Clubhuesli\Service\GuardianLinks $guardianLinks = null,
    ) {
    }

    /**
     * Returns the person list: `GET /api/persons`. Each entry carries `active`,
     * true when the person has a membership in the current season, and
     * `isGuardian`, true when the person holds custody of a minor.
     *
     * @param Request $request Request with the optional query parameters `search` and `personType`.
     *
     * @return Response The persons found.
     *
     * @throws HttpException When the user is not allowed to read person data.
     */
    public function index(Request $request): Response
    {
        $user       = $this->requireReader();
        $personType = $this->parsePersonType($request->getQueryParam('personType'));
        $contacts   = !$user->mayManagePersons() && $user->mayReadContacts();
        $own        = $user->mayManagePersons() ? null : array_flip($this->personIdsOfOwnTeams($user));
        $groupNames = $contacts ? ($this->reader?->groupNamesByPerson() ?? []) : [];
        // The search also matches the person number, which finance does not see; it filters in the browser.
        $search     = $contacts ? null : $request->getQueryParam('search');
        $invitation = $user->mayManagePersons() ? $request->getQueryParam('invitation') : null;
        if ($invitation !== null && !in_array($invitation, ['open', 'expired', 'active', 'none'], true)) {
            throw HttpException::badRequest('Ungültiger Filter für den Einladungsstatus');
        }

        $roleFilter = $request->getQueryParam('role');
        if ($roleFilter !== null && $roleFilter !== '') {
            if (!$user->hasRole(Role::ADMIN)) {
                throw HttpException::forbidden();
            }
            if ($roleFilter !== 'none' && Role::tryFrom($roleFilter) === null) {
                throw HttpException::badRequest('Ungültiger Filter für die Rolle');
            }
        }
        $roles = $user->hasRole(Role::ADMIN) ? $this->rolesByPerson() : null;

        $activeIds = array_flip($this->personDao->findActiveIds());
        $guardianIds = array_flip($this->personDao->findGuardianIds());
        $selfRegistered = $user->mayManagePersons() && $this->registrations !== null ? array_flip($this->registrations->selfRegisteredIds()) : [];
        $persons   = [];
        foreach ($this->personDao->findAll($search, $personType) as $person) {
            if (!$contacts && $own !== null && !isset($own[$person->getId()])) {
                continue;
            }
            $data           = $this->serialise($person, $user, false, $own);
            $data['active'] = isset($activeIds[$person->getId()]);
            if ($contacts) {
                $data['groups'] = $groupNames[$person->getId()] ?? [];
            } else {
                $data['isGuardian'] = isset($guardianIds[$person->getId()]);
            }
            if ($user->mayManagePersons() && $this->invitations !== null && $person instanceof NaturalPerson) {
                $data['invitationStatus'] = $this->invitations->listStatus((string) $person->getId());
                $data['selfRegistered']   = isset($selfRegistered[$person->getId()]);
            }
            if ($invitation !== null && ($data['invitationStatus'] ?? null) !== ($invitation === 'none' ? null : $invitation)) {
                continue;
            }
            if ($roles !== null) {
                $data['roles'] = $roles[$person->getId()] ?? [];
                if ($roleFilter === 'none' ? $data['roles'] !== [] : ($roleFilter !== null && $roleFilter !== '' && !in_array($roleFilter, $data['roles'], true))) {
                    continue;
                }
            }
            $persons[] = $data;
        }

        return Response::ok(['persons' => $persons]);
    }

    /**
     * Collects the roles of all accounts.
     *
     * @return array<string, array<int, string>> Role values by person id.
     */
    private function rolesByPerson(): array
    {
        $roles = [];
        foreach (Role::cases() as $role) {
            foreach ($this->accounts?->findByRole($role) ?? [] as $account) {
                $roles[(string) $account->getId()][] = $role->value;
            }
        }

        return $roles;
    }

    /**
     * Returns a single person including guardians and children:
     * `GET /api/persons/{id}`.
     *
     * @param Request              $request    The request.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The person.
     *
     * @throws HttpException When the person does not exist.
     */
    public function show(Request $request, array $parameters): Response
    {
        $user   = $this->requireReader();
        if (!$user->mayReadContacts()) {
            $this->assertOwnTeams($user, (string) $parameters['id']);
        }
        $person = $this->loadPerson((string) $parameters['id']);

        return Response::ok(['person' => $this->serialise($person, $user, true)]);
    }

    /**
     * Creates a person: `POST /api/persons`. Admin, Geschäftsstelle and coach may do so.
     *
     * With a minor team member the guardians can be captured at the same time: `newGuardians` is a
     * list of `firstName`, `lastName`, `email` and optionally `phone`. This is the way of a coach,
     * who has no list of persons to pick from. A guardian who is already stored with the same name
     * and e-mail address is linked instead of being captured twice. The answer carries them in
     * `guardians`, each new one with its own invitation.
     *
     * A natural person gets an invitation link (valid 48 hours) with which it sets its own
     * password; the response carries it in `invitation`, in clear text this once.
     *
     * @param Request $request Request with the attributes of the person.
     *
     * @return Response The created person and, for a natural person, its invitation.
     *
     * @throws HttpException When the payload is invalid or the role does not fit.
     */
    public function store(Request $request): Response
    {
        $user   = $this->session->requireUser();
        if (!$user->mayCapturePersons()) {
            throw HttpException::forbidden();
        }
        $body   = $request->getBody();
        $team   = null;
        if (!$user->mayManagePersons()) {
            $team = $this->ownTeamOf($user, $body['teamId'] ?? null);
            $body = array_intersect_key($body, array_flip([...self::COACH_INPUT, ...self::COACH_CAPTURE_INPUT])) + ['teamMember' => true];
            $body['teamMember'] = true;
            $body['teamRole']   = 'PLAYER'; // a coach captures players
            $body['personType'] = PersonType::NATURAL->value;
        }
        $person = $this->createPerson($body);
        $this->applyGuardians($person, $body);
        $guardians = $this->draftGuardians($person, $body);
        $this->applyLicense($person, $body, $user);

        // Everything is checked before the first record is written.
        $linked = $this->attachDrafts($person, $guardians);
        $person->assertValid();
        $this->assertPersonNumberFree($person);

        $captured = $this->saveNewGuardians($person, $linked, $guardians);
        $newLinks = $this->newLinks($person, null, $user);
        $this->personDao->save($person);
        $this->recordLinks($person, $newLinks, $user);

        $id = $person->getId();
        if ($id !== null && $person instanceof NaturalPerson) {
            $this->notifyOffice($id, $user);
        }
        if ($team !== null && $id !== null) {
            try {
                $this->assignToTeam($person, $team);
            } catch (ValidationException $exception) {
                foreach (array_keys($captured) as $guardianId) {
                    $this->personDao->delete((string) $guardianId);
                }
                throw $exception;
            }
        }
        foreach (array_keys($captured) as $guardianId) {
            $this->notifyOffice((string) $guardianId, $user);
        }

        $payload = ['person' => $this->serialise($id === null ? $person : $this->loadPerson($id), $user, true)];
        if ($this->invitations !== null && $person instanceof NaturalPerson) {
            $payload['invitation'] = $this->invitations->issueFor($person, $user);
        }
        if ($guardians !== []) {
            $payload = $this->addGuardianResults($payload, $guardians, $captured, $user);
        }

        return Response::created($payload);
    }

    /**
     * Updates a person: `PUT /api/persons/{id}`. A coach may add guardians to a minor player with
     * `newGuardians` (see {@see store()}); it can neither remove nor replace stored ones.
     *
     * @param Request              $request    Request with the attributes of the person.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The updated person.
     *
     * @throws HttpException When the person does not exist or the payload is invalid.
     */
    public function update(Request $request, array $parameters): Response
    {
        $user     = $this->requireReader();
        if (!$user->mayCapturePersons()) {
            throw HttpException::forbidden();
        }
        $id       = (string) $parameters['id'];
        $this->assertOwnTeams($user, $id);
        $existing = $this->loadPerson($id);

        $body = $request->getBody();
        if (!$user->mayManagePersons()) {
            // A coach changes only its fields; everything else stays as stored. Guardians are only added.
            $allowed = array_diff([...self::COACH_INPUT, 'newGuardians'], ['licenseType']);
            $body    = array_intersect_key($body, array_flip($allowed)) + $existing->toArray();
        }
        $person = $this->createPerson($body, $existing->getPersonType());
        $person->setId($id);
        $this->applyGuardians($person, $body);
        $guardians = $this->draftGuardians($person, $body);
        $linked    = $this->attachDrafts($person, $guardians);
        if ($person instanceof TeamMember && $existing instanceof TeamMember) {
            // The licence is kept unless an admin or the office states a new one; its history always stays.
            $person->takeLicenseHistoryFrom($existing);
            if (!array_key_exists('licenseType', $body) || !$user->mayManagePersons()) {
                $person->setLicense($existing->getLicense());
            } elseif ($person->getLicense() !== null && $person->getLicense() !== $existing->getLicense()) {
                $person->stateLicenseBy((string) $user->getId());
                // After an active licence a new one has to be applied for again.
                if ($existing->getLicense() === License::ACTIVE && $person->getLicense()->needsApplication()) {
                    $person->reopenLicenseApplication();
                }
            }
        }

        $person->assertValid();
        $this->assertPersonNumberFree($person);
        $captured = $this->saveNewGuardians($person, $linked, $guardians);
        $before = $existing instanceof TeamMember ? \Clubhuesli\Service\SensitiveData::values($existing) : [];
        $newLinks = $this->newLinks($person, $existing, $user);
        $this->personDao->save($person);
        $this->recordLinks($person, $newLinks, $user);
        foreach (array_keys($captured) as $guardianId) {
            $this->notifyOffice((string) $guardianId, $user);
        }
        if ($existing instanceof TeamMember && $person instanceof TeamMember) {
            $this->sensitiveData?->record($before, $person, $user);
        }

        $payload = ['person' => $this->serialise($this->loadPerson($id), $user, true)];
        if ($guardians !== []) {
            $payload = $this->addGuardianResults($payload, $guardians, $captured, $user);
        }

        return Response::ok($payload);
    }

    /**
     * Confirms a guardian that a coach linked: `POST /api/persons/{id}/guardians/{guardianId}/confirm`.
     * Admin and Geschäftsstelle only, and nobody confirms a link to itself.
     *
     * @param array<string, string> $parameters Route parameters with the keys `id` and `guardianId`.
     *
     * @return Response The child.
     *
     * @throws HttpException When not allowed or nothing waits for a confirmation.
     */
    public function confirmGuardian(array $parameters): Response
    {
        $user = $this->session->requireUser();
        if (!$user->mayManagePersons()) {
            throw HttpException::forbidden();
        }
        $child      = $this->loadPerson((string) $parameters['id']);
        $guardianId = strtolower((string) $parameters['guardianId']);
        if ($guardianId === strtolower((string) $user->getPersonId())) {
            throw HttpException::forbidden('Die Verknüpfung zu dir selbst muss jemand anderes bestätigen');
        }
        $guardian = $child instanceof TeamMember ? $this->personDao->find($guardianId) : null;
        if (!$guardian instanceof NaturalPerson || !$this->personDao->confirmGuardianship((string) $child->getId(), $guardianId, (string) $user->getPersonId())) {
            throw HttpException::notFound('Keine offene Verknüpfung gefunden');
        }
        $this->guardianLinks?->confirmed($child, $guardian, $user);

        return Response::ok(['person' => $this->serialise($this->loadPerson((string) $child->getId()), $user, true)]);
    }

    /**
     * Returns the guardians that are linked by this request and marks those that need a confirmation: all of them
     * unless admin or office linked them, and always the link to oneself.
     *
     * @return array<int, array{0: NaturalPerson, 1: bool}> Guardian and whether the link is confirmed.
     */
    private function newLinks(AbstractPerson $person, ?AbstractPerson $existing, User $user): array
    {
        if (!$person instanceof TeamMember) {
            return [];
        }
        $former = $existing instanceof TeamMember ? $existing->getGuardians() : [];
        $links  = [];
        foreach (array_diff_key($person->getGuardians(), $former) as $guardian) {
            $confirmed = $user->mayManagePersons() && strtolower((string) $guardian->getId()) !== strtolower((string) $user->getPersonId());
            if (!$confirmed) {
                $person->markGuardianUnconfirmed((string) $guardian->getId());
            }
            $links[] = [$guardian, $confirmed];
        }

        return $links;
    }

    /**
     * @param array<int, array{0: NaturalPerson, 1: bool}> $links Result of {@see newLinks()}, after storing.
     */
    private function recordLinks(AbstractPerson $person, array $links, User $user): void
    {
        foreach ($links as [$guardian, $confirmed]) {
            if ($person instanceof NaturalPerson) {
                $this->guardianLinks?->linked($person, $guardian, $user, $confirmed);
            }
        }
    }

    /**
     * Deletes a person together with its guardianships, its address and its
     * group memberships (`ON DELETE CASCADE`): `DELETE /api/persons/{id}`.
     *
     * Attendances and helper duties follow with the stories that introduce them.
     *
     * @param Request              $request    The request.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response An empty response.
     *
     * @throws HttpException When the person does not exist.
     */
    public function destroy(Request $request, array $parameters): Response
    {
        $this->requireManager();
        $id = (string) $parameters['id'];
        $this->loadPerson($id);

        // The entries in the team cash stay, without the person and its comments.
        $this->cash?->forgetPerson(strtolower($id));
        $this->personDao->delete($id);

        return Response::noContent();
    }

    /**
     * Replaces the guardians of a minor team member:
     * `PUT /api/persons/{id}/guardians`.
     *
     * @param Request              $request    Request with the array `guardianIds`.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The updated team member.
     *
     * @throws HttpException When the person is not a minor team member or a guardian is invalid.
     */
    public function updateGuardians(Request $request, array $parameters): Response
    {
        $user   = $this->requireManager();
        $id     = (string) $parameters['id'];
        $person = $this->loadPerson($id);

        if (!$person instanceof TeamMember) {
            throw HttpException::badRequest('Erziehungsberechtigte gibt es nur bei Teammitgliedern');
        }

        $existing = clone $person;
        $this->applyGuardians($person, $request->getBody());
        $person->assertValid();
        $this->assertPersonNumberFree($person);
        $newLinks = $this->newLinks($person, $existing, $user);
        $this->personDao->save($person);
        $this->recordLinks($person, $newLinks, $user);

        return Response::ok(['person' => $this->serialise($this->loadPerson($id), $user, true)]);
    }

    /**
     * Returns the values the forms offer: `GET /api/meta` (everybody who may capture persons).
     *
     * @return Response Person types and the age of majority.
     */
    public function meta(): Response
    {
        if (!$this->session->requireUser()->mayCapturePersons()) {
            throw HttpException::forbidden();
        }

        $personTypes = [];
        foreach (PersonType::cases() as $case) {
            $personTypes[] = ['value' => $case->value, 'label' => $case->label()];
        }

        return Response::ok([
            'personTypes'    => $personTypes,
            'ageOfMajority'  => NaturalPerson::AGE_OF_MAJORITY,
        ]);
    }

    /**
     * Checks that somebody who may read persons is logged in: admin and office read all, a coach the own
     * teams, finance the contact details of all.
     *
     * @return User The logged-in account.
     *
     * @throws HttpException When nobody is logged in or the person has no matching role.
     */
    private function requireReader(): User
    {
        $user = $this->session->requireUser();
        if (!$user->mayCapturePersons() && !$user->mayReadContacts()) {
            throw HttpException::forbidden();
        }

        return $user;
    }

    /**
     * Returns the ids of the persons that belong to a team of the coach in the current season.
     *
     * @param User $user The coach.
     *
     * @return array<int, string> Ids of the persons.
     */
    private function personIdsOfOwnTeams(User $user): array
    {
        $season = $this->reader?->currentSeason();
        $teams  = $this->reader?->coachedTeamIds((string) $user->getPersonId()) ?? [];
        if ($season === null || $teams === [] || $this->membershipDao === null) {
            return [];
        }
        $ids = [];
        foreach ($this->membershipDao->findByGroups($teams, $season->getId()) as $membership) {
            if ($membership->hasNotLeftOn()) {
                $ids[$membership->getPersonId()] = $membership->getPersonId();
            }
        }

        return array_values($ids);
    }

    /**
     * Lets a coach work only with persons of the own teams.
     *
     * @param User   $user The account.
     * @param string $id   Id of the person (UUID).
     *
     * @throws HttpException When a coach asks for a person outside the own teams.
     */
    private function assertOwnTeams(User $user, string $id): void
    {
        if (!$user->mayManagePersons() && !in_array($id, $this->personIdsOfOwnTeams($user), true)) {
            throw HttpException::forbidden();
        }
    }

    /**
     * Returns the team a coach captures a person for: it must be one of the own teams.
     *
     * @param User  $user   The coach.
     * @param mixed $teamId Id from the payload.
     *
     * @return \Clubhuesli\Model\Group The team.
     *
     * @throws ValidationException When there is no team or it is not one of the own teams.
     */
    private function ownTeamOf(User $user, mixed $teamId): \Clubhuesli\Model\Group
    {
        if (!is_string($teamId) || $teamId === '') {
            throw new ValidationException('teamId', 'Bitte ein Team wählen: Personen werden immer einem deiner Teams zugeordnet');
        }
        $own = array_map('strtolower', $this->reader?->coachedTeamIds((string) $user->getPersonId()) ?? []);
        if (!in_array(strtolower($teamId), $own, true)) {
            throw new ValidationException('teamId', 'Du kannst Personen nur deinen eigenen Teams zuordnen');
        }
        $team = $this->groupDao?->find($teamId);
        if ($team === null || !$team->isActive()) {
            throw new ValidationException('teamId', 'Das Team ist nicht verfügbar');
        }

        return $team;
    }

    /**
     * Assigns a newly captured person to the team as player in the current season. When this fails the
     * person is removed again, so that no person without team remains.
     *
     * @param AbstractPerson            $person The stored person.
     * @param \Clubhuesli\Model\Group $team   The team.
     *
     * @throws ValidationException When the assignment is invalid.
     */
    private function assignToTeam(AbstractPerson $person, \Clubhuesli\Model\Group $team): void
    {
        $season = $this->reader?->currentSeason();
        if ($season === null || $this->membershipDao === null) {
            $this->personDao->delete((string) $person->getId());
            throw new ValidationException('teamId', 'Es gibt keine aktuelle Saison');
        }
        $membership = new Membership();
        $membership->setGroupId((string) $team->getId());
        $membership->setPersonId((string) $person->getId());
        $membership->setSeasonId($season->getId());
        $membership->fillFromArray(['role' => 'PLAYER']);
        $errors = $membership->validateAgainst($team, $season, $person);
        if ($errors !== []) {
            $this->personDao->delete((string) $person->getId());
            throw ValidationException::fromErrors($errors);
        }
        $this->membershipDao->save($membership);
    }

    /**
     * Checks that somebody with the role admin or office is logged in.
     *
     * @return User The logged-in account.
     *
     * @throws HttpException When nobody is logged in or the role does not match.
     */
    private function requireManager(): User
    {
        return $this->session->requireRole([Role::ADMIN, Role::OFFICE]);
    }

    /**
     * Refuses a person number that belongs to another person.
     *
     * @param AbstractPerson $person The person about to be stored.
     *
     * @throws ValidationException When the number is taken.
     */
    private function assertPersonNumberFree(AbstractPerson $person): void
    {
        $number = $person->getPersonNumber();
        if ($number === null) {
            return;
        }
        $other = $this->personDao->findByPersonNumber($number);
        if ($other !== null && $other->getId() !== $person->getId()) {
            throw new ValidationException('personNumber', 'Diese Personennummer ist bereits vergeben');
        }
    }

    /**
     * Loads a person or fails.
     *
     * @param string $id Id of the person (UUID).
     *
     * @return AbstractPerson The person.
     *
     * @throws HttpException When the person does not exist.
     */
    private function loadPerson(string $id): AbstractPerson
    {
        $person = $this->personDao->find($id);
        if ($person === null) {
            throw HttpException::notFound('Person nicht gefunden');
        }

        return $person;
    }

    /**
     * Builds the matching model object from a payload.
     *
     * @param array<string, mixed> $body     Payload of the request.
     * @param PersonType|null      $expected Person type of an existing record, if any.
     *
     * @return AbstractPerson The filled person.
     *
     * @throws HttpException When the person type is unknown or would change.
     */
    private function createPerson(array $body, ?PersonType $expected = null): AbstractPerson
    {
        $personType = $this->parsePersonType(
            is_string($body['personType'] ?? null) ? $body['personType'] : null
        ) ?? $expected;

        if ($personType === null) {
            throw HttpException::badRequest('Bitte Personenart angeben (NATURAL oder LEGAL)');
        }
        if ($expected !== null && $personType !== $expected) {
            throw HttpException::badRequest('Die Personenart einer gespeicherten Person kann nicht geändert werden');
        }

        if ($personType === PersonType::LEGAL) {
            return LegalPerson::fromArray($body);
        }

        return filter_var($body['teamMember'] ?? false, FILTER_VALIDATE_BOOLEAN)
            ? TeamMember::fromArray($body)
            : NaturalPerson::fromArray($body);
    }

    /**
     * Applies the licence rule when capturing: a player needs a licence, chosen without a preselection; a coach
     * has none. A payload without `teamRole` (older clients) keeps whatever licence it states.
     *
     * @param AbstractPerson       $person The person about to be stored.
     * @param array<string, mixed> $body   Payload of the request.
     * @param User                 $user   The account that captures the person.
     *
     * @throws ValidationException When a player has no licence.
     */
    private function applyLicense(AbstractPerson $person, array $body, User $user): void
    {
        if (!$person instanceof TeamMember) {
            return;
        }
        $role = is_string($body['teamRole'] ?? null) ? strtoupper($body['teamRole']) : null;
        if ($role !== null && !in_array($role, ['PLAYER', 'COACH'], true)) {
            throw new ValidationException('teamRole', 'Bitte Spielerin oder Coach wählen');
        }
        if ($role === 'COACH') {
            $person->setLicense(null);

            return;
        }
        if ($role === 'PLAYER' && $person->getLicense() === null) {
            throw new ValidationException('licenseType', 'Bitte eine Lizenz wählen');
        }
        if ($person->getLicense() === License::ACTIVE && !$user->mayManagePersons()) {
            throw new ValidationException('licenseType', 'Bitte eine gültige Lizenz wählen');
        }
        if ($person->getLicense() !== null) {
            $person->stateLicenseBy((string) $user->getId());
        }
    }

    /**
     * Links the guardians named in the payload to a team member.
     *
     * The key `guardianIds` is optional: when it is absent the existing links
     * are kept.
     *
     * @param AbstractPerson       $person The person to link.
     * @param array<string, mixed> $body   Payload of the request.
     *
     * @throws HttpException When a guardian is unknown or not a natural person.
     */
    private function applyGuardians(AbstractPerson $person, array $body): void
    {
        if (!array_key_exists('guardianIds', $body)) {
            if ($person instanceof TeamMember && $person->getId() !== null && $person->isMinor()) {
                $person->setGuardians($this->personDao->findGuardiansOf($person->getId()));
            }

            return;
        }
        if (!$person instanceof TeamMember) {
            throw HttpException::badRequest('Erziehungsberechtigte gibt es nur bei Teammitgliedern');
        }
        if (!is_array($body['guardianIds'])) {
            throw HttpException::badRequest('«guardianIds» muss eine Liste von Personen-Ids sein');
        }

        $guardians = [];
        foreach ($body['guardianIds'] as $guardianId) {
            $guardian = is_string($guardianId) ? $this->personDao->find($guardianId) : null;
            if (!$guardian instanceof NaturalPerson) {
                throw HttpException::badRequest(
                    'Erziehungsberechtigte müssen erfasste natürliche Personen sein'
                );
            }
            $guardians[] = $guardian;
        }
        $person->setGuardians($guardians);
    }

    /**
     * Reads the guardians that are captured together with a team member (`newGuardians`).
     * Nothing is stored here. Entries without any value are ignored.
     *
     * @param AbstractPerson       $person The new or changed person.
     * @param array<string, mixed> $body   Payload of the request.
     *
     * @return array<int, NaturalPerson> The guardians: stored persons have an id, new ones none.
     *
     * @throws HttpException       When the list is malformed or the person is no team member.
     * @throws ValidationException When an entry is incomplete or invalid; the fields are named `newGuardians.{n}.{field}`.
     */
    private function draftGuardians(AbstractPerson $person, array $body): array
    {
        $entries = $body['newGuardians'] ?? [];
        if ($entries === []) {
            return [];
        }
        if (!is_array($entries)) {
            throw HttpException::badRequest('«newGuardians» muss eine Liste sein');
        }
        if (!$person instanceof TeamMember) {
            throw HttpException::badRequest('Erziehungsberechtigte gibt es nur bei Teammitgliedern');
        }

        $guardians = [];
        $errors    = [];
        foreach (array_values($entries) as $index => $entry) {
            if (!is_array($entry)) {
                throw HttpException::badRequest('«newGuardians» muss eine Liste sein');
            }
            $data = [];
            foreach (['firstName', 'lastName', 'email', 'phone'] as $key) {
                $data[$key] = is_string($entry[$key] ?? null) ? trim($entry[$key]) : '';
            }
            if (implode('', $data) === '') {
                continue;
            }
            try {
                $guardian = NaturalPerson::fromArray($data);
                $guardian->assertValid();
            } catch (ValidationException $exception) {
                foreach ($exception->getErrors() as $error) {
                    $errors[] = [
                        'field'   => "newGuardians.{$index}.{$error['field']}",
                        'message' => 'Erziehungsberechtigte: ' . $error['message'],
                    ];
                }
                continue;
            }
            $key             = mb_strtolower($guardian->getDisplayName() . '|' . $guardian->getEmail());
            $guardians[$key] = $this->findAdult($guardian) ?? $guardian;
        }
        if ($errors !== []) {
            throw ValidationException::fromErrors($errors);
        }

        return array_values($guardians);
    }

    /**
     * Links the entered guardians to the team member, so that it can be validated before anything is
     * stored. New guardians have no id yet; copies with a provisional one stand in for them.
     *
     * @param AbstractPerson            $person    The team member.
     * @param array<int, NaturalPerson> $guardians Result of {@see draftGuardians()}.
     *
     * @return array<int, NaturalPerson> The guardians linked before.
     *
     * @throws ValidationException When the team member is of full age.
     */
    private function attachDrafts(AbstractPerson $person, array $guardians): array
    {
        if (!$person instanceof TeamMember) {
            return [];
        }
        $linked = array_values($person->getGuardians());
        foreach ($guardians as $guardian) {
            $draft = clone $guardian;
            if ($draft->getId() === null) {
                $draft->setId(Uuid::generate());
            }
            $person->addGuardian($draft);
        }

        return $linked;
    }

    /**
     * Stores the new guardians and replaces the provisional links of the team member.
     *
     * @param AbstractPerson            $person    The team member; not stored here.
     * @param array<int, NaturalPerson> $linked    The guardians linked before.
     * @param array<int, NaturalPerson> $guardians The entered guardians.
     *
     * @return array<string, NaturalPerson> The newly stored guardians, keyed by their id.
     */
    private function saveNewGuardians(AbstractPerson $person, array $linked, array $guardians): array
    {
        if ($guardians === [] || !$person instanceof TeamMember) {
            return [];
        }
        $captured = [];
        foreach ($guardians as $guardian) {
            if ($guardian->getId() === null) {
                $this->personDao->save($guardian);
                $captured[(string) $guardian->getId()] = $guardian;
            }
        }
        $person->setGuardians([...$linked, ...$guardians]);

        return $captured;
    }

    /**
     * Adds the entered guardians to the answer (`guardians`), each new one with its invitation.
     *
     * @param array<string, mixed>         $payload   The answer so far.
     * @param array<int, NaturalPerson>    $guardians The entered guardians.
     * @param array<string, NaturalPerson> $captured  The newly stored ones, keyed by their id.
     * @param User                         $user      The account that captured them.
     *
     * @return array<string, mixed> The answer.
     */
    private function addGuardianResults(array $payload, array $guardians, array $captured, User $user): array
    {
        $payload['guardians'] = [];
        foreach ($guardians as $guardian) {
            // Only what the caller has just entered itself: no other data of a person linked by name and address.
            $data  = [
                'id'          => $guardian->getId(),
                'displayName' => $guardian->getDisplayName(),
                'email'       => $guardian->getEmail(),
            ];
            $isNew = isset($captured[(string) $guardian->getId()]);
            if (!$user->mayManagePersons()) {
                $payload['person']['guardians'] ??= [];
                $payload['person']['guardians'] = array_values(array_filter(
                    $payload['person']['guardians'],
                    static fn (array $known): bool => $known['id'] !== $data['id']
                ));
                $payload['person']['guardians'][] = $data;
            }
            $payload['guardians'][] = [
                'person'     => $data,
                'isNew'      => $isNew,
                // An existing person keeps its access: a new link would invalidate an open one.
                'invitation' => $isNew ? $this->invitations?->issueFor($guardian, $user) : null,
            ];
        }

        return $payload;
    }

    /**
     * Returns the stored adult with the same first name, last name and e-mail address.
     *
     * @param NaturalPerson $wanted The entered person.
     *
     * @return NaturalPerson|null The stored person, or null when there is none.
     */
    private function findAdult(NaturalPerson $wanted): ?NaturalPerson
    {
        $same = static fn (?string $a, ?string $b): bool => mb_strtolower((string) $a) === mb_strtolower((string) $b);
        foreach ($this->personDao->findAll(null, PersonType::NATURAL) as $person) {
            if ($person instanceof NaturalPerson && !$person->isMinor()
                && $same($person->getFirstName(), $wanted->getFirstName())
                && $same($person->getLastName(), $wanted->getLastName())
                && $same($person->getEmail(), $wanted->getEmail())
            ) {
                return $person;
            }
        }

        return null;
    }

    /**
     * Queues the mail to the office about a person that somebody else captured; bin/notify.php sends it.
     *
     * @param string $personId Id of the captured person.
     * @param User   $user     The account that captured it.
     */
    private function notifyOffice(string $personId, User $user): void
    {
        if ($user->hasRole(Role::OFFICE)) {
            return;
        }
        try {
            $this->notifications?->add($personId, PersonNotificationDao::KIND_PERSON_CREATED, (string) $user->getId());
        } catch (\Throwable $exception) {
            // The person is stored; a failed notification must never prevent capturing.
            error_log('Benachrichtigung der Geschäftsstelle nicht vorgemerkt: ' . $exception->getMessage());
        }
    }

    /**
     * Reads a person type from a string.
     *
     * @param string|null $value Raw value.
     *
     * @return PersonType|null The person type, or null when the value is empty.
     *
     * @throws HttpException When the value is not a known person type.
     */
    private function parsePersonType(?string $value): ?PersonType
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        $personType = PersonType::tryFrom(strtoupper(trim($value)));
        if ($personType === null) {
            throw HttpException::badRequest('Unbekannte Personenart');
        }

        return $personType;
    }

    /**
     * Returns what a coach sees of the guardians of a player: the names, so that nobody is entered twice.
     *
     * @param AbstractPerson $person The player.
     *
     * @return array{guardians?: array<int, array{id: string|null, displayName: string}>} The key is missing
     *     for persons without guardians.
     */
    private function guardianNames(AbstractPerson $person): array
    {
        if (!$person instanceof TeamMember || !$person->isMinor() || $person->getGuardians() === []) {
            return [];
        }

        return ['guardians' => array_values(array_map(
            static fn (NaturalPerson $guardian): array => ['id' => $guardian->getId(), 'displayName' => $guardian->getDisplayName()],
            $person->getGuardians()
        ))];
    }

    /**
     * Turns a person into the payload of the API.
     *
     * The social security number is particularly sensitive and is removed for
     * roles that may not see it. A coach and finance get their fields only; who has both
     * roles gets the coach fields for the persons of the own teams only.
     *
     * @param AbstractPerson $person     The person to serialise.
     * @param User           $user       The account asking for the data.
     * @param bool           $withDetail Whether to add the children of the person.
     * @param array<string, mixed>|null $own Ids of the persons of the own teams as keys, when already known.
     *
     * @return array<string, mixed> The payload.
     */
    private function serialise(AbstractPerson $person, User $user, bool $withDetail = false, ?array $own = null): array
    {
        $data = $person->toArray();
        if (!$user->mayManagePersons()) {
            if (!$user->mayReadContacts()) {
                return array_intersect_key($data, array_flip(self::COACH_FIELDS))
                    + ($withDetail ? $this->guardianNames($person) : []);
            }
            $fields = self::FINANCE_FIELDS;
            $own ??= array_flip($this->personIdsOfOwnTeams($user));
            $coached = $user->mayCapturePersons() && isset($own[$person->getId()]);
            if ($coached) {
                $fields = [...$fields, ...self::COACH_FIELDS];
            }

            return array_intersect_key($data, array_flip($fields))
                + ($coached && $withDetail ? $this->guardianNames($person) : []);
        }

        // Sex, nationality and mother tongue are treated like the AHV number.
        if (!$user->maySeeAhvNumber()) {
            unset($data['ahvNumber'], $data['sex'], $data['nationality'], $data['motherTongue']);
        }
        if ($withDetail && $person instanceof TeamMember && $person->getId() !== null) {
            $data['unconfirmedGuardianIds'] = $this->personDao->findUnconfirmedGuardianIds($person->getId());
        }
        if ($withDetail && $person instanceof NaturalPerson && $person->getId() !== null) {
            $data['children'] = $this->personDao->findChildrenOf($person->getId());
        }

        return $data;
    }
}
