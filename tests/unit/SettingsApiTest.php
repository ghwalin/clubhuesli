<?php

declare(strict_types=1);

namespace Clubhuesli\Tests;

use Clubhuesli\Config;
use Clubhuesli\Http\ApiKernel;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Mail\MailTransportFactory;
use Clubhuesli\Mail\PhpMailTransport;
use Clubhuesli\Mail\SmtpMailTransport;
use Clubhuesli\Model\Role;
use Clubhuesli\Service\SettingsService;
use Clubhuesli\Tests\Fake\InMemoryPersonDao;
use Clubhuesli\Tests\Fake\InMemorySettingDao;
use Clubhuesli\Tests\Fake\RecordingMailTransport;
use Clubhuesli\Tests\Fake\InMemoryUserDao;
use PHPUnit\Framework\TestCase;

/**
 * Tests the settings of the mail server and CashCtrl through the JSON API.
 */
final class SettingsApiTest extends TestCase
{
    private const OAUTH = [
        'transport' => 'oauth2', 'from' => 'info@example.org', 'host' => 'smtp.office365.com', 'port' => '587', 'encryption' => 'starttls',
        'user' => 'info@example.org', 'tenantId' => 'tenant', 'clientId' => 'client', 'clientSecret' => 'sehr-geheim',
    ];

    private InMemorySettingDao $dao;

    private InMemoryUserDao $userDao;

    private Session $session;

    private RecordingMailTransport $mails;

    private ApiKernel $kernel;

    protected function setUp(): void
    {
        Config::set(['jwt' => ['secret' => str_repeat('k', 32)], 'mail_from' => 'alt@example.org', 'smtp' => ['host' => 'alt.example.org', 'user' => 'alt', 'pass' => 'alt-pw']]);
        $this->dao     = new InMemorySettingDao();
        $this->userDao = new InMemoryUserDao();
        $this->session = new Session($this->userDao);
        $this->session->login($this->userDao->getUser());
        $this->kernel = new ApiKernel(new InMemoryPersonDao(), $this->userDao, $this->session, refreshTokenDao: new \Clubhuesli\Tests\Fake\InMemoryRefreshTokenDao(), settingDao: $this->dao, testMailTransport: $this->mails = new RecordingMailTransport());
    }

    protected function tearDown(): void
    {
        Config::set(null);
    }

    public function testTheConfigurationFileAppliesUntilTheFirstSave(): void
    {
        $data = $this->send('GET', '/settings')->getData();

        self::assertFalse($data['mail']['saved']);
        self::assertSame(['password', 'alt.example.org', 'alt@example.org', true], [$data['mail']['transport'], $data['mail']['host'], $data['mail']['from'], $data['mail']['passSet']]);
        self::assertStringNotContainsString('alt-pw', (string) json_encode($data));
    }

    public function testSecretsAreEncryptedKeptAndNeverReturned(): void
    {
        $response = $this->send('PUT', '/settings/mail', self::OAUTH);

        self::assertSame(200, $response->getStatus(), (string) json_encode($response->getData()));
        self::assertStringNotContainsString('sehr-geheim', (string) json_encode([$response->getData(), $this->dao->sections]));
        self::assertTrue($response->getData()['mail']['clientSecretSet']);

        $this->send('PUT', '/settings/mail', ['clientSecret' => '', 'from' => 'neu@example.org'] + self::OAUTH);
        $mail = (new SettingsService($this->dao))->mail();

        self::assertSame(['neu@example.org', 'sehr-geheim', 'xoauth2'], [$mail['from'], $mail['smtp']['client_secret'], $mail['smtp']['auth']]);
        self::assertInstanceOf(SmtpMailTransport::class, MailTransportFactory::create(new SettingsService($this->dao)));
    }

    public function testAStoredSecretIsNotSentToAnotherServer(): void
    {
        $this->send('PUT', '/settings/mail', self::OAUTH);

        $response = $this->send('PUT', '/settings/mail', ['clientSecret' => '', 'host' => 'boese.example.com'] + self::OAUTH);

        self::assertSame(422, $response->getStatus());
        self::assertSame('clientSecret', $response->getData()['errors'][0]['field']);
    }

