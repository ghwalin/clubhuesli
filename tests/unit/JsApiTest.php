<?php

declare(strict_types=1);

namespace Clubhuesli\Tests;

use Clubhuesli\Http\ApiKernel;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\Role;
use Clubhuesli\Tests\Fake\InMemoryAccountTokenDao;
use Clubhuesli\Tests\Fake\InMemoryGroupDao;
use Clubhuesli\Tests\Fake\InMemoryJsOfferDao;
use Clubhuesli\Tests\Fake\InMemoryMembershipDao;
use Clubhuesli\Tests\Fake\InMemoryPersonDao;
use Clubhuesli\Tests\Fake\InMemorySeasonDao;
use Clubhuesli\Tests\Fake\InMemoryUserDao;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/**
 * The stories «J+S Anmeldung», «J+S Anwesenheitskontrolle» and «J+S Abschluss».
 */
final class JsApiTest extends TestCase
{
    private InMemoryUserDao $userDao;

    private InMemoryJsOfferDao $offerDao;

    private InMemoryPersonDao $personDao;

    private \Clubhuesli\Tests\Fake\InMemoryTeamEventDao $eventDao;

    private Session $session;

    private ApiKernel $kernel;

    private int $seasonId;

    private string $teamId;

    private string $playerId;

    private string $coachId;

    private string $outsiderId;

    /**
     * As admin: a season, a team with a coach and a player, and a person outside of it.
     */
    protected function setUp(): void
    {
        $this->userDao = new InMemoryUserDao();
        $this->session = new Session($this->userDao);
        $this->session->login($this->userDao->getUser());
        $this->kernel = new ApiKernel(
            $this->personDao = new InMemoryPersonDao(),
            $this->userDao,
            $this->session,
            new InMemorySeasonDao(),
            new InMemoryGroupDao(),
            new InMemoryMembershipDao(),
            accountTokenDao: new InMemoryAccountTokenDao(),
            personNotificationDao: new \Clubhuesli\Tests\Fake\InMemoryPersonNotificationDao(),
            auditLogDao: new \Clubhuesli\Tests\Fake\InMemoryAuditLogDao(),
            registrationDao: new \Clubhuesli\Tests\Fake\InMemoryRegistrationDao(),
            authChallengeDao: new \Clubhuesli\Tests\Fake\InMemoryAuthChallengeDao(),
            refreshTokenDao: new \Clubhuesli\Tests\Fake\InMemoryRefreshTokenDao(),
            eventDao: $this->eventDao = new \Clubhuesli\Tests\Fake\InMemoryTeamEventDao(),
            participationDao: new \Clubhuesli\Tests\Fake\InMemoryParticipationDao(),
            cashDao: new \Clubhuesli\Tests\Fake\InMemoryCashDao(),
            jsOfferDao: $this->offerDao = new InMemoryJsOfferDao(),
            jsAttendanceDao: new \Clubhuesli\Tests\Fake\InMemoryJsAttendanceDao()
        );

        $this->seasonId = $this->send('POST', '/seasons', [
            'name' => 'Aktuell', 'startDate' => $this->day('-100 days'), 'endDate' => $this->day('+200 days'),
        ])->getData()['season']['id'];
        $this->teamId     = $this->send('POST', '/groups', ['name' => 'U12', 'groupType' => 'TEAM'])->getData()['group']['id'];
        $this->playerId   = $this->person('Lea', 'Meier', '-10 years');
        $this->coachId    = $this->person('Carla', 'Coach', '-30 years');
        $this->outsiderId = $this->person('Otto', 'Aussen', '-30 years');
        foreach ([$this->playerId => 'PLAYER', $this->coachId => 'COACH'] as $personId => $role) {
            self::assertSame(201, $this->send('POST', '/memberships', [
                'groupId' => $this->teamId, 'personId' => $personId, 'seasonId' => $this->seasonId, 'role' => $role,
            ])->getStatus());
        }
    }

