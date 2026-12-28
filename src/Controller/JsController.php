<?php

declare(strict_types=1);

namespace Clubhuesli\Controller;

use Clubhuesli\Dao\GroupDao;
use Clubhuesli\Dao\JsOfferDao;
use Clubhuesli\Dao\MembershipDao;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Dao\SeasonDao;
use Clubhuesli\Http\HttpException;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\Group;
use Clubhuesli\Model\GroupType;
use Clubhuesli\Model\JsOffer;
use Clubhuesli\Model\Role;
use Clubhuesli\Model\TeamMember;
use Clubhuesli\Model\User;
use Clubhuesli\Service\JsCourseMembers;
use Clubhuesli\Service\SensitiveData;
use Clubhuesli\Validation\ValidationException;
use DateTimeImmutable;
use DateTimeZone;

/**
 * REST endpoints of the «J+S Anmeldung». Only the J+S coordinator and the admin may use them.
 *
 * They give access to the persons of the teams of an offer only, with name, birth date, address,
 * contact details, AHV and J+S number; AHV and J+S number are the only values that can be changed.
 */
final class JsController
{
    public function __construct(
        private readonly JsOfferDao $offerDao,
        private readonly SeasonDao $seasonDao,
        private readonly GroupDao $groupDao,
        private readonly MembershipDao $membershipDao,
        private readonly PersonDao $personDao,
        private readonly Session $session,
        private readonly SensitiveData $sensitiveData,
    ) {
    }

    /**
     * Lists the offers: `GET /api/js/offers`.
     *
     * @return Response The offers.
     */
    public function index(): Response
    {
        $this->requireCoordinator();

        return Response::ok(['offers' => array_map(fn (JsOffer $offer): array => $this->serialise($offer), $this->offerDao->findAll())]);
    }

    /**
     * Returns what the form of an offer offers to choose: `GET /api/js/options`.
     *
     * @return Response Seasons, active teams and user groups.
     */
    public function options(): Response
    {
        $this->requireCoordinator();
        $teams = array_filter(
            $this->groupDao->findAll(),
            static fn (Group $group): bool => $group->getGroupType() === GroupType::TEAM && $group->isActive()
        );

        return Response::ok([
            'seasons'    => array_map(static fn ($season): array => $season->toArray(), $this->seasonDao->findAll()),
            'teams'      => array_values(array_map(static fn (Group $group): array => ['id' => $group->getId(), 'name' => $group->getName()], $teams)),
            'userGroups' => JsOffer::USER_GROUPS,
        ]);
    }

    /**
     * Returns an offer with its courses and their persons: `GET /api/js/offers/{id}`.
     *
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The offer.
     */
    public function show(array $parameters): Response
    {
        $this->requireCoordinator();

        return Response::ok(['offer' => $this->serialise($this->load($parameters['id']), true)]);
    }

    /**
     * Creates an offer in preparation: `POST /api/js/offers`.
     *
     * @param Request $request Payload, see {@see JsOffer::fillFromArray()}.
     *
     * @return Response The offer.
     */
    public function store(Request $request): Response
    {
        $this->requireCoordinator();
        $offer = new JsOffer();
        $this->fill($offer, $request->getBody());
        $this->offerDao->save($offer);

        return Response::created(['offer' => $this->serialise($offer, true)]);
    }

    /**
     * Changes an offer that is not closed: `PUT /api/js/offers/{id}`.
     *
     * @param Request               $request    Payload, see {@see JsOffer::fillFromArray()}.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The offer.
     */
    public function update(Request $request, array $parameters): Response
    {
        $this->requireCoordinator();
        $offer = $this->loadOpen($parameters['id']);
        $this->fill($offer, $request->getBody());
        $this->offerDao->save($offer);

        return Response::ok(['offer' => $this->serialise($offer, true)]);
    }

    /**
     * Deletes an offer in preparation: `DELETE /api/js/offers/{id}`.
     *
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response An empty response.
     */
    public function destroy(array $parameters): Response
    {
        $this->requireCoordinator();
        $offer = $this->load($parameters['id']);
        if ($offer->status !== JsOffer::PREPARATION) {
            throw new HttpException(409, 'Ein angemeldetes Angebot kann nicht gelöscht werden');
        }
        $this->offerDao->delete((string) $offer->id);

        return Response::noContent();
    }

