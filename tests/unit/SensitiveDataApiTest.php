<?php

declare(strict_types=1);

namespace Clubhuesli\Tests;

use Clubhuesli\Auth\WebAuthn;
use Clubhuesli\Http\ApiKernel;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\NaturalPerson;
use Clubhuesli\Model\TeamMember;
use Clubhuesli\Tests\Fake\FakeAuthenticator;
use Clubhuesli\Tests\Fake\InMemoryAuditLogDao;
use Clubhuesli\Tests\Fake\InMemoryMailQueueDao;
use Clubhuesli\Tests\Fake\InMemoryPasskeyDao;
use Clubhuesli\Tests\Fake\InMemoryPersonDao;
use Clubhuesli\Tests\Fake\InMemoryUserDao;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/**
 * Self-service of AHV number, sex, nationality and mother tongue, and guardians who maintain the profile of a child.
 */
final class SensitiveDataApiTest extends TestCase
{
    private const PASSWORD = 'geheimes-pw-1234';
    private const AHV      = '756.1234.5678.97';

    private InMemoryPersonDao $persons;
    private InMemoryUserDao $users;
    private InMemoryPasskeyDao $passkeys;
    private InMemoryMailQueueDao $mails;
    private InMemoryAuditLogDao $audit;
    private ApiKernel $kernel;
    private string $ownId;
    private string $childId;
    private string $strangerId;

    protected function setUp(): void
    {
        $this->persons  = new InMemoryPersonDao();
        $this->users    = new InMemoryUserDao('anna@muster.ch', self::PASSWORD, [], 'Anna', 'Muster');
        $this->passkeys = new InMemoryPasskeyDao();
        $this->mails    = new InMemoryMailQueueDao();
        $this->audit    = new InMemoryAuditLogDao();
        $this->ownId    = (string) $this->users->getUser()->getId();

        $own = $this->member('Anna', 'Muster', '-40 years', $this->ownId);
        $own->setAhvNumber(self::AHV);
        $own->setSex('w');
        $this->persons->save($own);

        $guardian = new NaturalPerson();
        $guardian->setId($this->ownId);
        $guardian->setFirstName('Anna');
        $guardian->setLastName('Muster');
        $guardian->setEmail('anna@muster.ch');

        $child = $this->member('Ben', 'Muster', '-10 years');
        $child->addGuardian($guardian);
        $this->childId    = $this->persons->save($child);
        $this->strangerId = $this->persons->save($this->member('Carl', 'Fremd', '-10 years'));

        $session = new Session($this->users);
        $session->login($this->users->getUser());
        $this->kernel = new ApiKernel(
            $this->persons,
            $this->users,
            $session,
            null,
            null,
            null,
            $this->passkeys,
            new WebAuthn('localhost', 'http://localhost'),
            personNotificationDao: new \Clubhuesli\Tests\Fake\InMemoryPersonNotificationDao(),
            mailQueueDao: $this->mails,
            auditLogDao: $this->audit,
            registrationDao: new \Clubhuesli\Tests\Fake\InMemoryRegistrationDao(),
            authChallengeDao: new \Clubhuesli\Tests\Fake\InMemoryAuthChallengeDao(),
            refreshTokenDao: new \Clubhuesli\Tests\Fake\InMemoryRefreshTokenDao()
        );
    }

    public function testTheProfileOnlyHasTheMaskedValues(): void
    {
        $response = $this->send('GET', '/me/profile');

        self::assertSame(['ahvNumber' => '756.••••.••••.97', 'sex' => true, 'nationality' => false, 'motherTongue' => false], $response->getData()['profile']['sensitive']);
        self::assertStringNotContainsString(self::AHV, (string) json_encode($response->getData()));
    }

    public function testShowingNeedsTheCorrectPassword(): void
    {
        self::assertSame(422, $this->send('POST', '/me/sensitive', [])->getStatus());
        self::assertSame(422, $this->send('POST', '/me/sensitive', ['currentPassword' => 'falsches-pw-1234'])->getStatus());

        $response = $this->send('POST', '/me/sensitive', ['currentPassword' => self::PASSWORD]);
        self::assertSame(200, $response->getStatus(), (string) json_encode($response->getData(), JSON_UNESCAPED_UNICODE));
        self::assertSame(self::AHV, $response->getData()['values']['ahvNumber']);
    }

    public function testRepeatedWrongPasswordsLockTheConfirmation(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->send('POST', '/me/sensitive', ['currentPassword' => 'falsches-pw-1234']);
        }

