<?php

declare(strict_types=1);

namespace Clubhuesli\Tests;

use Clubhuesli\Auth\WebAuthn;
use Clubhuesli\Http\ApiKernel;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\Role;
use Clubhuesli\Model\User;
use Clubhuesli\Tests\Fake\FakeAuthenticator;
use Clubhuesli\Tests\Fake\InMemoryPasskeyDao;
use Clubhuesli\Tests\Fake\InMemoryPersonDao;
use Clubhuesli\Tests\Fake\InMemoryUserDao;
use PHPUnit\Framework\TestCase;

/**
 * The own profile: e-mail address, password and passkeys (`/me/...`) and the passkey login.
 */
final class ProfileApiTest extends TestCase
{
    private InMemoryUserDao $userDao;

    private InMemoryPasskeyDao $passkeyDao;

    private WebAuthn $webAuthn;

    private ApiKernel $kernel;

    private \Clubhuesli\Tests\Fake\InMemoryMailQueueDao $mails;

    private Session $session;

    protected function setUp(): void
    {
        $this->mails      = new \Clubhuesli\Tests\Fake\InMemoryMailQueueDao();
        $this->userDao    = new InMemoryUserDao('anna@muster.ch', 'geheimes-pw-1234', Role::OFFICE, 'Anna', 'Muster');
        $this->passkeyDao = new InMemoryPasskeyDao();
        $this->webAuthn   = new WebAuthn('localhost', 'http://localhost');
        $this->session    = new Session($this->userDao);
        $this->session->login($this->userDao->getUser());
        $this->kernel = $this->kernelFor($this->session);
    }

    public function testTheProfileShowsOnlyTheOwnData(): void
    {
        $data = $this->call('GET', '/me/profile')->getData()['profile'];

        self::assertSame('Anna Muster', $data['displayName']);
        self::assertSame('anna@muster.ch', $data['email']);
        self::assertSame(['office'], $data['roles']);
        self::assertTrue($data['hasPassword']);
        self::assertSame([], $data['passkeys']);
        self::assertArrayNotHasKey('passwordHash', $data);
    }

    public function testNobodyLoggedInGets401(): void
    {
        $kernel = $this->kernelFor(new Session($this->userDao));

        foreach ([['GET', '/me/profile'], ['PUT', '/me/email'], ['PUT', '/me/password'], ['POST', '/me/passkeys/options']] as [$method, $path]) {
            self::assertSame(401, $kernel->handle(Request::create($method, $path))->getStatus(), "$method $path");
        }
    }

    public function testChangingTheEmailNeedsTheCurrentPassword(): void
    {
        $response = $this->call('PUT', '/me/email', ['email' => 'neu@muster.ch', 'currentPassword' => 'falsches-pw-1234']);

        self::assertSame(422, $response->getStatus());
        self::assertSame('Das aktuelle Passwort ist falsch', $response->getData()['error']);
        self::assertSame('anna@muster.ch', $this->userDao->getUser()->getEmail());
    }

    public function testTheEmailIsChangedAndNormalised(): void
    {
        $response = $this->call('PUT', '/me/email', ['email' => ' Neu@Muster.CH ', 'currentPassword' => 'geheimes-pw-1234']);

        self::assertSame(200, $response->getStatus());
        self::assertSame('neu@muster.ch', $response->getData()['profile']['email']);
        self::assertCount(1, $this->userDao->findByEmail('neu@muster.ch'));
        self::assertCount(0, $this->userDao->findByEmail('anna@muster.ch'));
    }

    public function testAnInvalidOrMissingEmailIsRefused(): void
    {
        foreach (['kein-email', '', 'a@b'] as $email) {
            $response = $this->call('PUT', '/me/email', ['email' => $email, 'currentPassword' => 'geheimes-pw-1234']);
            self::assertSame(422, $response->getStatus(), $email);
            self::assertSame('email', $response->getData()['errors'][0]['field']);
        }
    }

    public function testTheSameAddressAndNameAsAnotherAccountIsRefused(): void
    {
        $this->userDao->add('familie@muster.ch', 'andere-pw-12345', Role::OFFICE, 'Anna', 'Muster');

        $response = $this->call('PUT', '/me/email', ['email' => 'familie@muster.ch', 'currentPassword' => 'geheimes-pw-1234']);

        self::assertSame(422, $response->getStatus());
        self::assertSame('Diese Kombination aus E-Mail-Adresse und Name hat bereits ein Konto', $response->getData()['error']);
    }

