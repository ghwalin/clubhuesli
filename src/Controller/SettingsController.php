<?php

declare(strict_types=1);

namespace Clubhuesli\Controller;

use Clubhuesli\Http\HttpException;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Mail\MailTransport;
use Clubhuesli\Mail\MailTransportFactory;
use Clubhuesli\Model\Role;
use Clubhuesli\Service\SettingsService;
use Clubhuesli\Validation\ValidationException;
use Throwable;

/**
 * REST endpoints of the settings, for the admin only.
 */
final class SettingsController
{
    /**
     * @param MailTransport|null $mailTransport Transport of the test mail; built from the saved settings when null.
     */
    public function __construct(
        private readonly SettingsService $settings,
        private readonly Session $session,
        private readonly ?MailTransport $mailTransport = null,
    ) {
    }

    /**
     * `POST /api/settings/mail/test`: sends a mail at once with the saved settings, to `to` or, when empty, to
     * the admin's own address.
     */
    public function testMail(Request $request): Response
    {
        $user = $this->session->requireRole([Role::ADMIN]);
        $body = $request->getBody();
        $to   = is_string($body['to'] ?? null) ? trim($body['to']) : '';
        $to   = $to !== '' ? $to : (string) $user->getEmail();
        if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            throw new ValidationException('to', 'Bitte eine gültige E-Mail-Adresse eingeben');
        }
        try {
            ($this->mailTransport ?? MailTransportFactory::create($this->settings))->send(
                $to,
                'Clubhüsli: Test-Mail',
                "Diese Mail bestätigt, dass der E-Mail-Versand von Clubhüsli eingerichtet ist.\n"
            );
        } catch (Throwable $exception) {
            // The admin needs the reason, also when e.g. a PHP extension is missing.
            throw new HttpException(502, 'Die Test-Mail konnte nicht versendet werden: ' . $exception->getMessage());
        }

        return Response::ok(['to' => $to]);
    }

    /**
     * `GET /api/settings`: both sections, without secrets.
     */
    public function show(): Response
    {
        $this->session->requireRole([Role::ADMIN]);

        return Response::ok($this->settings->overview());
    }

    /**
     * `PUT /api/settings/{section}` with `mail` or `cashctrl`.
     *
     * @param array<string, string> $parameters Route parameters with the key `section`.
     */
    public function update(Request $request, array $parameters): Response
    {
        $personId = $this->session->requireRole([Role::ADMIN])->getId();
        match ($parameters['section']) {
            'mail'     => $this->settings->saveMail($request->getBody(), $personId),
            'cashctrl' => $this->settings->saveCashCtrl($request->getBody(), $personId),
            default    => throw HttpException::notFound(),
        };

        return Response::ok($this->settings->overview());
    }
}
