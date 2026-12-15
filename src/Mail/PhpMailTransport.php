<?php

declare(strict_types=1);

namespace Clubhuesli\Mail;

use Clubhuesli\Config;
use RuntimeException;

/**
 * Hands mails to the mail system of the server with PHP's `mail()`; the sender is `mail_from` of the configuration.
 */
final class PhpMailTransport implements MailTransport
{
    /**
     * {@inheritDoc}
     */
    public function send(string $to, string $subject, string $body): void
    {
        if (preg_match('/[\r\n]/', $to . $subject) === 1) {
            throw new RuntimeException('Ungültige Zeichen in Adresse oder Betreff');
        }
        $from    = (string) Config::get('mail_from', '');
        $headers = ($from !== '' ? "From: {$from}\r\n" : '') . "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8";
        if (!mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $headers)) {
            throw new RuntimeException('Der Mailserver hat die Nachricht nicht angenommen');
        }
    }
}