    public function testASharedAddressWithAnotherNameIsAllowed(): void
    {
        $this->userDao->add('familie@muster.ch', 'andere-pw-12345', Role::OFFICE, 'Peter', 'Muster');

        $response = $this->call('PUT', '/me/email', ['email' => 'familie@muster.ch', 'currentPassword' => 'geheimes-pw-1234']);

        self::assertSame(200, $response->getStatus());
        self::assertCount(2, $this->userDao->findByEmail('familie@muster.ch'));
    }

    public function testThePasswordIsChanged(): void
    {
        $response = $this->password('geheimes-pw-1234', 'neues-pw-123');

        self::assertSame(200, $response->getStatus());
        $user = $this->userDao->find((string) $this->userDao->getUser()->getId());
        self::assertTrue($user?->verifyPassword('neues-pw-123'));
        self::assertFalse($user?->verifyPassword('geheimes-pw-1234'));
    }

    public function testAWrongCurrentPasswordChangesNothing(): void
    {
        $response = $this->password('falsches-pw-1234', 'neues-pw-123');

        self::assertSame(422, $response->getStatus());
        self::assertSame('currentPassword', $response->getData()['errors'][0]['field']);
        self::assertTrue($this->userDao->find((string) $this->userDao->getUser()->getId())?->verifyPassword('geheimes-pw-1234'));
    }

    public function testAnInvalidNewPasswordIsRefused(): void
    {
        self::assertSame('Passwort: mindestens 12 Zeichen', $this->password('geheimes-pw-1234', 'kurz')->getData()['error']);
        self::assertSame(
            'Die Passwörter stimmen nicht überein',
            $this->password('geheimes-pw-1234', 'neues-pw-123', 'anderes-pw-123')->getData()['error']
        );
        self::assertSame(
            'Das neue Passwort muss sich vom aktuellen unterscheiden',
            $this->password('geheimes-pw-1234', 'geheimes-pw-1234')->getData()['error']
        );
    }

    public function testAPasswordChangeEndsTheOtherSessionsButNotTheCurrentOne(): void
    {
        $other = new Session($this->userDao);
        $other->login($this->userDao->find((string) $this->userDao->getUser()->getId()));
        self::assertNotNull($other->getCurrentUser());
        usleep(2000);

        $this->password('geheimes-pw-1234', 'neues-pw-123');

        self::assertNull($other->getCurrentUser());
        self::assertNotNull($this->session->getCurrentUser());
        $fresh = new Session($this->userDao);
        $fresh->login($this->userDao->find((string) $this->userDao->getUser()->getId()));
        self::assertNotNull($fresh->getCurrentUser());
    }

    public function testAPasskeyIsRegisteredListedAndUsedForTheLogin(): void
    {
        $device = new FakeAuthenticator();
        $this->registerPasskey($device, 'iPhone von Anna');

        $profile = $this->call('GET', '/me/profile')->getData()['profile'];
        self::assertCount(1, $profile['passkeys']);
        self::assertSame('iPhone von Anna', $profile['passkeys'][0]['label']);
        self::assertArrayNotHasKey('publicKey', $profile['passkeys'][0]);

        // A new browser signs in with the passkey only.
        $guest    = new Session($this->userDao);
        $kernel   = $this->kernelFor($guest);
        $options  = $kernel->handle(Request::create('POST', '/auth/passkey/options'))->getData()['options'];
        self::assertSame([], $options['allowCredentials']);

        $login = $kernel->handle(Request::create('POST', '/auth/passkey/verify', ['credential' => $device->sign($options)]));

        self::assertSame(200, $login->getStatus());
        self::assertSame('Anna Muster', $login->getData()['user']['displayName']);
        self::assertSame('anna@muster.ch', $guest->getCurrentUser()?->getEmail());
    }

    public function testAPasskeyAnswerCannotBeReplayed(): void
    {
        $device = new FakeAuthenticator();
        $this->registerPasskey($device);
        $kernel  = $this->kernelFor(new Session($this->userDao));
        $options = $kernel->handle(Request::create('POST', '/auth/passkey/options'))->getData()['options'];
        $answer  = ['credential' => $device->sign($options)];

        self::assertSame(200, $kernel->handle(Request::create('POST', '/auth/passkey/verify', $answer))->getStatus());
        self::assertSame(401, $kernel->handle(Request::create('POST', '/auth/passkey/verify', $answer))->getStatus());
    }

