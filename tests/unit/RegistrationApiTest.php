<?php

declare(strict_types=1);

namespace Clubhuesli\Tests;

use Clubhuesli\Http\ApiKernel;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\NaturalPerson;
use Clubhuesli\Model\Role;
use Clubhuesli\Tests\Fake\InMemoryMailQueueDao;
use Clubhuesli\Tests\Fake\InMemoryPersonDao;
use Clubhuesli\Tests\Fake\InMemoryPersonNotificationDao;
use Clubhuesli\Tests\Fake\InMemoryRecoveryRequestDao;
use Clubhuesli\Tests\Fake\InMemoryRegistrationDao;
use Clubhuesli\Tests\Fake\InMemoryUserDao;
use PHPUnit\Framework\TestCase;

/**
 * Self-registration of helpers (`/auth/registration`).
 */
final class RegistrationApiTest extends TestCase
{
    private InMemoryUserDao $userDao;

    private InMemoryPersonDao $personDao;

    private InMemoryMailQueueDao $mails;

    private InMemoryRegistrationDao $registrations;

    private InMemoryRecoveryRequestDao $requests;

    private InMemoryPersonNotificationDao $notifications;

    private ApiKernel $kernel;

    protected function setUp(): void
    {
        $this->userDao       = new InMemoryUserDao('anna@muster.ch', 'geheimes-pw-1234', Role::OFFICE, 'Anna', 'Muster');
        $this->personDao     = new InMemoryPersonDao();
        $this->mails         = new InMemoryMailQueueDao();
        $this->registrations = new InMemoryRegistrationDao();
        $this->requests      = new InMemoryRecoveryRequestDao();
        $this->notifications = new InMemoryPersonNotificationDao();
        $this->kernel        = $this->kernelFor(new Session($this->userDao));
    }

    public function testARegistrationOnlySendsAMailAndCreatesNothing(): void
    {
        $response = $this->register();

        self::assertSame(200, $response->getStatus());
        self::assertSame(1, $this->registrations->countOpen());
        self::assertCount(0, $this->personDao->findAll());
        $mails = $this->mails->nextPackage(10);
        self::assertCount(1, $mails);
        self::assertSame('heidi@helfer.ch', $mails[0]['to']);
        self::assertMatchesRegularExpression('/\?registration=[A-Za-z0-9_-]{43}/', $mails[0]['body']);
        self::assertStringContainsString('48 Stunden', $mails[0]['body']);
    }

    public function testTheLinkCreatesThePersonAndTheAccountAndLogsIn(): void
    {
        $this->register();
        $token = $this->token();

        self::assertSame('valid', $this->call('POST', '/auth/registration/check', ['token' => $token])->getData()['status']);
        $response = $this->complete($token, 'geheimes-passwort-1');

        self::assertSame(200, $response->getStatus());
        self::assertSame('Heidi Helfer', $response->getData()['user']['displayName']);
        $persons = $this->personDao->findAll();
        self::assertCount(1, $persons);
        self::assertSame('heidi@helfer.ch', $persons[0]->getEmail());
        self::assertSame('079 123 45 67', $persons[0]->getPhone());
        self::assertNotInstanceOf(\Clubhuesli\Model\TeamMember::class, $persons[0]);
        $account = $this->userDao->find((string) $persons[0]->getId());
        self::assertTrue($account?->verifyPassword('geheimes-passwort-1'));
        self::assertSame([], $account?->getRoles());
        self::assertSame([(string) $persons[0]->getId()], $this->registrations->selfRegisteredIds());
    }

    public function testTheOfficeIsToldAboutTheNewPerson(): void
    {
        $this->register();
        $this->complete($this->token(), 'geheimes-passwort-1');

        $id = (string) $this->personDao->findAll()[0]->getId();
        $pending = $this->notifications->findPending(\Clubhuesli\Dao\PersonNotificationDao::KIND_PERSON_CREATED);
        self::assertCount(1, $pending);
        self::assertSame($id, $pending[0]['personId']);
        self::assertSame($id, $pending[0]['createdBy']);
    }

    public function testTheLinkCanBeUsedOnlyOnce(): void
    {
        $this->register();
        $token = $this->token();
        $this->complete($token, 'geheimes-passwort-1');

        self::assertSame(410, $this->complete($token, 'anderes-passwort-12')->getStatus());
        self::assertSame('used', $this->call('POST', '/auth/registration/check', ['token' => $token])->getData()['status']);
        self::assertCount(1, $this->personDao->findAll());
    }