    public function testAnOfferIsCreatedInPreparationWithLeadersParticipantsAndMissingValues(): void
    {
        $this->loginAs(Role::JS_COORDINATOR);
        $response = $this->send('POST', '/js/offers', $this->offer());

        self::assertSame(201, $response->getStatus());
        $offer = $response->getData()['offer'];
        self::assertSame('preparation', $offer['status']);
        self::assertFalse($offer['urgent']);
        self::assertSame(['Carla Coach'], array_column($offer['courses'][0]['leaders'], 'displayName'));
        self::assertSame(['Lea Meier'], array_column($offer['courses'][0]['participants'], 'displayName'));
        self::assertSame(['J+S-Nummer', 'AHV-Nummer', 'Adresse', 'Geschlecht', 'Nationalität', 'Muttersprache'], $offer['courses'][0]['participants'][0]['missing']);
    }

    public function testInvalidOffersAreRefused(): void
    {
        foreach ([
            'name'      => ['name' => ''],
            'endDate'   => ['endDate' => $this->day('+10 days')],
            'userGroup' => ['userGroup' => 9],
            'teamIds'   => ['teamIds' => []],
            'seasonId'  => ['seasonId' => 999],
        ] as $field => $change) {
            $response = $this->send('POST', '/js/offers', $change + $this->offer());
            self::assertSame(422, $response->getStatus(), $field);
            self::assertSame($field, $response->getData()['errors'][0]['field']);
        }
    }

    public function testAPersonCanBeLeftOutOfACourse(): void
    {
        $id   = $this->create();
        $path = "/js/offers/{$id}/courses/{$this->teamId}/persons/";

        $offer = $this->send('PUT', $path . $this->playerId, ['included' => false])->getData()['offer'];
        self::assertFalse($offer['courses'][0]['participants'][0]['included']);
        $offer = $this->send('PUT', $path . $this->playerId, ['included' => true])->getData()['offer'];
        self::assertTrue($offer['courses'][0]['participants'][0]['included']);
        self::assertSame(404, $this->send('PUT', $path . $this->outsiderId, ['included' => false])->getStatus());
    }

    public function testRegisteringRecordsNumberDateAndPerson(): void
    {
        $id = $this->create(['startDate' => $this->day('+10 days')]);
        self::assertTrue($this->send('GET', "/js/offers/{$id}")->getData()['offer']['urgent']);
        self::assertSame(422, $this->send('POST', "/js/offers/{$id}/register", ['offerNumber' => ' '])->getStatus());

        $offer = $this->send('POST', "/js/offers/{$id}/register", ['offerNumber' => 'A-123'])->getData()['offer'];
        self::assertSame(['registered', 'A-123', false], [$offer['status'], $offer['offerNumber'], $offer['urgent']]);
        self::assertNotNull($offer['registeredAt']);
        self::assertSame(409, $this->send('POST', "/js/offers/{$id}/register", ['offerNumber' => 'B'])->getStatus());
        self::assertSame(409, $this->send('DELETE', "/js/offers/{$id}")->getStatus());
        self::assertSame(409, $this->send('DELETE', "/seasons/{$this->seasonId}")->getStatus());
    }

    public function testAStatusIsChangedAfterTheEvent(): void
    {
        $event = $this->training('-3 days');
        $this->loginAsCoach();
        $data = $this->send('PUT', "/events/{$event}/participations/{$this->playerId}", ['status' => 'attending'])->getData();

        self::assertSame(1, $data['counts']['attending']);
        self::assertSame('Carla Coach', $data['players'][0]['answeredBy']);
        self::assertFalse($data['players'][0]['answeredByGuardian']);
        self::assertNull($data['awk'], 'no offer covers the team');
        self::assertSame(1, $this->send('PUT', "/events/{$event}/participations/{$this->coachId}", ['status' => 'absent'])->getData()['coachCounts']['absent']);
        self::assertSame(404, $this->send('PUT', "/events/{$event}/participations/{$this->outsiderId}", ['status' => 'absent'])->getStatus());
        self::assertSame(422, $this->send('PUT', "/events/{$event}/participations/{$this->playerId}", ['status' => 'x'])->getStatus());

        $data = $this->send('POST', "/events/{$event}/awk", ['present' => [$this->playerId]])->getData();
        self::assertSame([1, 1], [$data['counts']['attending'], $data['coachCounts']['absent']]);
        self::assertSame('Carla Coach', $data['attendance']['confirmedBy']);
        self::assertNull($data['awk']);
        self::assertSame(200, $this->send('PUT', "/events/{$event}/participations/{$this->playerId}", ['status' => 'absent'])->getStatus());
        self::assertSame(409, $this->send('DELETE', "/events/{$event}")->getStatus());
        self::assertSame(409, $this->send('POST', '/events/' . $this->training('+3 days') . '/awk', ['present' => []])->getStatus());

        // With an offer added later the control is open again: the duration is missing.
        $this->loginAs(Role::ADMIN);
        $this->create(['startDate' => $this->day('-30 days')]);
        $this->loginAsCoach();
        self::assertFalse($this->send('GET', '/awk')->getData()['events'][0]['confirmed']);
        self::assertNull($this->send('GET', "/events/{$event}/participations")->getData()['attendance']['confirmedAt']);

        $this->loginAsCoach($this->outsiderId);
        self::assertSame(403, $this->send('PUT', "/events/{$event}/participations/{$this->playerId}", ['status' => 'absent'])->getStatus());
    }