    public function testAnExpiredChallengeIsRefused(): void
    {
        $device = new FakeAuthenticator();
        $this->registerPasskey($device);
        $challenges = new \Clubhuesli\Tests\Fake\InMemoryAuthChallengeDao();
        $kernel     = $this->kernelFor(new Session($this->userDao), null, $challenges);
        $options    = $kernel->handle(Request::create('POST', '/auth/passkey/options'))->getData()['options'];
        $challenges->expireAll();

        self::assertSame(401, $kernel->handle(Request::create('POST', '/auth/passkey/verify', ['credential' => $device->sign($options)]))->getStatus());
    }

    public function testTheChallengeOfARegistrationDoesNotWorkForTheLogin(): void
    {
        $device     = new FakeAuthenticator();
        $this->registerPasskey($device);
        $challenges = new \Clubhuesli\Tests\Fake\InMemoryAuthChallengeDao();
        $kernel     = $this->kernelFor($this->session, null, $challenges);

        $registration = $kernel->handle(Request::create('POST', '/me/passkeys/options', ['currentPassword' => 'geheimes-pw-1234']))->getData()['options'];
        self::assertSame(401, $kernel->handle(Request::create('POST', '/auth/passkey/verify', ['credential' => $device->sign($registration)]))->getStatus());
    }

    public function testTooManyOpenChallengesPerAddressAreRefused(): void
    {
        $_SERVER['REMOTE_ADDR'] = '203.0.113.9';
        try {
            $kernel = $this->kernelFor(new Session($this->userDao));
            for ($i = 0; $i < \Clubhuesli\Dao\AuthChallengeDao::MAX_OPEN_PER_IP; ++$i) {
                self::assertSame(200, $kernel->handle(Request::create('POST', '/auth/passkey/options'))->getStatus());
            }
            self::assertSame(429, $kernel->handle(Request::create('POST', '/auth/passkey/options'))->getStatus());
        } finally {
            unset($_SERVER['REMOTE_ADDR']);
        }
    }

    public function testTheSamePasskeyCannotBeRegisteredTwice(): void
    {
        $device = new FakeAuthenticator();
        $this->registerPasskey($device);

        $options  = $this->call('POST', '/me/passkeys/options', ['currentPassword' => 'geheimes-pw-1234'])->getData()['options'];
        self::assertSame([$device->credentialId()], array_column($options['excludeCredentials'], 'id'));

        $response = $this->call('POST', '/me/passkeys', ['credential' => $device->register($options), 'currentPassword' => 'geheimes-pw-1234']);
        self::assertSame(422, $response->getStatus());
        self::assertSame('Dieser Passkey ist bereits registriert', $response->getData()['error']);
    }

    public function testAnInvalidAnswerOfTheDeviceStoresNothing(): void
    {
        $options  = $this->call('POST', '/me/passkeys/options', ['currentPassword' => 'geheimes-pw-1234'])->getData()['options'];
        $response = $this->call('POST', '/me/passkeys', ['credential' => (new FakeAuthenticator())->register($options, 'https://evil.example'), 'currentPassword' => 'geheimes-pw-1234']);

        self::assertSame(422, $response->getStatus());
        self::assertSame([], $this->call('GET', '/me/profile')->getData()['profile']['passkeys']);
    }

    public function testWithoutAnIssuedChallengeNothingIsStored(): void
    {
        $response = $this->call('POST', '/me/passkeys', ['credential' => [], 'currentPassword' => 'geheimes-pw-1234']);

        self::assertSame(422, $response->getStatus());
    }

    public function testTheLabelIsLimitedTo50Characters(): void
    {
        $device  = new FakeAuthenticator();
        $options = $this->call('POST', '/me/passkeys/options', ['currentPassword' => 'geheimes-pw-1234'])->getData()['options'];

        $response = $this->call('POST', '/me/passkeys', ['credential' => $device->register($options), 'label' => str_repeat('x', 51), 'currentPassword' => 'geheimes-pw-1234']);

        self::assertSame(422, $response->getStatus());
        self::assertSame('label', $response->getData()['errors'][0]['field']);
    }

