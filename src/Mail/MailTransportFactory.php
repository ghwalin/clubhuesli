<?php

declare(strict_types=1);

namespace Clubhuesli\Mail;

use Clubhuesli\Dao\SettingDao;
use Clubhuesli\Service\SettingsService;

/**
 * Chooses the transport: SMTP when a mail server is set up in the settings, otherwise the mail system of the server.
 */
final class MailTransportFactory
{
    /**
     * Creates the transport for the settings.
     *
     * @param SettingsService|null $settings The settings; defaults to the ones of the database.
     *
     * @return MailTransport The transport.
     */
    public static function create(?SettingsService $settings = null): MailTransport
    {
        $mail = ($settings ?? new SettingsService(new SettingDao()))->mail();

        return ($mail['smtp']['host'] ?? '') !== ''
            ? new SmtpMailTransport($mail['smtp'], $mail['from'])
            : new PhpMailTransport($mail['from']);
    }
}
