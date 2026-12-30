<?php

declare(strict_types=1);

namespace Clubhuesli\Tests;

use Clubhuesli\Http\ApiKernel;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\Role;
use Clubhuesli\Tests\Fake\FakeCashCtrl;
use Clubhuesli\Tests\Fake\InMemoryAccountTokenDao;
use Clubhuesli\Tests\Fake\InMemoryCashCtrlLinkDao;
use Clubhuesli\Tests\Fake\InMemoryGroupDao;
use Clubhuesli\Tests\Fake\InMemoryMembershipDao;
use Clubhuesli\Tests\Fake\InMemoryPersonDao;
use Clubhuesli\Tests\Fake\InMemorySeasonDao;
use Clubhuesli\Tests\Fake\InMemoryUserDao;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/**
 * Tests the story «CashCtrl abgleichen» through the JSON API against a stand-in for CashCtrl.
 */
final class CashCtrlApiTest extends TestCase
{
    private FakeCashCtrl $cashCtrl;

    private InMemoryCashCtrlLinkDao $links;

    private InMemoryPersonDao $persons;

    private InMemoryUserDao $userDao;

    private Session $session;

    private ApiKernel $kernel;

    private int $season;

    private string $group;

    protected function setUp(): void
    {
        $this->cashCtrl = new FakeCashCtrl();
        $this->links    = new InMemoryCashCtrlLinkDao();
        $this->persons  = new InMemoryPersonDao();
        $this->userDao  = new InMemoryUserDao();
        $this->session  = new Session($this->userDao);
        $this->session->login($this->userDao->getUser());
        $this->kernel = new ApiKernel(
            $this->persons,
            $this->userDao,
            $this->session,
            new InMemorySeasonDao(),
            new InMemoryGroupDao(),
            new InMemoryMembershipDao(),
            accountTokenDao: new InMemoryAccountTokenDao(),
            eventDao: new \Clubhuesli\Tests\Fake\InMemoryTeamEventDao(),
            participationDao: new \Clubhuesli\Tests\Fake\InMemoryParticipationDao(),
            personNotificationDao: new \Clubhuesli\Tests\Fake\InMemoryPersonNotificationDao(),
            auditLogDao: new \Clubhuesli\Tests\Fake\InMemoryAuditLogDao(),
            registrationDao: new \Clubhuesli\Tests\Fake\InMemoryRegistrationDao(),
            authChallengeDao: new \Clubhuesli\Tests\Fake\InMemoryAuthChallengeDao(),
            refreshTokenDao: new \Clubhuesli\Tests\Fake\InMemoryRefreshTokenDao(),
            helperAssignmentTypeDao: new \Clubhuesli\Tests\Fake\InMemoryHelperAssignmentTypeDao(),
            helperEventDao: new \Clubhuesli\Tests\Fake\InMemoryHelperEventDao(),
            cashDao: new \Clubhuesli\Tests\Fake\InMemoryCashDao(),
            cashCtrlTransport: $this->cashCtrl,
            cashCtrlLinkDao: $this->links,
            settingDao: new \Clubhuesli\Tests\Fake\InMemorySettingDao()
        );
        $this->season = $this->send('POST', '/seasons', [
            'name'      => 'Aktuell',
            'startDate' => (new DateTimeImmutable('-100 days'))->format('Y-m-d'),
            'endDate'   => (new DateTimeImmutable('+200 days'))->format('Y-m-d'),
        ])->getData()['season']['id'];
        $this->group = $this->send('POST', '/groups', ['name' => 'Aktive', 'groupType' => 'OTHER'])->getData()['group']['id'];
    }

    public function testShowingTheDifferencesWritesNothing(): void
    {
        $this->member('Anna', 'Muster', ['address' => 'Dorfstrasse 1', 'zip' => '8000', 'city' => 'Zürich']);
        $this->send('POST', '/persons', ['personType' => 'NATURAL', 'firstName' => 'Ohne', 'lastName' => 'Gruppe', 'email' => 'ohne@example.ch']);

        $rows = $this->rows();

        self::assertSame(['Anna Muster'], array_column($rows, 'name'));
        self::assertSame('new', $rows[0]['kind']);
        self::assertContains(['field' => 'Adresse', 'old' => '', 'new' => 'Dorfstrasse 1, 8000 Zürich'], $rows[0]['changes']);
        self::assertSame([], $this->cashCtrl->contacts);
    }

    public function testRowsCarryTheGroupsAndCategoriesTheirParent(): void
    {
        $this->cashCtrl->categories[] = ['id' => 3, 'name' => 'Junioren', 'parentId' => 1];
        $this->member('Anna', 'Muster');

        $data = $this->send('GET', '/cashctrl')->getData();

        self::assertSame(['Aktive'], $data['rows'][0]['groups']);
        self::assertSame(
            ['Junioren' => 1, 'Mitglieder' => null, 'Sponsoren' => null],
            array_column($data['categories'], 'parentId', 'name')
        );
    }