    public function testAnExpiredOrUnknownLinkIsRefused(): void
    {
        $this->register();
        $token = $this->token();
        $this->registrations->age(49);

        self::assertSame('expired', $this->call('POST', '/auth/registration/check', ['token' => $token])->getData()['status']);
        self::assertSame(410, $this->complete($token, 'geheimes-passwort-1')->getStatus());
        self::assertSame('invalid', $this->call('POST', '/auth/registration/check', ['token' => 'quatsch'])->getData()['status']);
        self::assertSame(404, $this->complete('quatsch', 'geheimes-passwort-1')->getStatus());
        self::assertCount(0, $this->personDao->findAll());
    }

    public function testAWeakPasswordKeepsTheLinkUsable(): void
    {
        $this->register();
        $token = $this->token();

        self::assertSame(422, $this->complete($token, 'kurz')->getStatus());
        self::assertSame(422, $this->complete($token, 'geheimes-passwort-1', 'anderes-passwort-12')->getStatus());
        self::assertCount(0, $this->personDao->findAll());
        self::assertSame(200, $this->complete($token, 'geheimes-passwort-1')->getStatus());
    }

    public function testEveryFieldIsCheckedAndTheErrorsNameTheFields(): void
    {
        $response = $this->call('POST', '/auth/registration', ['firstName' => '', 'lastName' => 'H', 'email' => 'kein-email', 'phone' => 'abc']);

        self::assertSame(422, $response->getStatus());
        $fields = array_column($response->getData()['errors'], 'field');
        foreach (['firstName', 'lastName', 'email', 'phone', 'consent'] as $field) {
            self::assertContains($field, $fields, $field);
        }
        self::assertCount(0, $this->mails->nextPackage(10));
        self::assertSame(0, $this->registrations->countOpen());

        $missing = $this->call('POST', '/auth/registration', ['firstName' => 'Heidi', 'lastName' => 'Helfer', 'consent' => true]);
        self::assertSame(['email', 'phone'], array_column($missing->getData()['errors'], 'field'));
    }

    public function testAKnownAddressWithTheSameNameGetsAHintAndTheSameAnswer(): void
    {
        $fresh = $this->register();
        $mailsBefore = count($this->mails->nextPackage(10));

        $known = $this->call('POST', '/auth/registration', $this->form(['firstName' => 'Anna', 'lastName' => 'Muster', 'email' => 'anna@muster.ch']));

        self::assertSame($fresh->getData(), $known->getData());
        self::assertSame(200, $known->getStatus());
        self::assertSame(1, $this->registrations->countOpen(), 'no new registration');
        $mails = $this->mails->nextPackage(10);
        self::assertCount($mailsBefore + 1, $mails);
        $last = end($mails);
        self::assertSame('anna@muster.ch', $last['to']);
        self::assertStringContainsString('besteht bereits ein Konto', $last['body']);
        self::assertStringContainsString('Zugang vergessen', $last['body']);
        self::assertStringNotContainsString('registration=', $last['body']);
    }

    public function testAKnownAddressWithAnotherNameRegistersANewPerson(): void
    {
        $response = $this->call('POST', '/auth/registration', $this->form(['firstName' => 'Peter', 'lastName' => 'Muster', 'email' => 'anna@muster.ch']));

        self::assertSame(200, $response->getStatus());
        self::assertSame(1, $this->registrations->countOpen());
        $this->complete($this->token(), 'geheimes-passwort-1');
        self::assertCount(2, $this->userDao->findByEmail('anna@muster.ch'));
    }

    public function testAPersonWithoutAccountGetsAHintAboutTheInvitation(): void
    {
        $person = NaturalPerson::fromArray(['firstName' => 'Heidi', 'lastName' => 'Helfer', 'email' => 'heidi@helfer.ch']);
        $this->personDao->save($person);
        $this->userDao->addForPerson($person, '');

        $response = $this->register();

        self::assertSame(200, $response->getStatus());
        self::assertSame(0, $this->registrations->countOpen());
        $mails = $this->mails->nextPackage(10);
        self::assertCount(1, $mails);
        self::assertStringContainsString('noch nicht aktiviert', $mails[0]['body']);
        self::assertStringNotContainsString('registration=', $mails[0]['body']);
        self::assertStringNotContainsString('invitation=', $mails[0]['body']);
    }

    public function testTheLinkIsRefusedWhenTheSamePersonExistsInTheMeantime(): void
    {
        $this->register();
        $token = $this->token();
        $person = NaturalPerson::fromArray(['firstName' => 'Heidi', 'lastName' => 'Helfer', 'email' => 'heidi@helfer.ch']);
        $this->personDao->save($person);
        $this->userDao->addForPerson($person, 'geheimes-pw-1234');

        self::assertSame(404, $this->complete($token, 'geheimes-passwort-1')->getStatus());
        self::assertCount(1, $this->personDao->findAll());
    }

    public function testTheHoneypotFieldDoesNothing(): void
    {
        $response = $this->call('POST', '/auth/registration', $this->form(['website' => 'http://spam.example']));

        self::assertSame(200, $response->getStatus());
        self::assertSame(0, $this->registrations->countOpen());
        self::assertCount(0, $this->mails->nextPackage(10));
    }