        self::assertSame(429, $this->send('POST', '/me/sensitive', ['currentPassword' => self::PASSWORD])->getStatus());
    }

    public function testAPasskeyConfirmsOnce(): void
    {
        $device  = new FakeAuthenticator();
        $options = $this->send('POST', '/me/passkeys/options', ['currentPassword' => self::PASSWORD])->getData()['options'];
        $this->send('POST', '/me/passkeys', ['currentPassword' => self::PASSWORD, 'credential' => $device->register($options)]);

        $options = $this->send('POST', '/me/confirm/options')->getData()['options'];
        $proof   = ['credential' => $device->sign($options)];

        self::assertSame(200, $this->send('POST', '/me/sensitive', $proof)->getStatus());
        self::assertSame(422, $this->send('POST', '/me/sensitive', $proof)->getStatus(), 'the challenge is used up');
    }

    public function testSavingNeedsTheTokenOfTheSamePerson(): void
    {
        $token = $this->token();

        self::assertSame(422, $this->send('PUT', '/me/sensitive', ['sex' => 'm'])->getStatus());
        self::assertSame(422, $this->send('PUT', '/me/sensitive', ['sex' => 'm', 'token' => $token, 'childId' => $this->childId])->getStatus());
        self::assertSame(200, $this->send('PUT', '/me/sensitive', ['sex' => 'm', 'token' => $token])->getStatus());
    }

    public function testAChangeIsLoggedAndMailedWithoutTheValues(): void
    {
        $this->send('PUT', '/me/sensitive', ['token' => $this->token(), 'ahvNumber' => '756.9217.0769.85', 'sex' => 'w', 'nationality' => 'CH']);

        $entries = $this->audit->find(null, null, 'sensitive_changed');
        self::assertCount(1, $entries);
        self::assertSame('AHV-Nummer, Nationalität', $entries[0]['detail']);
        $mails = $this->mails->nextPackage(10);
        self::assertSame(['anna@muster.ch'], array_column($mails, 'to'));
        self::assertStringContainsString('AHV-Nummer, Nationalität', $mails[0]['body']);
        self::assertStringNotContainsString('756.', (string) json_encode([$entries, $mails]));
    }

    public function testAnUnchangedSaveIsNotLogged(): void
    {
        $this->send('PUT', '/me/sensitive', ['token' => $this->token(), 'sex' => 'w']);

        self::assertSame([], $this->audit->find(null, null, 'sensitive_changed'));
        self::assertSame([], $this->mails->nextPackage(10));
    }

    public function testAGuardianMaintainsTheChild(): void
    {
        $shown = $this->send('POST', '/me/sensitive', ['childId' => $this->childId, 'currentPassword' => self::PASSWORD]);
        self::assertSame(200, $shown->getStatus());
        $saved = $this->send('PUT', '/me/sensitive', ['childId' => $this->childId, 'token' => $shown->getData()['token'], 'motherTongue' => 'DE']);
        self::assertSame(200, $saved->getStatus());

        $response = $this->send('PUT', "/me/children/{$this->childId}/profile", ['address' => 'Gasse 1', 'zip' => '7000', 'city' => 'Chur', 'currentPassword' => self::PASSWORD]);
        self::assertSame(200, $response->getStatus(), (string) json_encode($response->getData(), JSON_UNESCAPED_UNICODE));
        self::assertSame('Chur', $response->getData()['profile']['personal']['city']);
        self::assertSame('DE', $this->persons->find($this->childId)->getMotherTongue());
    }

    public function testTheProfileOfAChildNeedsTheGuardiansPassword(): void
    {
        self::assertSame(422, $this->send('PUT', "/me/children/{$this->childId}/profile", ['city' => 'Chur'])->getStatus());
    }

    public function testSomebodyElsesChildIsRefused(): void
    {
        $id = $this->strangerId;

        self::assertSame(403, $this->send('GET', "/me/children/{$id}/profile")->getStatus());
        self::assertSame(403, $this->send('PUT', "/me/children/{$id}/profile", ['city' => 'Chur', 'currentPassword' => self::PASSWORD])->getStatus());
        self::assertSame(403, $this->send('POST', '/me/sensitive', ['childId' => $id, 'currentPassword' => self::PASSWORD])->getStatus());
    }

    public function testTheAccessEndsWhenTheChildIsOfAge(): void
    {
        $child = $this->persons->find($this->childId);
        $child->setBirthDate((new DateTimeImmutable('-18 years'))->format('Y-m-d'));
        $this->persons->save($child);

        self::assertSame(403, $this->send('GET', "/me/children/{$this->childId}/profile")->getStatus());
    }

    public function testALinkEnteredByACoachGivesNoAccessUntilTheOfficeConfirms(): void
    {
        $child = $this->persons->find($this->strangerId);
        $child->addGuardian($this->persons->find($this->childId)->getGuardians()[$this->ownId]);
        $child->markGuardianUnconfirmed($this->ownId);
        $this->persons->save($child);
        $path = "/me/children/{$this->strangerId}/profile";

        self::assertSame(403, $this->send('GET', $path)->getStatus());
        self::assertSame(403, $this->send('POST', '/me/sensitive', ['childId' => $this->strangerId, 'currentPassword' => self::PASSWORD])->getStatus());
        self::assertContains($this->strangerId, array_column($this->send('GET', '/me/children')->getData()['children'], 'id'), 'signing up stays possible');

        self::assertTrue($this->persons->confirmGuardianship($this->strangerId, $this->ownId, $this->ownId));
        self::assertSame(200, $this->send('GET', $path)->getStatus());
    }

    private function member(string $first, string $last, string $age, ?string $id = null): TeamMember
    {
        $person = new TeamMember();
        if ($id !== null) {
            $person->setId($id);
        }
        $person->setFirstName($first);
        $person->setLastName($last);
        $person->setBirthDate((new DateTimeImmutable($age))->format('Y-m-d'));
        $person->setEmail(strtolower($first) . '@muster.ch');

        return $person;
    }

    private function token(): string
    {
        return $this->send('POST', '/me/sensitive', ['currentPassword' => self::PASSWORD])->getData()['token'];
    }

    /** @param array<string, mixed> $body */
    private function send(string $method, string $path, array $body = []): Response
    {
        return $this->kernel->handle(Request::create($method, $path, $body));
    }
}