    public function testNewContactNeedsACategoryAndStoresTheNumber(): void
    {
        $id = $this->member('Anna', 'Muster', ['address' => 'Dorfstrasse 1', 'zip' => '8000', 'city' => 'Zürich']);

        self::assertSame(422, $this->confirm($this->rows()[0], 'create')->getStatus());
        self::assertSame([], $this->cashCtrl->contacts);

        $response = $this->confirm($this->rows()[0], 'create', ['categoryId' => 1]);

        self::assertSame(200, $response->getStatus());
        self::assertNull($response->getData()['row']);
        $contact = $this->cashCtrl->contacts[100];
        self::assertSame('CHE', $contact['addresses'][0]['country']);
        self::assertSame('EMAIL_INVOICE', $contact['contacts'][0]['type']);
        self::assertSame('P-100', $this->persons->find($id)?->getPersonNumber());
        self::assertSame([], $this->rows());
    }

    public function testExistingContactIsSuggestedLinkedAndOnlyThenUpdated(): void
    {
        $id      = $this->member('Anna', 'Muster', ['address' => 'Neue Strasse 2', 'zip' => '8001', 'city' => 'Zürich', 'personNumber' => '7']);
        $contact = $this->cashCtrl->add([
            'firstName' => 'Anna', 'lastName' => 'Muster', 'nr' => 'K-55', 'categoryId' => '2', 'notes' => 'bleibt',
            'bankAccounts' => [['type' => 'DEFAULT', 'iban' => 'CH9300762011623852957']],
            'addresses'    => [
                ['type' => 'MAIN', 'address' => 'Alte Strasse 1', 'zip' => '8000', 'city' => 'Zürich', 'country' => 'CHE', 'canton' => 'ZH'],
                ['type' => 'DELIVERY', 'address' => 'Lager 3', 'zip' => '8002', 'city' => 'Zürich', 'country' => 'CHE'],
            ],
            'contacts'     => [['type' => 'PHONE_PRIVATE', 'address' => '044 111 11 11']],
        ]);

        $row = $this->rows()[0];
        self::assertSame('match', $row['kind']);
        self::assertSame(['old' => '7', 'new' => 'K-55'], $row['candidates'][0]['numberChange']);

        $linked = $this->confirm($row, 'link', ['contactId' => $contact]);
        self::assertSame(200, $linked->getStatus());
        self::assertSame('K-55', $this->persons->find($id)?->getPersonNumber());
        self::assertSame('Alte Strasse 1', $this->cashCtrl->contacts[$contact]['addresses'][0]['address'], 'linking writes nothing');
        self::assertSame('changed', $linked->getData()['row']['kind']);

        $applied = $this->confirm($linked->getData()['row'], 'apply');

        self::assertSame(200, $applied->getStatus());
        self::assertSame([], $applied->getData()['warnings']);
        self::assertNull($applied->getData()['row']);
        $after = $this->cashCtrl->contacts[$contact];
        self::assertSame('Neue Strasse 2', $after['addresses'][0]['address']);
        self::assertArrayNotHasKey('canton', $after['addresses'][0]);
        self::assertSame('Lager 3', $after['addresses'][1]['address']);
        self::assertSame(['PHONE_PRIVATE', 'EMAIL_INVOICE'], array_column($after['contacts'], 'type'));
        self::assertSame('CH9300762011623852957', $after['bankAccounts'][0]['iban']);
        self::assertSame(['2', 'bleibt', 'K-55'], [$after['categoryId'], $after['notes'], $after['nr']]);
    }

    public function testNumberOfAnotherPersonPreventsTheLink(): void
    {
        $this->send('POST', '/persons', ['personType' => 'NATURAL', 'firstName' => 'Beat', 'lastName' => 'Keller', 'email' => 'beat@example.ch', 'personNumber' => 'K-55']);
        $this->member('Anna', 'Muster');
        $contact = $this->cashCtrl->add(['firstName' => 'Anna', 'lastName' => 'Muster', 'nr' => 'K-55']);

        $row = $this->rows()[0];
        self::assertSame('Beat Keller', $row['candidates'][0]['numberHolder']);

        $response = $this->confirm($row, 'link', ['contactId' => $contact]);

        self::assertSame(422, $response->getStatus());
        self::assertStringContainsString('Beat Keller', $response->getData()['error']);
        self::assertSame([], $this->links->findAll());
    }