    public function testTheAttendanceOfACourseIsConfirmed(): void
    {
        $this->create(['startDate' => $this->day('-30 days')]);
        $event = $this->training('-3 days');
        $this->loginAsCoach();
        self::assertCount(1, $this->send('GET', '/awk')->getData()['events']);
        $awk = $this->send('GET', "/events/{$event}/participations")->getData()['awk'];
        self::assertSame(['training', '18:00', 90, 'Halle', null], [$awk['activityType'], $awk['startTime'], $awk['duration'], $awk['location'], $this->send('GET', "/events/{$event}/participations")->getData()['attendance']['confirmedAt']]);
        self::assertSame(422, $this->send('POST', "/events/{$event}/awk", ['present' => [], 'duration' => 0])->getStatus());

        $data = $this->send('POST', "/events/{$event}/awk", [
            'present' => [$this->coachId], 'startTime' => '18:15', 'duration' => 75, 'location' => 'Halle 2',
        ])->getData();
        self::assertSame([1, 1], [$data['counts']['absent'], $data['coachCounts']['attending']]);
        self::assertSame(['18:15', 75, 'Halle 2', 'Carla Coach'], [$data['awk']['startTime'], $data['awk']['duration'], $data['awk']['location'], $data['attendance']['confirmedBy']]);
        self::assertNotNull($data['attendance']['confirmedAt']);
        self::assertSame([], $this->send('GET', '/awk')->getData()['events']);
        self::assertCount(1, $this->kernel->handle(Request::create('GET', '/awk', [], ['filter' => 'all']))->getData()['events']);
    }

    public function testJsCoordinationSeesNoReasonsAndAClosedOfferIsReadOnly(): void
    {
        $offerId = $this->create(['startDate' => $this->day('-30 days')]);
        $event   = $this->training('+3 days');
        $this->loginAsCoach();
        self::assertSame(200, $this->send('PUT', "/events/{$event}/participation", ['status' => 'absent', 'reason' => 'sick'])->getStatus());
        self::assertSame('sick', $this->send('GET', "/events/{$event}/participations")->getData()['coaches'][0]['reason']);
        self::assertSame(409, $this->send('POST', "/events/{$event}/awk", ['present' => [], 'startTime' => '18:00', 'duration' => 90, 'location' => 'Halle'])->getStatus());

        $this->loginAs(Role::JS_COORDINATOR);
        $data = $this->send('GET', "/events/{$event}/participations")->getData();
        self::assertArrayNotHasKey('reason', $data['coaches'][0]);

        $offer         = $this->offerDao->find($offerId);
        $offer->status = \Clubhuesli\Model\JsOffer::CLOSED;
        $this->offerDao->save($offer);
        self::assertFalse($this->send('GET', "/events/{$event}/participations")->getData()['canEdit']);
        self::assertSame(409, $this->send('PUT', "/events/{$event}/participations/{$this->playerId}", ['status' => 'attending'])->getStatus());
    }

