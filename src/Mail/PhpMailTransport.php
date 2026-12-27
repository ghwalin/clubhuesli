<?php

declare(strict_types=1);

namespace Clubhuesli\Mail;

use Clubhuesli\Config;
use RuntimeException;

/**
 * Hands mails to the mail system of the server with PHP's `mail()`; the sender comes from the settings.
 */
final class PhpMailTransport implements MailTransport
{
    /**
     * @param string|null $from Sender; defaults to `mail_from` of the configuration.
     */
    public function __construct(private readonly ?string $from = null)
    {
    }

    /**
     * {@inheritDoc}
     */
    public function send(string $to, string $subject, string $body, ?MailOptions $options = null): void
    {
        if (preg_match('/[\r\n]/', $to . $subject) === 1) {
            throw new RuntimeException('Ungültige Zeichen in Adresse oder Betreff');
        }
        $message = MimeMessage::build($this->from ?? (string) Config::get('mail_from', ''), $body, $options);
        // Without extras the body is handed over as plain text, as it is.
        $content = $options === null ? $body : $message['body'];
        $headers = $options === null
            ? array_values(array_filter($message['headers'], static fn (string $line): bool => !str_starts_with($line, 'Content-Transfer-Encoding')))
            : $message['headers'];
        if (!mail($to, MimeMessage::word($subject), $content, implode("\r\n", $headers))) {
            throw new RuntimeException('Der Mailserver hat die Nachricht nicht angenommen');
        }
    }
}