    public function testAPasskeyCanBeRemovedWhileAnotherMethodRemains(): void
    {
        $this->registerPasskey(new FakeAuthenticator());
        $id = $this->call('GET', '/me/profile')->getData()['profile']['passkeys'][0]['id'];

        $response = $this->call('DELETE', '/me/passkeys/' . $id, ['currentPassword' => 'geheimes-pw-1234']);

        self::assertSame(200, $response->getStatus());
        self::assertSame([], $response->getData()['profile']['passkeys']);
    }

    public function testAddingAPasskeyTellsThePerson(): void
    {
        $this->registerPasskey(new FakeAuthenticator(), 'iPhone von Anna');

        $mails = $this->mails->nextPackage(10);
        self::assertCount(1, $mails);
        self::assertSame('anna@muster.ch', $mails[0]['to']);
        self::assertSame('Clubhüsli: Passkey hinzugefügt', $mails[0]['subject']);
        self::assertStringContainsString('iPhone von Anna', $mails[0]['body']);
    }

    public function testRemovingAPasskeyTellsThePerson(): void
    {
        $this->registerPasskey(new FakeAuthenticator(), 'Laptop');
        $id = $this->call('GET', '/me/profile')->getData()['profile']['passkeys'][0]['id'];

        $this->call('DELETE', '/me/passkeys/' . $id, ['currentPassword' => 'geheimes-pw-1234']);

        $mails = $this->mails->nextPackage(10);
        self::assertCount(2, $mails);
        self::assertSame('Clubhüsli: Passkey entfernt', $mails[1]['subject']);
        self::assertStringContainsString('Laptop', $mails[1]['body']);
    }

    public function testChangingThePasswordTellsThePersonWithoutThePassword(): void
    {
        $this->password('geheimes-pw-1234', 'neues-pw-123');

        $mails = $this->mails->nextPackage(10);
        self::assertCount(1, $mails);
        self::assertSame('Clubhüsli: Passwort geändert', $mails[0]['subject']);
        self::assertStringNotContainsString('neues-pw-123', $mails[0]['body']);
        self::assertStringNotContainsString('geheimes-pw-1234', $mails[0]['body']);
    }

    public function testNothingIsSentWhenAChangeIsRefused(): void
    {
        $this->password('falsches-pw-1234', 'neues-pw-123');

        self::assertCount(0, $this->mails->nextPackage(10));
    }

    public function testWrongConfirmationPasswordsCountAndLockLikeAFailedLogin(): void
    {
        $user = fn () => $this->userDao->find((string) $this->userDao->getUser()->getId());

        self::assertSame(422, $this->password('falsches-pw-1234', 'neues-pw-123')->getStatus());
        self::assertSame(422, $this->call('POST', '/me/passkeys/options', ['currentPassword' => 'falsches-pw-1234'])->getStatus());
        self::assertSame(2, $user()?->getFailedAttempts());

        $third = $this->call('DELETE', '/me/passkeys/' . str_repeat('0', 32), ['currentPassword' => 'falsches-pw-1234']);
        self::assertSame(429, $third->getStatus());
        self::assertStringContainsString('gesperrt', $third->getData()['error']);
        self::assertTrue($user()?->isLocked(time()));

        // While locked, even the correct password confirms nothing, and nothing changes.
        self::assertSame(429, $this->password('geheimes-pw-1234', 'neues-pw-123')->getStatus());
        self::assertTrue($user()?->verifyPassword('geheimes-pw-1234'));
        self::assertTrue($user()?->isLocked(time()));
    }

    public function testACorrectConfirmationPasswordResetsTheCounter(): void
    {
        $this->password('falsches-pw-1234', 'neues-pw-123');
        $this->password('falsches-pw-1234', 'neues-pw-123');
        self::assertSame(2, $this->userDao->find((string) $this->userDao->getUser()->getId())?->getFailedAttempts());

        self::assertSame(200, $this->password('geheimes-pw-1234', 'neues-pw-123')->getStatus());

        self::assertSame(0, $this->userDao->find((string) $this->userDao->getUser()->getId())?->getFailedAttempts());
    }