    public function testAnEventOfACourseTeamBecomesATrainingDay(): void
    {
        $this->create(['startDate' => $this->day('-30 days')]);
        $outing = new \Clubhuesli\Model\TeamEvent();
        $outing->setTeamId($this->teamId);
        $outing->setKind(\Clubhuesli\Model\EventKind::EVENT);
        $outing->fillFromArray(['title' => 'Trainingsweekend', 'date' => $this->day('-2 days'), 'startTime' => '09:00', 'endTime' => '16:00', 'location' => 'Halle']);
        $event = $this->eventDao->save($outing);

        $this->loginAs(Role::JS_COORDINATOR);
        $list = $this->send('GET', '/awk')->getData();
        self::assertSame([0, 1], [count($list['events']), count($list['outings'])]);
        self::assertSame(200, $this->send('PUT', "/events/{$event}/training-day", ['trainingDay' => true])->getStatus());
        self::assertSame('training_day', $this->send('GET', '/awk')->getData()['events'][0]['activityType']);
        $this->loginAsCoach();
        $listed = $this->send('GET', "/teams/{$this->teamId}/events")->getData()['events'];
        self::assertTrue($listed[0]['trainingDay']);
        $data = $this->send('POST', "/events/{$event}/awk", ['present' => [$this->playerId], 'duration' => 300])->getData();
        self::assertSame(1, $data['counts']['attending']);
    }

    public function testTheCoordinationPlansTheTeamsOfAnOpenOfferAndCorrectsTheAnswers(): void
    {
        $body = ['kind' => 'training', 'date' => $this->day('+3 days'), 'startTime' => '18:00', 'endTime' => '19:30', 'location' => 'Halle'];
        $path = "/teams/{$this->teamId}/events";

        $this->loginAs(Role::JS_COORDINATOR);
        self::assertSame(403, $this->send('POST', $path, $body)->getStatus(), 'no offer yet');

        $this->loginAs(Role::ADMIN);
        $this->create(['startDate' => $this->day('-30 days')]);
        $past = $this->training('-2 days');

        $this->loginAs(Role::JS_COORDINATOR);
        $created = $this->send('POST', $path, $body);
        self::assertSame(201, $created->getStatus(), (string) json_encode($created->getData()));
        self::assertTrue($this->send('GET', $path)->getData()['canEdit']);
        $event = $created->getData()['events'][0]['id'];
        self::assertSame(200, $this->send('PATCH', "/events/{$event}", ['location' => 'Aula'])->getStatus());
        self::assertSame(200, $this->send('POST', "/events/{$event}/cancel")->getStatus());
        self::assertSame(200, $this->send('PUT', "/events/{$past}/participations/{$this->playerId}", ['status' => 'absent'])->getStatus());
    }

    public function testPastTrainingsAreRecordedUntilTheOfferIsClosed(): void
    {
        $this->create(['startDate' => $this->day('-30 days')]);
        $path = "/teams/{$this->teamId}/events";
        $body = ['kind' => 'training', 'date' => $this->day('-3 days'), 'startTime' => '18:00', 'endTime' => '19:30', 'location' => 'Halle'];

        $this->loginAs(Role::JS_COORDINATOR);
        self::assertSame(201, $this->send('POST', $path, $body)->getStatus());
        $this->loginAsCoach();
        self::assertSame(201, $this->send('POST', $path, $body)->getStatus());

        $offer         = $this->offerDao->findAll()[0];
        $offer->status = \Clubhuesli\Model\JsOffer::CLOSED;
        $this->offerDao->save($offer);

        $refused = $this->send('POST', $path, $body);
        self::assertSame('Für diesen Zeitraum ist das J+S-Angebot abgeschlossen', $refused->getData()['errors'][0]['message'] ?? null);
    }

    public function testAPastTrainingIsDeletedUnlessTheAttendanceIsConfirmed(): void
    {
        $this->create(['startDate' => $this->day('-30 days')]);
        $wrong     = $this->training('-3 days');
        $confirmed = $this->training('-2 days');

        $this->loginAsCoach();
        self::assertSame(200, $this->send('PUT', "/events/{$wrong}/participations/{$this->playerId}", ['status' => 'absent'])->getStatus());
        self::assertSame(204, $this->send('DELETE', "/events/{$wrong}")->getStatus());
        self::assertNull($this->eventDao->find($wrong));

        $this->confirm($confirmed, 90);
        $this->loginAsCoach();
        self::assertSame(409, $this->send('DELETE', "/events/{$confirmed}")->getStatus());

        $open          = $this->training('-4 days');
        $offer         = $this->offerDao->findAll()[0];
        $offer->status = \Clubhuesli\Model\JsOffer::CLOSED;
        $this->offerDao->save($offer);
        self::assertSame(409, $this->send('DELETE', "/events/{$open}")->getStatus());
    }

