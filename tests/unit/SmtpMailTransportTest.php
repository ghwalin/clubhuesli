<?php

declare(strict_types=1);

namespace Clubhuesli\Tests;

use Clubhuesli\Config;
use Clubhuesli\Mail\MailAuthException;
use Clubhuesli\Mail\MailTransportFactory;
use Clubhuesli\Mail\MicrosoftMailToken;
use Clubhuesli\Mail\PhpMailTransport;
use Clubhuesli\Mail\SmtpMailTransport;
use Clubhuesli\Service\SettingsService;
use Clubhuesli\Tests\Fake\InMemorySettingDao;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Tests the SMTP transport against the local SMTP sink (`bin/smtp_sink.py`), which stores mails instead of sending them.
 */
final class SmtpMailTransportTest extends TestCase
{
    /** @var resource|null The sink process. */
    private $process = null;

    /** @var string Directory of the stored mails. */
    private string $directory = '';

    /** @var int Port of the sink. */
    private int $port = 0;

    protected function setUp(): void
    {
        if (trim((string) shell_exec('command -v python3')) === '') {
            $this->markTestSkipped('python3 fehlt');
        }
        $probe      = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        $this->port = (int) substr((string) stream_socket_get_name($probe, false), strrpos((string) stream_socket_get_name($probe, false), ':') + 1);
        fclose($probe);
        $this->directory = sys_get_temp_dir() . '/clubhuesli-sink-' . bin2hex(random_bytes(4));
        $this->process   = proc_open(
            ['python3', dirname(__DIR__, 2) . '/bin/smtp_sink.py', '--port', (string) $this->port, '--dir', $this->directory, '--token', 'good-token'],
            [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes
        );
        for ($i = 0; $i < 50; $i++) {
            $socket = @stream_socket_client("tcp://127.0.0.1:{$this->port}");
            if ($socket !== false) {
                fclose($socket);

                return;
            }
            usleep(100000);
        }
        $this->fail('Der SMTP-Sink startet nicht');
    }

    protected function tearDown(): void
    {
        if (is_resource($this->process)) {
            proc_terminate($this->process);
            proc_close($this->process);
        }
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            unlink($file);
        }
        if (is_dir($this->directory)) {
            rmdir($this->directory);
        }
    }

    public function testSendsTheMailToTheSink(): void
    {
        (new SmtpMailTransport(['host' => '127.0.0.1', 'port' => $this->port], 'club@example.org'))
            ->send('anna@example.org', 'Helfer gesucht: Heimspiel äöü', "Zeile 1\n.Punkt\nEnde");

        $files = glob($this->directory . '/*.eml');
        $this->assertCount(1, $files);
        $raw = (string) file_get_contents($files[0]);
        $this->assertStringContainsString('X-Sink-To: anna@example.org', $raw);
        $this->assertStringContainsString('X-Sink-From: club@example.org', $raw);
        $this->assertStringContainsString('Subject: =?UTF-8?B?' . base64_encode('Helfer gesucht: Heimspiel äöü') . '?=', $raw);
        $body = base64_decode(substr($raw, (int) strpos($raw, "\r\n\r\n") + 4));
        $this->assertSame("Zeile 1\n.Punkt\nEnde", $body);
    }

    public function testLogsInWithTheTokenAndAsksForItOnlyOnce(): void
    {
        $requests = [];
        $transport = $this->oauthTransport(function (string $url, array $form) use (&$requests): array {
            $requests[] = [$url, $form];

            return [200, '{"access_token":"good-token","expires_in":3600}'];
        });
        $transport->send('anna@example.org', 'x', 'y');
        $transport->send('beat@example.org', 'x', 'y');

        $files = glob($this->directory . '/*.eml');
        $this->assertCount(2, $files);
        $this->assertStringContainsString('X-Sink-User: info@example.org', (string) file_get_contents($files[0]));
        $this->assertCount(1, $requests);
        $this->assertSame('https://login.microsoftonline.com/tenant-1/oauth2/v2.0/token', $requests[0][0]);
        $this->assertSame('client_credentials', $requests[0][1]['grant_type']);
        $this->assertSame('https://outlook.office365.com/.default', $requests[0][1]['scope']);
    }

    public function testRefusedTokenIsAnAuthenticationError(): void
    {
        $this->expectException(MailAuthException::class);
        $this->expectExceptionMessage('535 5.7.3');
        $this->oauthTransport(static fn (): array => [200, '{"access_token":"wrong"}'])->send('anna@example.org', 'x', 'y');
    }

    public function testExpiredSecretNamesTheReason(): void
    {
        $this->expectException(MailAuthException::class);
        $this->expectExceptionMessage('AADSTS7000222: expired');
        $this->oauthTransport(static fn (): array => [401, '{"error":"invalid_client","error_description":"AADSTS7000222: expired\r\nTrace"}'])
            ->send('anna@example.org', 'x', 'y');
    }

    public function testNoTokenOverAnUnencryptedConnectionToAnotherHost(): void
    {
        $this->expectException(MailAuthException::class);
        (new SmtpMailTransport(['host' => 'mail.example.org', 'auth' => 'xoauth2'], 'club@example.org'))->send('a@example.org', 'x', 'y');
    }

    private function oauthTransport(callable $http): SmtpMailTransport
    {
        $settings = [
            'host' => '127.0.0.1', 'port' => $this->port, 'auth' => 'xoauth2', 'user' => 'info@example.org',
            'tenant_id' => 'tenant-1', 'client_id' => 'client-1', 'client_secret' => 'secret',
        ];

        return new SmtpMailTransport($settings, 'info@example.org', new MicrosoftMailToken($settings, $http));
    }

    public function testFailsWhenTheServerIsNotReachable(): void
    {
        $this->expectException(RuntimeException::class);
        (new SmtpMailTransport(['host' => '127.0.0.1', 'port' => 1, 'timeout' => 1], 'club@example.org'))->send('a@example.org', 'x', 'y');
    }

    public function testRefusesLineBreaksInTheSubject(): void
    {
        $this->expectException(RuntimeException::class);
        (new SmtpMailTransport(['host' => '127.0.0.1', 'port' => $this->port], 'club@example.org'))->send('a@example.org', "x\r\nBcc: b@example.org", 'y');
    }

    public function testFailsWithoutConfiguration(): void
    {
        $this->expectException(RuntimeException::class);
        (new SmtpMailTransport([], 'club@example.org'))->send('a@example.org', 'x', 'y');
    }

    public function testFactoryFallsBackToTheMailSystem(): void
    {
        Config::set(['smtp' => []]);
        try {
            $this->assertInstanceOf(PhpMailTransport::class, MailTransportFactory::create(new SettingsService(new InMemorySettingDao())));
        } finally {
            Config::set(null);
        }
    }
}