    public function testPasskeyActionsNeedTheCurrentPassword(): void
    {
        $device  = new FakeAuthenticator();
        $options = $this->call('POST', '/me/passkeys/options', ['currentPassword' => 'geheimes-pw-1234'])->getData()['options'];

        foreach ([[], ['currentPassword' => 'falsches-pw-1234']] as $body) {
            $response = $this->call('POST', '/me/passkeys/options', $body);
            self::assertSame(422, $response->getStatus());
            self::assertSame('currentPassword', $response->getData()['errors'][0]['field']);

            $response = $this->call('POST', '/me/passkeys', ['credential' => $device->register($options)] + $body);
            self::assertSame(422, $response->getStatus());
            self::assertSame('currentPassword', $response->getData()['errors'][0]['field']);
        }
        self::assertSame([], $this->call('GET', '/me/profile')->getData()['profile']['passkeys']);
        self::assertCount(0, $this->mails->nextPackage(10));
        // Two wrong passwords counted; a missing one does not.
        self::assertSame(2, $this->userDao->find((string) $this->userDao->getUser()->getId())?->getFailedAttempts());
    }

    public function testRemovingAPasskeyNeedsTheCurrentPassword(): void
    {
        $this->registerPasskey(new FakeAuthenticator());
        $id = $this->call('GET', '/me/profile')->getData()['profile']['passkeys'][0]['id'];

        foreach ([[], ['currentPassword' => 'falsches-pw-1234']] as $body) {
            $response = $this->call('DELETE', '/me/passkeys/' . $id, $body);
            self::assertSame(422, $response->getStatus());
            self::assertSame('Das aktuelle Passwort ist falsch', $response->getData()['error']);
        }
        self::assertCount(1, $this->call('GET', '/me/profile')->getData()['profile']['passkeys']);
    }

    public function testWithoutAPasswordAFreshPasskeyLoginConfirmsAndAnOlderOneDoesNot(): void
    {
        $users = new InMemoryUserDao('lea@meier.ch', '', Role::OFFICE, 'Lea', 'Meier');
        $fresh = new Session($users);
        $fresh->login($users->getUser(), Session::METHOD_PASSKEY);
        $old   = new Session($users);
        $old->login($users->getUser(), Session::METHOD_PASSKEY, time() - 6 * 60);
        $device = new FakeAuthenticator();

        $kernel  = $this->kernelFor($fresh, $users);
        $options = $kernel->handle(Request::create('POST', '/me/passkeys/options'))->getData()['options'];
        self::assertSame(201, $kernel->handle(Request::create('POST', '/me/passkeys', ['credential' => $device->register($options)]))->getStatus());

        $kernel   = $this->kernelFor($old, $users);
        $response = $kernel->handle(Request::create('POST', '/me/passkeys/options'));
        self::assertSame(422, $response->getStatus());
        self::assertSame('Bitte melde dich erneut mit Passkey oder Microsoft an, um diese Änderung zu bestätigen', $response->getData()['error']);
        $id = $kernel->handle(Request::create('GET', '/me/profile'))->getData()['profile']['passkeys'][0]['id'];
        self::assertSame(422, $kernel->handle(Request::create('DELETE', '/me/passkeys/' . $id))->getStatus());
    }

    public function testTheLastLoginMethodCannotBeRemoved(): void
    {
        // An account without password that only has one passkey.
        $users   = new InMemoryUserDao('lea@meier.ch', '', Role::OFFICE, 'Lea', 'Meier');
        $session = new Session($users);
        $session->login($users->getUser(), Session::METHOD_PASSKEY);
        $kernel  = $this->kernelFor($session, $users);
        $device  = new FakeAuthenticator();
        $options = $kernel->handle(Request::create('POST', '/me/passkeys/options'))->getData()['options'];
        $kernel->handle(Request::create('POST', '/me/passkeys', ['credential' => $device->register($options)]));
        $id = $kernel->handle(Request::create('GET', '/me/profile'))->getData()['profile']['passkeys'][0]['id'];

        $response = $kernel->handle(Request::create('DELETE', '/me/passkeys/' . $id));

        self::assertSame(422, $response->getStatus());
        self::assertSame('Die letzte Anmeldemethode kann nicht entfernt werden', $response->getData()['error']);
    }

    public function testNobodyCanRemoveAnotherPersonsPasskey(): void
    {
        $other = $this->userDao->add('peter@muster.ch', 'geheimes-pw-5678', Role::OFFICE, 'Peter', 'Muster');
        $id    = $this->passkeyDao->add((string) $other->getId(), 'cred', 'pem', 0, null);

        self::assertSame(404, $this->call('DELETE', '/me/passkeys/' . $id, ['currentPassword' => 'geheimes-pw-1234'])->getStatus());
        self::assertCount(1, $this->passkeyDao->findByPerson((string) $other->getId()));
    }