    public function testTheCheckShowsWhatIsMissingAndBlocksTheExport(): void
    {
        $id     = $this->create(['startDate' => $this->day('-30 days')]);
        $event  = $this->training('-3 days');
        $export = "/js/offers/{$id}/courses/{$this->teamId}/attendance.csv";

        $course = $this->send('GET', "/js/offers/{$id}/check")->getData()['courses'][0];
        self::assertSame([1, 1, false], [$course['activities'], count($course['missing']), $course['complete']]);
        self::assertSame(409, $this->send('GET', $export)->getStatus());
        $activities = "/js/offers/{$id}/courses/{$this->teamId}/activities.csv";
        self::assertSame(409, $this->send('GET', $activities)->getStatus(), 'a partial file would delete activities in the NDS');

        $this->confirm($event, 100);
        $course = $this->send('GET', "/js/offers/{$id}/check")->getData()['courses'][0];
        self::assertStringContainsString('Unzulässige Dauer 100', $course['invalid'][0]['message']);

        $this->confirm($event, 90);
        $course = $this->send('GET', "/js/offers/{$id}/check")->getData()['courses'][0];
        self::assertSame(['Carla Coach', 'Lea Meier'], array_column($course['withoutNumber'], 'displayName'));
        $response = $this->send('GET', $export);
        self::assertSame(409, $response->getStatus());
        self::assertStringContainsString('Lea Meier', $response->getData()['error']);
        self::assertSame(200, $this->send('GET', $activities)->getStatus(), 'activities need no person numbers');
    }

    public function testAttendanceAndPersonsAreExported(): void
    {
        $id    = $this->create(['startDate' => $this->day('-30 days')]);
        $event = $this->training('-3 days');
        $this->confirm($event, 90);
        $persons = "/js/offers/{$id}/courses/{$this->teamId}/persons.csv";
        $response = $this->send('GET', $persons);
        self::assertSame(409, $response->getStatus());
        self::assertStringContainsString('Geschlecht', $response->getData()['error']);

        foreach ([$this->coachId => ['111', '756.1234.5678.97'], $this->playerId => ['222', '756.9217.0769.85']] as $personId => [$number, $ahv]) {
            self::assertSame(200, $this->send('PUT', "/js/persons/{$personId}", [
                'jsNumber' => $number, 'ahvNumber' => $ahv, 'sex' => 'w', 'nationality' => 'CH', 'motherTongue' => 'DE',
            ])->getStatus());
            $person = $this->personDao->find($personId);
            $person->setAddress('Blumenweg 3a');
            $person->setZip('4512');
            $person->setCity('Bellach');
            $this->personDao->save($person);
        }
        self::assertSame(422, $this->send('PUT', "/js/persons/{$this->playerId}", ['sex' => 'x'])->getStatus());

        $date  = (new DateTimeImmutable($this->day('-3 days')))->format('d.m.Y');
        $activities = explode("\r\n", trim($this->send('GET', "/js/offers/{$id}/courses/{$this->teamId}/activities.csv")->getData()));
        self::assertSame(["\xEF\xBB\xBFAKTIVITAETSTYP;DATUM;ZEIT;DAUER;ORT;FOKUS", "Training;{$date};18:00;90;Halle;"], $activities);
        $lines = explode("\r\n", trim($this->send('GET', "/js/offers/{$id}/courses/{$this->teamId}/attendance.csv")->getData()));
        self::assertSame("\xEF\xBB\xBFPERSONENNUMMER;FUNKTION;DATUM;AKTIVITAETSTYP;ZEIT;DAUER;ORT", $lines[0]);
        self::assertSame(["111;Leiter/in;{$date};Training;18:00;90;Halle", "222;Teilnehmer/in;{$date};Training;18:00;90;Halle"], array_slice($lines, 1));

        $response = $this->send('GET', $persons);
        self::assertSame(200, $response->getStatus(), json_encode($response->getData()));
        $lines = explode("\r\n", trim($response->getData()));
        self::assertSame("\xEF\xBB\xBFPERSONENNUMMER;NAME;VORNAME;GEBURTSDATUM;GESCHLECHT;AHV_NR;PEID;NATIONALITAET;MUTTERSPRACHE;STRASSE;HAUSNUMMER;PLZ;ORT;LAND", $lines[0]);
        self::assertStringStartsWith('111;Coach;Carla;', $lines[1]);
        self::assertStringEndsWith(';w;756.1234.5678.97;;CH;DE;Blumenweg;3a;4512;Bellach;CH', $lines[1]);
    }