    public function testMailSystemOfTheServerReplacesTheConfigurationFile(): void
    {
        $this->send('PUT', '/settings/mail', ['transport' => 'system', 'from' => 'info@example.org']);

        self::assertInstanceOf(PhpMailTransport::class, MailTransportFactory::create(new SettingsService($this->dao)));
    }

    public function testInvalidValuesAreRefused(): void
    {
        foreach ([['from' => 'x'], ['host' => "a\r\nRCPT"], ['port' => '0'], ['encryption' => 'none'], ['user' => "a\nb"]] as $change) {
            self::assertSame(422, $this->send('PUT', '/settings/mail', $change + self::OAUTH)->getStatus(), (string) json_encode($change));
        }
        self::assertSame(422, $this->send('PUT', '/settings/cashctrl', ['organisation' => 'evil.com/x', 'apiKey' => 'k'])->getStatus());
        self::assertSame([], $this->dao->sections);
    }

    public function testCashCtrlKeyIsKeptAndRemovedWithTheOrganisation(): void
    {
        self::assertSame(422, $this->send('PUT', '/settings/cashctrl', ['organisation' => 'verein'])->getStatus());

        $this->send('PUT', '/settings/cashctrl', ['organisation' => 'verein', 'apiKey' => 'schluessel', 'sequenceNumberId' => '3']);
        $this->send('PUT', '/settings/cashctrl', ['organisation' => 'verein', 'apiKey' => '']);

        self::assertSame(['organisation' => 'verein', 'api_key' => 'schluessel', 'sequence_number_id' => null], (new SettingsService($this->dao))->cashCtrl());

        $this->send('PUT', '/settings/cashctrl', ['organisation' => '']);
        self::assertSame('', (new SettingsService($this->dao))->cashCtrl()['api_key']);
    }

    public function testAChangedKeyIsReported(): void
    {
        $this->send('PUT', '/settings/cashctrl', ['organisation' => 'verein', 'apiKey' => 'schluessel']);
        Config::set(['jwt' => ['secret' => str_repeat('n', 32)]]);

        $data = $this->send('GET', '/settings')->getData()['cashctrl'];

        self::assertTrue($data['secretLost']);
        self::assertFalse($data['apiKeySet']);
    }

    public function testATestMailGoesToTheEnteredOrTheOwnAddress(): void
    {
        $own = $this->userDao->getUser()->getEmail();

        self::assertSame($own, $this->send('POST', '/settings/mail/test', ['to' => ''])->getData()['to']);
        self::assertSame(200, $this->send('POST', '/settings/mail/test', ['to' => 'ziel@example.org'])->getStatus());
        self::assertSame([$own, 'ziel@example.org'], array_column($this->mails->sent, 'to'));
        self::assertSame(422, $this->send('POST', '/settings/mail/test', ['to' => 'x'])->getStatus());
    }

    public function testAFailedTestMailNamesTheReason(): void
    {
        $this->mails->failing = true;

        $response = $this->send('POST', '/settings/mail/test', ['to' => 'ziel@example.org']);

        self::assertSame(502, $response->getStatus());
        self::assertStringContainsString('Mailserver nicht erreichbar', $response->getData()['error']);
    }

    public function testOnlyTheAdminHasAccess(): void
    {
        foreach ([Role::OFFICE, Role::FINANCE] as $role) {
            $user = $this->userDao->getUser();
            $user->setRoles([$role]);
            $this->userDao->save($user);
            $this->session->login($user);
            self::assertSame(403, $this->send('GET', '/settings')->getStatus());
            self::assertSame(403, $this->send('PUT', '/settings/mail', self::OAUTH)->getStatus());
            self::assertSame(403, $this->send('POST', '/settings/mail/test')->getStatus());
        }
        $this->session->logout();
        self::assertSame(401, $this->send('GET', '/settings')->getStatus());
    }

    /** @param array<string, mixed> $body */
    private function send(string $method, string $path, array $body = []): Response
    {
        return $this->kernel->handle(Request::create($method, $path, $body));
    }
}