    public function testAccountsManagedAtMicrosoftCannotChangeCredentials(): void
    {
        $user = $this->userDao->find((string) $this->userDao->getUser()->getId());
        $user->setExternalId('oid-1');
        $this->userDao->save($user);

        self::assertTrue($this->call('GET', '/me/profile')->getData()['profile']['microsoftLinked']);
        foreach ([
            ['PUT', '/me/email', ['email' => 'x@y.ch', 'currentPassword' => 'geheimes-pw-1234']],
            ['PUT', '/me/password', ['currentPassword' => 'geheimes-pw-1234', 'newPassword' => 'neues-pw-123', 'newPasswordRepeat' => 'neues-pw-123']],
            ['POST', '/me/passkeys/options', []],
        ] as [$method, $path, $body]) {
            self::assertSame(403, $this->call($method, $path, $body)->getStatus(), "$method $path");
        }
    }

    public function testThePasskeyLoginRefusesUnknownPasskeysAndInactiveAccounts(): void
    {
        $device = new FakeAuthenticator();
        $this->registerPasskey($device);

        $kernel   = $this->kernelFor(new Session($this->userDao));
        $options  = $kernel->handle(Request::create('POST', '/auth/passkey/options'))->getData()['options'];
        $stranger = (new FakeAuthenticator())->sign($options);
        self::assertSame(401, $kernel->handle(Request::create('POST', '/auth/passkey/verify', ['credential' => $stranger]))->getStatus());

        // The challenge is used up: even the right device needs new options.
        self::assertSame(401, $kernel->handle(Request::create('POST', '/auth/passkey/verify', ['credential' => $device->sign($options)]))->getStatus());

        $user = $this->userDao->find((string) $this->userDao->getUser()->getId());
        $user->setActive(false);
        $this->userDao->save($user);
        $options = $kernel->handle(Request::create('POST', '/auth/passkey/options'))->getData()['options'];
        self::assertSame(403, $kernel->handle(Request::create('POST', '/auth/passkey/verify', ['credential' => $device->sign($options)]))->getStatus());
    }

    /**
     * Builds a kernel for a session.
     *
     * @param Session              $session The session.
     * @param InMemoryUserDao|null $users   Accounts; the ones of the test by default.
     */
    private function kernelFor(Session $session, ?InMemoryUserDao $users = null, ?\Clubhuesli\Tests\Fake\InMemoryAuthChallengeDao $challenges = null): ApiKernel
    {
        return new ApiKernel(
            new InMemoryPersonDao(),
            $users ?? $this->userDao,
            $session,
            null,
            null,
            null,
            $this->passkeyDao,
            $this->webAuthn,
            personNotificationDao: new \Clubhuesli\Tests\Fake\InMemoryPersonNotificationDao(),
            mailQueueDao: $this->mails,
            auditLogDao: new \Clubhuesli\Tests\Fake\InMemoryAuditLogDao(),
            registrationDao: new \Clubhuesli\Tests\Fake\InMemoryRegistrationDao(),
            authChallengeDao: $challenges ?? new \Clubhuesli\Tests\Fake\InMemoryAuthChallengeDao(),
            refreshTokenDao: new \Clubhuesli\Tests\Fake\InMemoryRefreshTokenDao()
        );
    }

    /**
     * @param array<string, mixed> $body Request body.
     */
    private function call(string $method, string $path, array $body = []): Response
    {
        return $this->kernel->handle(Request::create($method, $path, $body));
    }

    private function password(string $current, string $new, ?string $repeat = null): Response
    {
        return $this->call('PUT', '/me/password', [
            'currentPassword' => $current, 'newPassword' => $new, 'newPasswordRepeat' => $repeat ?? $new,
        ]);
    }

    private function registerPasskey(FakeAuthenticator $device, ?string $label = null): void
    {
        $options = $this->call('POST', '/me/passkeys/options', ['currentPassword' => 'geheimes-pw-1234'])->getData()['options'];
        $body    = ['credential' => $device->register($options), 'currentPassword' => 'geheimes-pw-1234'];
        if ($label !== null) {
            $body['label'] = $label;
        }
        $response = $this->call('POST', '/me/passkeys', $body);
        self::assertSame(201, $response->getStatus(), json_encode($response->getData()));
    }
}