    public function testInactiveReactivatedAndDeleted(): void
    {
        $id = $this->member('Anna', 'Muster');
        $this->confirm($this->rows()[0], 'create', ['categoryId' => 1]);

        $membership = $this->send('GET', "/persons/{$id}/memberships")->getData()['memberships'][0]['id'];
        $this->send('PUT', "/memberships/{$membership}", ['exitDate' => (new DateTimeImmutable('-1 day'))->format('Y-m-d')]);
        $row = $this->rows()[0];
        self::assertSame('inactive', $row['kind']);
        $this->confirm($row, 'apply');
        self::assertTrue($this->cashCtrl->contacts[100]['isInactive']);
        self::assertSame('Anna', $this->cashCtrl->contacts[100]['firstName']);

        $this->send('PUT', "/memberships/{$membership}", ['exitDate' => null]);
        $row = $this->rows()[0];
        self::assertSame('reactivated', $row['kind']);
        $this->confirm($row, 'apply');
        self::assertFalse($this->cashCtrl->contacts[100]['isInactive']);
        self::assertCount(1, $this->cashCtrl->contacts);

        self::assertSame(204, $this->send('DELETE', "/persons/{$id}")->getStatus());
        $row = $this->rows()[0];
        self::assertSame('inactive', $row['kind']);
        $this->confirm($row, 'apply');
        self::assertTrue($this->cashCtrl->contacts[100]['isInactive']);
        self::assertSame([], $this->links->findAll());
    }

    public function testChangedDataNeedsANewConfirmation(): void
    {
        $id = $this->member('Anna', 'Muster');
        $this->confirm($this->rows()[0], 'create', ['categoryId' => 1]);
        $this->send('PUT', "/persons/{$id}", ['personType' => 'NATURAL', 'firstName' => 'Anne', 'lastName' => 'Muster', 'email' => 'anna@example.ch']);
        $seen = $this->rows()[0];
        $this->send('PUT', "/persons/{$id}", ['personType' => 'NATURAL', 'firstName' => 'Anneli', 'lastName' => 'Muster', 'email' => 'anna@example.ch']);

        self::assertSame(409, $this->confirm($seen, 'apply')->getStatus());
        self::assertSame('Anna', $this->cashCtrl->contacts[100]['firstName']);
    }

    public function testLegalPersonIsWrittenAsCompanyWithContactPerson(): void
    {
        $id = $this->send('POST', '/persons', [
            'personType' => 'LEGAL', 'name' => 'Jensen AG', 'contactFirstName' => 'Beat', 'contactLastName' => 'Keller', 'email' => 'info@jensen.ch',
        ])->getData()['person']['id'];
        $this->send('POST', '/memberships', ['groupId' => $this->group, 'personId' => $id, 'seasonId' => $this->season]);

        $this->confirm($this->rows()[0], 'create', ['categoryId' => 2]);

        $contact = $this->cashCtrl->contacts[100];
        self::assertSame(['Jensen AG', 'Beat', 'Keller'], [$contact['company'], $contact['firstName'], $contact['lastName']]);
    }

    public function testAnOutageIsReported(): void
    {
        $this->member('Anna', 'Muster');
        $row = $this->rows()[0];
        $this->cashCtrl->failWith = 500;

        $response = $this->confirm($row, 'create', ['categoryId' => 1]);

        self::assertSame(502, $response->getStatus());
        self::assertSame('CashCtrl meldet einen Fehler (HTTP 500)', $response->getData()['error']);
        self::assertSame([], $this->links->findAll());
    }

    public function testOnlyFinanceAndAdminHaveAccess(): void
    {
        foreach ([[Role::OFFICE], [Role::COACH], []] as $roles) {
            $this->loginAs(...$roles);
            self::assertSame(403, $this->send('GET', '/cashctrl')->getStatus());
            self::assertSame(403, $this->send('POST', '/cashctrl/persons/x', [])->getStatus());
        }
        $this->loginAs(Role::FINANCE);
        self::assertSame(200, $this->send('GET', '/cashctrl')->getStatus());
        $this->session->logout();
        self::assertSame(401, $this->send('GET', '/cashctrl')->getStatus());
    }

    private function loginAs(Role ...$roles): void
    {
        $user = $this->userDao->getUser();
        $user->setRoles($roles);
        $this->userDao->save($user);
        $this->session->login($user);
    }

    /**
     * @param array<string, string> $extra
     */
    private function member(string $first, string $last, array $extra = []): string
    {
        $id = $this->send('POST', '/persons', $extra + [
            'personType' => 'NATURAL', 'firstName' => $first, 'lastName' => $last, 'email' => strtolower($first) . '@example.ch',
        ])->getData()['person']['id'];
        self::assertSame(201, $this->send('POST', '/memberships', ['groupId' => $this->group, 'personId' => $id, 'seasonId' => $this->season])->getStatus());

        return $id;
    }

    /** @return array<int, array<string, mixed>> */
    private function rows(): array
    {
        $response = $this->send('GET', '/cashctrl');
        self::assertSame(200, $response->getStatus(), (string) ($response->getData()['error'] ?? ''));

        return $response->getData()['rows'];
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, mixed> $extra
     */
    private function confirm(array $row, string $action, array $extra = []): Response
    {
        return $this->send('POST', '/cashctrl/persons/' . $row['personId'], $extra + ['action' => $action, 'signature' => $row['signature']]);
    }

    /** @param array<string, mixed> $body */
    private function send(string $method, string $path, array $body = []): Response
    {
        return $this->kernel->handle(Request::create($method, $path, $body));
    }
}