    public function testAnAddressGetsAtMostThreeMailsPerHourWithTheSameAnswer(): void
    {
        $answers = [];
        for ($i = 0; $i < 5; $i++) {
            $answers[] = $this->register()->getData();
        }

        self::assertCount(3, $this->mails->nextPackage(10));
        self::assertCount(1, array_unique(array_map('serialize', $answers)));
    }

    public function testAnIpAddressIsLimitedToTenRegistrationsPerHour(): void
    {
        for ($i = 0; $i < 10; $i++) {
            self::assertSame(200, $this->call('POST', '/auth/registration', $this->form(['email' => "h$i@helfer.ch"]))->getStatus());
        }

        self::assertSame(429, $this->call('POST', '/auth/registration', $this->form(['email' => 'x@helfer.ch']))->getStatus());
    }

    public function testASelfRegisteredHelperHasTheBasicAccessOnly(): void
    {
        $this->register();
        $this->complete($this->token(), 'geheimes-passwort-1');

        foreach ([
            ['GET', '/persons'], ['POST', '/persons'], ['GET', '/groups'], ['POST', '/groups'], ['POST', '/seasons'],
            ['GET', '/licenses'], ['GET', '/helper/events'], ['GET', '/helper/statistics'], ['GET', '/helper/quotas'],
        ] as [$method, $path]) {
            self::assertSame(403, $this->call($method, $path)->getStatus(), "$method $path");
        }
        self::assertSame(200, $this->call('GET', '/me/profile')->getStatus());
        self::assertSame(200, $this->call('GET', '/helper/available')->getStatus());
        self::assertSame(200, $this->call('GET', '/helper/my-assignments')->getStatus());
    }

    public function testASelfRegisteredHelperCanEditTheProfile(): void
    {
        $this->register();
        $this->complete($this->token(), 'geheimes-passwort-1');

        $response = $this->call('PUT', '/me/profile', ['currentPassword' => 'geheimes-passwort-1', 'phone' => '078 999 88 77', 'birthDate' => '1990-01-31']);

        self::assertSame(200, $response->getStatus());
        self::assertSame('078 999 88 77', $this->personDao->findAll()[0]->getPhone());
    }

    public function testThePersonListMarksSelfRegisteredPersons(): void
    {
        $this->register();
        $this->complete($this->token(), 'geheimes-passwort-1');

        $office  = new InMemoryUserDao('office@example.org', 'geheimes-pw-1234', Role::OFFICE, 'Olga', 'Office');
        $session = new Session($office);
        $session->login($office->getUser());
        $kernel  = $this->kernelFor($session, $office);
        $list    = $kernel->handle(Request::create('GET', '/persons'))->getData()['persons'];

        self::assertCount(1, $list);
        self::assertTrue($list[0]['selfRegistered']);
    }

    /**
     * @param array<string, mixed> $override Fields to replace.
     *
     * @return array<string, mixed> A valid registration.
     */
    private function form(array $override = []): array
    {
        return $override + [
            'firstName' => 'Heidi', 'lastName' => 'Helfer', 'phone' => '079 123 45 67', 'email' => 'heidi@helfer.ch', 'consent' => true,
        ];
    }

    private function register(): Response
    {
        return $this->call('POST', '/auth/registration', $this->form());
    }

    /**
     * Returns the token of the last mail with a confirmation link.
     */
    private function token(): string
    {
        $mails = $this->mails->nextPackage(100);
        for ($i = count($mails) - 1; $i >= 0; $i--) {
            if (preg_match('/\?registration=([A-Za-z0-9_-]+)/', $mails[$i]['body'], $match) === 1) {
                return $match[1];
            }
        }
        self::fail('Keine Mail mit Bestätigungslink');
    }

    private function complete(string $token, string $password, ?string $repeat = null): Response
    {
        return $this->call('POST', '/auth/registration/complete', [
            'token' => $token, 'password' => $password, 'passwordRepeat' => $repeat ?? $password,
        ]);
    }

    private function kernelFor(Session $session, ?InMemoryUserDao $users = null): ApiKernel
    {
        return new ApiKernel(
            $this->personDao,
            $users ?? $this->userDao,
            $session,
            personNotificationDao: $this->notifications,
            mailQueueDao: $this->mails,
            recoveryRequestDao: $this->requests,
            accountTokenDao: new \Clubhuesli\Tests\Fake\InMemoryAccountTokenDao(),
            registrationDao: $this->registrations,
            auditLogDao: new \Clubhuesli\Tests\Fake\InMemoryAuditLogDao(),
            authChallengeDao: new \Clubhuesli\Tests\Fake\InMemoryAuthChallengeDao(),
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
}
