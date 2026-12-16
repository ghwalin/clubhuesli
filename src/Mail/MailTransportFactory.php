<?php

declare(strict_types=1);

namespace Clubhuesli\Mail;

use Clubhuesli\Config;

/**
 * Chooses the transport: SMTP when `smtp.host` is configured, otherwise the mail system of the server.
 */
final class MailTransportFactory
{
    /**
     * Creates the transport for the configuration.
     *
     * @return MailTransport The transport.
     */
    public static function create(): MailTransport
    {
        $smtp = Config::get('smtp', []);

        return is_array($smtp) && ($smtp['host'] ?? '') !== '' ? new SmtpMailTransport($smtp) : new PhpMailTransport();
    }
}