    /**
     * Marks an offer as registered in the NDS: `POST /api/js/offers/{id}/register`.
     *
     * @param Request               $request    Payload with `offerNumber`.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The offer.
     */
    public function register(Request $request, array $parameters): Response
    {
        $user  = $this->requireCoordinator();
        $offer = $this->load($parameters['id']);
        if ($offer->status !== JsOffer::PREPARATION) {
            throw new HttpException(409, 'Das Angebot ist bereits angemeldet');
        }
        $number = is_scalar($request->getBody()['offerNumber'] ?? null) ? trim((string) $request->getBody()['offerNumber']) : '';
        if ($number === '' || mb_strlen($number) > 30) {
            throw new ValidationException('offerNumber', 'Bitte die Angebotsnummer der NDS erfassen (höchstens 30 Zeichen)');
        }
        $offer->offerNumber  = $number;
        $offer->status       = JsOffer::REGISTERED;
        $offer->registeredAt = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $offer->registeredBy = $user->getPersonId();
        $this->offerDao->save($offer);

        return Response::ok(['offer' => $this->serialise($offer, true)]);
    }

    /**
     * Leaves a person out of a course or takes it in again:
     * `PUT /api/js/offers/{id}/courses/{teamId}/persons/{personId}`.
     *
     * @param Request               $request    Payload with the boolean `included`.
     * @param array<string, string> $parameters Route parameters.
     *
     * @return Response The offer.
     */
    public function include(Request $request, array $parameters): Response
    {
        $this->requireCoordinator();
        $offer    = $this->loadOpen($parameters['id']);
        $teamId   = strtolower($parameters['teamId']);
        $personId = strtolower($parameters['personId']);
        if (!in_array($teamId, $offer->teamIds, true) || !isset(JsCourseMembers::of($this->membershipDao, $offer, $teamId)[$personId])) {
            throw HttpException::notFound('Die Person gehört nicht zu diesem Kurs');
        }
        $included = filter_var($request->getBody()['included'] ?? null, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($included === null) {
            throw new ValidationException('included', '«included» muss true oder false sein');
        }
        $this->offerDao->setIncluded((string) $offer->id, $teamId, $personId, $included);

        return Response::ok(['offer' => $this->serialise($offer, true)]);
    }

    /**
     * Returns a person of a team of an offer: `GET /api/js/persons/{id}`.
     *
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The person.
     */
    public function person(array $parameters): Response
    {
        $this->requireCoordinator();

        return Response::ok(['person' => $this->serialisePerson($this->loadCoursePerson($parameters['id']))]);
    }

    /**
     * Stores what the NDS needs of a person of a team of an offer: `PUT /api/js/persons/{id}`.
     * Every other value of the payload is ignored.
     *
     * @param Request               $request    Payload with `ahvNumber`, `jsNumber`, `sex`, `nationality` and `motherTongue`.
     * @param array<string, string> $parameters Route parameters with the key `id`.
     *
     * @return Response The person.
     */
    public function updatePerson(Request $request, array $parameters): Response
    {
        $this->requireCoordinator();
        $person = $this->loadCoursePerson($parameters['id']);
        $body   = $request->getBody();
        $before = SensitiveData::values($person);
        if (array_key_exists('ahvNumber', $body)) {
            $person->setAhvNumber(is_string($body['ahvNumber']) ? $body['ahvNumber'] : null);
        }
        if (array_key_exists('jsNumber', $body)) {
            $person->setJsNumber(is_string($body['jsNumber']) ? $body['jsNumber'] : null);
        }
        foreach (['sex' => $person->setSex(...), 'nationality' => $person->setNationality(...), 'motherTongue' => $person->setMotherTongue(...)] as $field => $setter) {
            if (array_key_exists($field, $body)) {
                $setter(is_string($body[$field]) ? $body[$field] : null);
            }
        }
        $this->personDao->save($person);
        $this->sensitiveData->record($before, $person, $this->session->requireUser());

        return Response::ok(['person' => $this->serialisePerson($person)]);
    }

    /**
     * Fills an offer and checks what needs the database.
     *
     * @param array<string, mixed> $body Payload of the request.
     */
    private function fill(JsOffer $offer, array $body): void
    {
        $offer->fillFromArray($body);
        if ($this->seasonDao->find($offer->seasonId) === null) {
            throw new ValidationException('seasonId', 'Bitte eine Saison wählen');
        }
        foreach ($offer->teamIds as $teamId) {
            if ($this->groupDao->find($teamId)?->getGroupType() !== GroupType::TEAM) {
                throw new ValidationException('teamIds', 'Kurse sind nur für Teams möglich');
            }
        }
    }

    /**
     * @return array<string, mixed> The offer, with the persons of the courses when detailed.
     */
    private function serialise(JsOffer $offer, bool $detail = false): array
    {
        $data = [
            'id'           => $offer->id,
            'name'         => $offer->name,
            'seasonId'     => $offer->seasonId,
            'seasonName'   => $this->seasonDao->find($offer->seasonId)?->getName(),
            'startDate'    => $offer->startDate,
            'endDate'      => $offer->endDate,
            'userGroup'    => $offer->userGroup,
            'offerNumber'  => $offer->offerNumber,
            'status'       => $offer->status,
            'urgent'       => $offer->isUrgent(),
            'registeredAt' => $offer->registeredAt === null ? null : str_replace(' ', 'T', $offer->registeredAt) . 'Z',
            'registeredBy' => $offer->registeredBy === null ? null : $this->personDao->find($offer->registeredBy)?->getDisplayName(),
            'teamIds'      => $offer->teamIds,
            'closedAt'     => $offer->closedAt === null ? null : str_replace(' ', 'T', $offer->closedAt) . 'Z',
            'closedBy'     => $offer->closedBy === null ? null : $this->personDao->find($offer->closedBy)?->getDisplayName(),
        ];
        if (!$detail) {
            return $data;
        }

        $data['courses'] = [];
        foreach ($offer->teamIds as $teamId) {
            $excluded = array_flip($this->offerDao->findExcluded((string) $offer->id, $teamId));
            $course   = ['teamId' => $teamId, 'name' => $this->groupDao->find($teamId)?->getName(), 'leaders' => [], 'participants' => []];
            foreach (JsCourseMembers::of($this->membershipDao, $offer, $teamId) as $personId => $leader) {
                $person = $this->personDao->find($personId);
                if (!$person instanceof TeamMember) {
                    continue;
                }
                $course[$leader ? 'leaders' : 'participants'][] = [
                    'id'          => $personId,
                    'displayName' => $person->getDisplayName(),
                    'included'    => !isset($excluded[$personId]),
                    'missing'     => self::missing($person),
                ];
            }
            foreach (['leaders', 'participants'] as $key) {
                usort($course[$key], static fn (array $a, array $b): int => strnatcasecmp($a['displayName'], $b['displayName']));
            }
            $data['courses'][] = $course;
        }
        usort($data['courses'], static fn (array $a, array $b): int => strnatcasecmp((string) $a['name'], (string) $b['name']));

        return $data;
    }

    /**
     * @return array<int, string> Labels of the values the NDS needs and that are missing.
     */
    private static function missing(TeamMember $person): array
    {
        $values = [
            'J+S-Nummer'   => $person->getJsNumber(),
            'AHV-Nummer'   => $person->getAhvNumber(),
            'Geburtsdatum' => $person->getBirthDate(),
            'Adresse'      => $person->getAddress() !== null && $person->getZip() !== null && $person->getCity() !== null ? true : null,
            'Geschlecht'   => $person->getSex(),
            'Nationalität' => $person->getNationality(),
            'Muttersprache' => $person->getMotherTongue(),
        ];

        return array_keys(array_filter($values, static fn (mixed $value): bool => $value === null));
    }

    /**
     * @return array<string, mixed> What the J+S coordinator sees of a person, nothing else.
     */
    private function serialisePerson(TeamMember $person): array
    {
        $keys = ['id', 'displayName', 'firstName', 'lastName', 'birthDate', 'address', 'zip', 'city', 'country', 'email', 'contactEmail', 'phone', 'ahvNumber', 'jsNumber', 'sex', 'nationality', 'motherTongue'];

        return array_intersect_key($person->toArray(), array_flip($keys)) + ['missing' => self::missing($person)];
    }

    /**
     * Loads a person that belongs to a team of an offer; everybody else is refused, without telling
     * whether the person exists.
     */
    private function loadCoursePerson(string $id): TeamMember
    {
        $id = strtolower($id);
        foreach ($this->offerDao->findAll() as $offer) {
            foreach ($offer->teamIds as $teamId) {
                if (isset(JsCourseMembers::of($this->membershipDao, $offer, $teamId)[$id])) {
                    $person = $this->personDao->find($id);
                    if ($person instanceof TeamMember) {
                        return $person;
                    }
                }
            }
        }
        throw HttpException::forbidden();
    }

    private function load(string $id): JsOffer
    {
        return $this->offerDao->find(strtolower($id)) ?? throw HttpException::notFound('Angebot nicht gefunden');
    }

    private function loadOpen(string $id): JsOffer
    {
        $offer = $this->load($id);
        if ($offer->status === JsOffer::CLOSED) {
            throw new HttpException(409, 'Das Angebot ist abgeschlossen');
        }

        return $offer;
    }

    private function requireCoordinator(): User
    {
        return $this->session->requireRole([Role::ADMIN, Role::JS_COORDINATOR]);
    }
}
