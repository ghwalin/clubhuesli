<?php

declare(strict_types=1);

namespace Clubhuesli\Controller;

use Clubhuesli\Config;
use Clubhuesli\Dao\MailQueueDao;
use Clubhuesli\Dao\RecoveryRequestDao;
use Clubhuesli\Dao\UserDao;
use Clubhuesli\Http\HttpException;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Model\User;
use Clubhuesli\Service\CredentialNotifier;
use Clubhuesli\Service\InvitationService;
use Clubhuesli\Service\RecoveryService;
use Clubhuesli\Validation\ValidationException;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * «Zugang vergessen»: a person that cannot log in asks for a link by mail and sets a new password with it.
 *
 * The answer to the request is always the same, whether the address belongs to an account or not. The link is
 * valid for a short time (default 30 minutes) and can be used once; setting the password ends all sessions of
 * the account and lifts a lock after failed logins. The person is not logged in by it: it logs in as usual.
 * Requests are limited per IP address and per account.
 */
final class RecoveryController
{
    /** Longest time of the window of the rate limit in seconds. */
    private const WINDOW_SECONDS = 3600;

    /** Requests per IP address and window. */
    private const MAX_PER_IP = 10;

    /** Mails per account and window. */
    private const MAX_PER_ACCOUNT = 3;

    /** The answer to every request for a link. */
    private const ANSWER = 'Wenn zu dieser E-Mail-Adresse ein Konto existiert, haben wir einen Link zum Zurücksetzen geschickt. '
        . 'Er ist nur kurz gültig.';

    /**
     * @param UserDao            $userDao   Data access for accounts.
     * @param RecoveryService    $recovery  Issues and checks the links.
     * @param MailQueueDao       $mailQueue Queue of the outgoing mails.
     * @param RecoveryRequestDao $requests  Counter for the rate limit.
     * @param CredentialNotifier $notifier  Tells the person about the new password.
     * @param string             $clientIp  IP address of the request (empty on the command line).
     */
    public function __construct(
        private readonly UserDao $userDao,
        private readonly RecoveryService $recovery,
        private readonly MailQueueDao $mailQueue,
        private readonly RecoveryRequestDao $requests,
        private readonly CredentialNotifier $notifier,
        private readonly string $clientIp = '',
    ) {
    }

    /**
     * Asks for a link: `POST /api/auth/recovery`.
     *
     * @param Request $request Request with `email`.
     *
     * @return Response The same message in every case.
     *
     * @throws HttpException When no address was sent (400) or the IP address sent too many requests (429).
     */
    public function request(Request $request): Response
    {
        $email = $request->getBody()['email'] ?? null;
        if (!is_string($email) || trim($email) === '') {
            throw HttpException::badRequest('Bitte E-Mail-Adresse eingeben');
        }

        $now    = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $window = $now->sub(new DateInterval('PT' . self::WINDOW_SECONDS . 'S'));
        $ip     = hash('sha256', 'ip|' . $this->clientIp);
        $this->requests->purge($window);
        if ($this->requests->countSince($ip, $window) >= self::MAX_PER_IP) {
            throw new HttpException(429, 'Zu viele Anfragen. Bitte versuche es später erneut.');
        }
        $this->requests->record($ip);

        try {
            foreach ($this->userDao->findByEmail($email) as $account) {
                $this->sendLink($account, $window);
            }
        } catch (Throwable $exception) {
            // Whether it worked must not be visible to the caller.
            error_log('Zugang vergessen: Link nicht verschickt: ' . $exception->getMessage());
        }

        return Response::ok(['message' => self::ANSWER]);
    }

    /**
     * Checks a token before the form is shown: `POST /api/auth/recovery/check`.
     *
     * @param Request $request Request with `token`.
     *
     * @return Response `{"status": "valid"|"expired"|"used"|"invalid"}`.
     */
    public function check(Request $request): Response
    {
        return Response::ok(['status' => $this->recovery->inspect($this->tokenOf($request))['status']]);
    }

