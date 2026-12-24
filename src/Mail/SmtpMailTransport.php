<?php

declare(strict_types=1);

namespace Clubhuesli\Mail;

use Clubhuesli\Config;
use RuntimeException;

/**
 * Sends mails over SMTP to the server configured in `smtp` (`host`, `port`, optional `user`, `pass`,
 * `encryption` = `none`|`starttls`|`ssl`, `timeout`); the sender is `mail_from`.
 * With `auth` = `xoauth2` the login uses a token of Microsoft instead of a password (Exchange Online), see
 * {@see MicrosoftMailToken}.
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
     * @param MicrosoftMailToken|null   $token    Token for `xoauth2`; defaults to one built from the settings.
     */
    public function __construct(
        private readonly ?array $settings = null,
        private readonly ?string $from = null,
        private ?MicrosoftMailToken $token = null,
    ) {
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

        $oauth = strtolower((string) ($settings['auth'] ?? '')) === 'xoauth2';
        if ($oauth && $encryption === 'none' && !in_array($host, ['127.0.0.1', 'localhost'], true)) {
            throw new MailAuthException('xoauth2 braucht eine verschlüsselte Verbindung (smtp.encryption)');
        }
        // Fetched before connecting: a refused token needs no connection to the mail server.
        $token = null;
        if ($oauth) {
            $this->token ??= new MicrosoftMailToken($settings);
            $token = $this->token->get();
        }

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
            $user = (string) ($settings['user'] ?? '');
            if ($token !== null) {
                $this->authenticateWithToken($user !== '' ? $user : $from, $token);
            } elseif ($user !== '') {
                $this->authenticate($user, (string) ($settings['pass'] ?? ''));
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
     * Logs in with user and password.
     *
     * @throws MailAuthException When the server refuses the login.
     */
    private function authenticate(string $user, string $password): void
    {
        try {
            $this->command('AUTH LOGIN', 334);
            $this->command(base64_encode($user), 334);
            $this->command(base64_encode($password), 235);
        } catch (RuntimeException $exception) {
            throw new MailAuthException('Die Anmeldung am Mailserver ist fehlgeschlagen: ' . $exception->getMessage(), 0, $exception);
        }
    }

    /**
     * Logs in with SASL XOAUTH2.
     *
     * @throws MailAuthException When the server refuses the token.
     */
    private function authenticateWithToken(string $user, string $token): void
    {
        $this->write('AUTH XOAUTH2 ' . base64_encode("user={$user}\x01auth=Bearer {$token}\x01\x01"));
        $reply = $this->reply();
        if (str_starts_with($reply, '334')) {
            // The server sends details of the refusal first; an empty line asks for the final answer.
            $this->write('');
            $reply = $this->reply();
        }
        if (!str_starts_with($reply, '235')) {
            throw new MailAuthException('Die Anmeldung am Mailserver ist fehlgeschlagen: ' . trim($reply));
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
        $reply = $this->reply();
        if ((int) substr($reply, 0, 3) !== $expected) {
            throw new RuntimeException('Der Mailserver hat die Nachricht nicht angenommen: ' . trim($reply));
        }
    }

    /** @return string The last line of the next (multi-line) reply. */
    private function reply(): string
    {
        do {
            $line = fgets($this->socket, 1024);
            if ($line === false) {
                throw new RuntimeException('Der Mailserver antwortet nicht');
            }
            $reply = $line;
        } while (strlen($line) >= 4 && $line[3] === '-');

        return $reply;
    }
}