    public function testAnOfferIsClosedAndOpenedAgain(): void
    {
        $id    = $this->create(['startDate' => $this->day('-30 days')]);
        $event = $this->training('-3 days');
        self::assertSame(409, $this->send('POST', "/js/offers/{$id}/close")->getStatus(), 'not registered yet');
        $this->send('POST', "/js/offers/{$id}/register", ['offerNumber' => 'A-1']);

        $offer = $this->send('POST', "/js/offers/{$id}/close")->getData()['offer'];
        self::assertSame('closed', $offer['status']);
        self::assertNotNull($offer['closedAt']);
        self::assertSame(409, $this->send('PUT', "/events/{$event}/participations/{$this->playerId}", ['status' => 'attending'])->getStatus());

        self::assertSame('registered', $this->send('POST', "/js/offers/{$id}/reopen")->getData()['offer']['status']);
        self::assertSame(200, $this->send('PUT', "/events/{$event}/participations/{$this->playerId}", ['status' => 'attending'])->getStatus());
        self::assertSame(['js_reopened'], array_column($this->send('GET', '/auth/log')->getData()['entries'], 'kind'));

        $this->loginAs(Role::COACH);
        self::assertSame(403, $this->send('GET', "/js/offers/{$id}/check")->getStatus());
        self::assertSame(403, $this->send('POST', "/js/offers/{$id}/close")->getStatus());
    }

    /**
     * Confirms the attendance of coach and player (as admin, on the course of the offer).
     */
    private function confirm(string $event, int $duration): void
    {
        self::assertSame(200, $this->send('POST', "/events/{$event}/awk", [
            'present' => [$this->coachId, $this->playerId], 'startTime' => '18:00', 'duration' => $duration, 'location' => 'Halle',
        ])->getStatus());
    }

    public function testSexNationalityAndMotherTongueAreTreatedLikeTheAhvNumber(): void
    {
        $values = ['sex' => 'w', 'nationality' => 'CH', 'motherTongue' => 'DE'];
        $this->loginAsCoach();
        $created = $this->send('POST', '/persons', $values + [
            'firstName' => 'Nina', 'lastName' => 'Neu', 'birthDate' => '1990-05-01', 'email' => 'nina@example.org',
            'teamId' => $this->teamId, 'licenseType' => 'no_license',
        ]);
        self::assertSame(201, $created->getStatus(), json_encode($created->getData()));
        $id = $created->getData()['person']['id'];
        foreach ([$created, $this->send('GET', "/persons/{$id}")] as $response) {
            self::assertArrayNotHasKey('sex', $response->getData()['person']);
            self::assertArrayNotHasKey('nationality', $response->getData()['person']);
            self::assertArrayNotHasKey('motherTongue', $response->getData()['person']);
        }
        // A change by the coach neither sets nor clears them.
        $person = $this->send('GET', "/persons/{$id}")->getData()['person'];
        self::assertSame(200, $this->send('PUT', "/persons/{$id}", ['sex' => 'm', 'phone' => '079 000 00 00'] + $person)->getStatus());
        $stored = $this->personDao->find($id);
        self::assertSame(['w', 'CH', 'DE'], [$stored->getSex(), $stored->getNationality(), $stored->getMotherTongue()]);
    }

