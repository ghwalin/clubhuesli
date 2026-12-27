<?php

declare(strict_types=1);

namespace Clubhuesli\Controller;

use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\Role;
use Clubhuesli\Service\SettingsService;

/**
 * REST endpoints of the settings, for the admin only.
 */
final class SettingsController
{
    public function __construct(private readonly SettingsService $settings, private readonly Session $session)
    {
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
            default    => throw \Clubhuesli\Http\HttpException::notFound(),
        };

        return Response::ok($this->settings->overview());
    }
}
