<?php

declare(strict_types=1);

namespace Clubhuesli\Mail;

use Clubhuesli\Config;
use RuntimeException;

/**
 * Sends mails over SMTP to the server configured in `smtp` (`host`, `port`, optional `user`, `pass`,
 * `encryption` = `none`|`starttls`|`ssl`, `timeout`); the sender is `mail_from`.
 *
 * Every mail opens its own connection, which is fine for the few mails of the application.
 */
final class SmtpMailTransport implements MailTransport
{
    /** @var resource|null The open connection. */
    private $socket = null;

    /**
     * @param array<string, mixed>|null $settings Settings of the server; defaults to the `smtp` section of the configuration.
     * @param string|null               $from     Sender; defaults to `mail_from` of the configuration.
     */
    public function __construct(private readonly ?array $settings = null, private readonly ?string $from = null)
    {
    }

    /**
     * {@inheritDoc}
     */
    public function send(string $to, string $subject, string $body, ?MailOptions $options = null): void
    {
        if (preg_match('/[\r\n<>]/', $to . $subject) === 1) {
            throw new RuntimeException('Ungültige Zeichen in Adresse oder Betreff');
        }
        $settings = $this->settings ?? (array) Config::get('smtp', []);
        $from     = $this->from ?? (string) Config::get('mail_from', '');
        $host     = (string) ($settings['host'] ?? '');
        if ($host === '' || $from === '') {
            throw new RuntimeException('SMTP ist nicht konfiguriert (smtp.host und mail_from)');
        }
        $encryption = (string) ($settings['encryption'] ?? 'none');
        $port       = (int) ($settings['port'] ?? ($encryption === 'ssl' ? 465 : 25));
        $timeout    = (int) ($settings['timeout'] ?? 10);

        $errno  = 0;
        $error  = '';
        $socket = @stream_socket_client(($encryption === 'ssl' ? 'ssl://' : 'tcp://') . "{$host}:{$port}", $errno, $error, $timeout);
        if ($socket === false) {
            throw new RuntimeException("Der Mailserver {$host}:{$port} ist nicht erreichbar ({$error})");
        }
        stream_set_timeout($socket, $timeout);
        $this->socket = $socket;
        try {
            $this->expect(220);
            $this->command('EHLO ' . (gethostname() ?: 'localhost'), 250);
            if ($encryption === 'starttls') {
                $this->command('STARTTLS', 220);
                if (stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) !== true) {
                    throw new RuntimeException('Die verschlüsselte Verbindung zum Mailserver ist fehlgeschlagen');
                }
                $this->command('EHLO ' . (gethostname() ?: 'localhost'), 250);
            }
            if (($settings['user'] ?? '') !== '') {
                $this->command('AUTH LOGIN', 334);
                $this->command(base64_encode((string) $settings['user']), 334);
                $this->command(base64_encode((string) ($settings['pass'] ?? '')), 235);
            }
            $this->command("MAIL FROM:<{$from}>", 250);
            $this->command("RCPT TO:<{$to}>", 250);
            $this->command('DATA', 354);
            $this->write($this->message($from, $to, $subject, $body, $options) . "\r\n.");
            $this->expect(250);
            $this->command('QUIT', 221, false);
        } finally {
            fclose($socket);
            $this->socket = null;
        }
    }

    /**
     * Builds headers and body of the mail; every part is base64 encoded, so no line needs dot-stuffing.
     *
     * @param string           $from    Sender.
     * @param string           $to      Recipient.
     * @param string           $subject Subject.
     * @param string           $body    Plain-text body.
     * @param MailOptions|null $options Extras of the mail.
     *
     * @return string The message.
     */
    private function message(string $from, string $to, string $subject, string $body, ?MailOptions $options): string
    {
        $message = MimeMessage::build($from, $body, $options);
        $headers = [
            "To: {$to}",
            'Subject: ' . MimeMessage::word($subject),
            'Date: ' . gmdate('D, d M Y H:i:s') . ' +0000',
            ...$message['headers'],
        ];

        return implode("\r\n", $headers) . "\r\n\r\n" . $message['body'];
    }

    /**
     * Sends a command and checks the reply.
     *
     * @param string $line     The command.
     * @param int    $expected Expected reply code.
     * @param bool   $strict   Whether another reply code is an error.
     */
    private function command(string $line, int $expected, bool $strict = true): void
    {
        $this->write($line);
        if ($strict) {
            $this->expect($expected);
        }
    }

    /**
     * Writes a line.
     *
     * @param string $line The line without line break.
     */
    private function write(string $line): void
    {
        if (fwrite($this->socket, $line . "\r\n") === false) {
            throw new RuntimeException('Die Verbindung zum Mailserver wurde unterbrochen');
        }
    }

    /**
     * Reads a (multi-line) reply and checks its code.
     *
     * @param int $expected Expected reply code.
     *
     * @throws RuntimeException When the code differs or the server does not answer.
     */
    private function expect(int $expected): void
    {
        $reply = '';
        do {
            $line = fgets($this->socket, 1024);
            if ($line === false) {
                throw new RuntimeException('Der Mailserver antwortet nicht');
            }
            $reply = $line;
        } while (strlen($line) >= 4 && $line[3] === '-');
        if ((int) substr($reply, 0, 3) !== $expected) {
            throw new RuntimeException('Der Mailserver hat die Nachricht nicht angenommen: ' . trim($reply));
        }
    }
}
