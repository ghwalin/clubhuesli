<?php

declare(strict_types=1);

namespace Clubhuesli\Controller;

use Clubhuesli\Config;
use Clubhuesli\Dao\CalendarFeedDao;
use Clubhuesli\Http\HttpException;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Service\CalendarFeedService;

/**
 * The calendar subscription: every person can create a secret link (ICS feed) for the own calendar program, renew it
 * and revoke it. The feed itself needs no login, the secret in the address is the access.
 */
final class CalendarFeedController
{
    /** Length of the token in hex digits (32 random bytes). */
    private const TOKEN_LENGTH = 64;

    /**
     * @param CalendarFeedDao     $feedDao Data access for the links.
     * @param CalendarFeedService $service Builds the calendar of a person.
     * @param Session             $session Session of the request.
     */
    public function __construct(
        private readonly CalendarFeedDao $feedDao,
        private readonly CalendarFeedService $service,
        private readonly Session $session,
    ) {
    }

    /**
     * Delivers the calendar: `GET /calendar/{token}.ics`.
     *
     * @param Request               $request    The request.
     * @param array<string, string> $parameters Route parameters with the key `file` (`{token}.ics`).
     *
     * @return Response The iCalendar file, or 304 when the calendar client already has this version.
     *
     * @throws HttpException When the link is unknown or revoked (404).
     */
    public function feed(Request $request, array $parameters): Response
    {
        $file = (string) ($parameters['file'] ?? '');
        if (preg_match('/^([0-9a-f]{' . self::TOKEN_LENGTH . '})\.ics$/', $file, $matches) !== 1) {
            throw HttpException::notFound();
        }
        $personId = $this->feedDao->findPersonId(hash('sha256', $matches[1]));
        if ($personId === null) {
            throw HttpException::notFound();
        }

        $body    = $this->service->render($personId, $this->appUrl());
        $etag    = '"' . hash('sha256', $body) . '"';
        $headers = ['ETag' => $etag, 'Cache-Control' => 'private, max-age=0, must-revalidate', 'X-Robots-Tag' => 'noindex'];
        if (trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
            return Response::text('', 'text/calendar; charset=utf-8', $headers, 304);
        }

        return Response::text($body, 'text/calendar; charset=utf-8', $headers);
    }

    /**
     * Tells whether the logged-in person has a link: `GET /api/me/calendar`.
     *
     * @return Response `exists` and `createdAt`; the link itself is never readable again.
     */
    public function show(): Response
    {
        $createdAt = $this->feedDao->createdAtOf($this->personId());

        return Response::ok(['exists' => $createdAt !== null, 'createdAt' => $createdAt]);
    }

    /**
     * Creates a new link and revokes the old one: `POST /api/me/calendar`.
     *
     * @return Response The link (`url`, `webcalUrl`); it is shown only now, only its hash is stored.
     */
    public function create(): Response
    {
        $personId = $this->personId();
        $token    = bin2hex(random_bytes(self::TOKEN_LENGTH / 2));
        $this->feedDao->replace($personId, hash('sha256', $token));
        $url = $this->appUrl() . '/calendar/' . $token . '.ics';

        return Response::created([
            'exists'    => true,
            'createdAt' => $this->feedDao->createdAtOf($personId),
            'url'       => $url,
            'webcalUrl' => preg_replace('#^https?://#', 'webcal://', $url),
        ]);
    }

    /**
     * Revokes the link: `DELETE /api/me/calendar`.
     *
     * @return Response 204.
     */
    public function destroy(): Response
    {
        $this->feedDao->delete($this->personId());

        return Response::noContent();
    }

    /**
     * Returns the id of the logged-in person.
     *
     * @return string The id.
     */
    private function personId(): string
    {
        return (string) $this->session->requireUser()->getPersonId();
    }

    /**
     * Returns the address of the application without trailing slash: `app.url` when configured, otherwise
     * derived from the request (also for an installation in a subdirectory).
     *
     * @return string The address, e.g. `https://club.example.org`.
     */
    private function appUrl(): string
    {
        $configured = rtrim((string) Config::get('app.url', ''), '/');
        if ($configured !== '') {
            return $configured;
        }
        $https  = ($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off'
            || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
        $host   = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
        $prefix = dirname(dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/api/index.php')));

        return ($https ? 'https' : 'http') . '://' . $host . ($prefix === '/' || $prefix === '.' ? '' : $prefix);
    }
}