    public function testTheCoordinatorChangesAhvAndJsNumberOnly(): void
    {
        $this->create();
        $this->loginAs(Role::JS_COORDINATOR);

        $response = $this->send('PUT', "/js/persons/{$this->playerId}", [
            'ahvNumber' => '756.1234.5678.97', 'jsNumber' => '4711', 'firstName' => 'Falsch', 'note' => 'x',
        ]);
        self::assertSame(200, $response->getStatus());
        $person = $this->send('GET', "/js/persons/{$this->playerId}")->getData()['person'];
        self::assertSame(['Lea', '756.1234.5678.97', '4711'], [$person['firstName'], $person['ahvNumber'], $person['jsNumber']]);
        foreach (['note', 'photoConsent', 'guardians', 'roles'] as $hidden) {
            self::assertArrayNotHasKey($hidden, $person);
        }
        self::assertSame(422, $this->send('PUT', "/js/persons/{$this->playerId}", ['ahvNumber' => '756.0000.0000.00'])->getStatus());
    }

    public function testPersonsOutsideOfTheOffersAreNotAccessible(): void
    {
        $this->loginAs(Role::JS_COORDINATOR);
        self::assertSame(403, $this->send('GET', "/js/persons/{$this->playerId}")->getStatus(), 'no offer yet');

        $this->create();
        $this->loginAs(Role::JS_COORDINATOR);
        self::assertSame(403, $this->send('GET', "/js/persons/{$this->outsiderId}")->getStatus());
        self::assertSame(403, $this->send('GET', "/persons/{$this->playerId}")->getStatus());
    }

    public function testOtherRolesAreRefused(): void
    {
        $id = $this->create();
        foreach ([Role::OFFICE, Role::COACH, Role::FINANCE, Role::HELPER_COORDINATOR] as $role) {
            $this->loginAs($role);
            foreach (['/js/offers', "/js/offers/{$id}", '/js/options', "/js/persons/{$this->playerId}"] as $path) {
                self::assertSame(403, $this->send('GET', $path)->getStatus(), "{$role->value} {$path}");
            }
        }
    }

    /**
     * @param array<string, mixed> $change Values that replace the defaults.
     */
    private function create(array $change = []): string
    {
        $response = $this->send('POST', '/js/offers', $change + $this->offer());
        self::assertSame(201, $response->getStatus());

        return $response->getData()['offer']['id'];
    }

    /**
     * @return array<string, mixed> A valid offer.
     */
    private function offer(): array
    {
        return [
            'name' => 'Unihockey', 'seasonId' => $this->seasonId, 'startDate' => $this->day('+60 days'),
            'endDate' => $this->day('+150 days'), 'userGroup' => 1, 'teamIds' => [$this->teamId],
        ];
    }

    private function day(string $offset): string
    {
        return (new DateTimeImmutable($offset))->format('Y-m-d');
    }

    private function person(string $first, string $last, string $age): string
    {
        return $this->send('POST', '/persons', [
            'personType' => 'NATURAL', 'teamMember' => true, 'firstName' => $first, 'lastName' => $last,
            'birthDate' => $this->day($age), 'email' => strtolower("{$first}@example.ch"),
        ])->getData()['person']['id'];
    }

    private function loginAs(Role $role): void
    {
        $user = $this->userDao->getUser();
        $user->setRoles([$role]);
        $this->userDao->save($user);
        $this->session->login($user);
    }

    /**
     * @param array<string, mixed> $body
     */
    private function send(string $method, string $path, array $body = []): Response
    {
        return $this->kernel->handle(Request::create($method, $path, $body));
    }

    /**
     * Stores a training of the team (as coach, on a day relative to today).
     */
    private function training(string $when): string
    {
        $dao   = $this->eventDao;
        $event = new \Clubhuesli\Model\TeamEvent();
        $event->setTeamId($this->teamId);
        $event->fillFromArray(['kind' => 'training', 'date' => $this->day($when), 'startTime' => '18:00', 'endTime' => '19:30', 'location' => 'Halle']);

        return $dao->save($event);
    }

    private function loginAsCoach(?string $personId = null): void
    {
        $person = $personId ?? $this->coachId;
        $user   = new \Clubhuesli\Model\User();
        $user->setId($person);
        $user->setEmail('coach@example.org');
        $user->setFirstName('Carla');
        $user->setLastName('Coach');
        $user->setRoles([Role::COACH]);
        $this->userDao->save($user);
        $this->session->login($user);
    }
}