    /**
     * Sets the new password: `POST /api/auth/recovery/complete`.
     *
     * Body: `token`, `password` and `passwordRepeat`. The link is used up, all sessions of the account end and a
     * lock after failed logins is lifted. The person logs in afterwards.
     *
     * @param Request $request The request.
     *
     * @return Response A confirmation.
     *
     * @throws HttpException       When the link is unknown, expired or used, or the account is blocked.
     * @throws ValidationException When the password is not valid.
     */
    public function complete(Request $request): Response
    {
        $body  = $request->getBody();
        $token = $this->tokenOf($request);
        $check = $this->recovery->inspect($token);

        if ($check['status'] === InvitationService::USED) {
            throw new HttpException(410, 'Dieser Link wurde bereits verwendet. Bitte fordere über «Zugang vergessen» einen neuen an.');
        }
        if ($check['status'] === InvitationService::EXPIRED) {
            throw new HttpException(410, 'Dieser Link ist abgelaufen. Bitte fordere über «Zugang vergessen» einen neuen an.');
        }
        $account = $check['personId'] === null ? null : $this->userDao->findPerson($check['personId']);
        if ($check['status'] !== InvitationService::VALID || $account === null) {
            throw new HttpException(404, 'Dieser Link ist ungültig.');
        }
        if (!$account->isActive()) {
            throw HttpException::forbidden('Das Konto ist gesperrt. Bitte wende dich an die Geschäftsstelle.');
        }
        if ($account->isMicrosoftAccount()) {
            throw HttpException::forbidden('Das Konto wird bei Microsoft verwaltet.');
        }

        $password = is_string($body['password'] ?? null) ? $body['password'] : '';
        if ($password !== ($body['passwordRepeat'] ?? null)) {
            throw new ValidationException('passwordRepeat', 'Die Passwörter stimmen nicht überein');
        }
        $account->setPassword($password); // length and common passwords

        if (!$this->recovery->consume((string) $check['id'])) {
            throw new HttpException(410, 'Dieser Link wurde bereits verwendet. Bitte fordere über «Zugang vergessen» einen neuen an.');
        }
        try {
            $account->touchCredentials();      // ends all sessions
            $account->registerSuccessfulLogin(); // lifts a lock
            $this->userDao->save($account);
        } catch (Throwable $exception) {
            $this->recovery->release((string) $check['id']);
            throw $exception;
        }
        $this->notifier->notify($account, CredentialNotifier::PASSWORD_RESET);

        return Response::ok(['message' => 'Das neue Passwort ist gespeichert. Du kannst dich jetzt anmelden.']);
    }

    /**
     * Sends the link to an account, unless the account cannot use it or asked too often.
     *
     * @param User              $account The account behind the address.
     * @param DateTimeImmutable $window  Start of the window of the rate limit.
     */
    private function sendLink(User $account, DateTimeImmutable $window): void
    {
        $address = $account->getEmail();
        if ($address === null || !$account->isActive() || $account->isMicrosoftAccount()) {
            return;
        }
        $bucket = hash('sha256', 'account|' . $account->getId());
        if ($this->requests->countSince($bucket, $window) >= self::MAX_PER_ACCOUNT) {
            return;
        }
        $this->requests->record($bucket);

        $token = $this->recovery->issue((string) $account->getId());
        $body  = sprintf(
            "Hallo %s\n\nDu hast «Zugang vergessen» gewählt. Mit diesem Link legst du ein neues Passwort fest:\n\n%s\n\n"
            . "Der Link ist %d Minuten gültig und nur einmal verwendbar. Hast du ihn nicht angefordert, kannst du diese Mail"
            . " ignorieren; dein Passwort bleibt dann unverändert.\n\nClubhüsli",
            $account->getDisplayName(),
            self::link($token),
            $this->recovery->ttlMinutes()
        );
        $this->mailQueue->enqueue([['to' => $address, 'subject' => 'Clubhüsli: Zugang zurücksetzen', 'body' => $body]]);
    }

    /**
     * Reads the token of a request.
     *
     * @param Request $request The request.
     *
     * @return string The token, empty when there is none.
     */
    private function tokenOf(Request $request): string
    {
        $token = $request->getBody()['token'] ?? '';

        return is_string($token) ? trim($token) : '';
    }

    /**
     * Builds the link for a token: relative to the application, or absolute when `app.url` is configured.
     *
     * @param string $token The token.
     *
     * @return string The link.
     */
    private static function link(string $token): string
    {
        $base = rtrim((string) Config::get('app.url', ''), '/');

        return ($base === '' ? '' : $base . '/') . '?access=' . $token;
    }
}
