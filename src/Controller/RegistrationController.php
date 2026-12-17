<?php

declare(strict_types=1);

namespace Clubhuesli\Controller;

use Clubhuesli\Config;
use Clubhuesli\Dao\MailQueueDao;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Dao\PersonNotificationDao;
use Clubhuesli\Dao\RecoveryRequestDao;
use Clubhuesli\Dao\UserDao;
use Clubhuesli\Http\HttpException;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\NaturalPerson;
use Clubhuesli\Model\User;
use Clubhuesli\Service\InvitationService;
use Clubhuesli\Service\RegistrationService;
use Clubhuesli\Validation\ValidationException;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Self-registration of helpers who are no members: name, mobile number and e-mail address, then a link by mail.
 *
 * The person and the account are created only when the link is opened and a password is set, so a wrong or foreign
 * address leaves nothing behind. The answer to the registration is always the same, whether the address and name are
 * already known or not: a known combination gets a mail with a hint instead of a link, so nobody can find out which
 * accounts exist. A known address with another name is a new person (families share addresses). Requests are limited
 * per IP address and per e-mail address.
 */
final class RegistrationController
{
    /** Longest time of the window of the rate limit in seconds. */
    private const WINDOW_SECONDS = 3600;

    /** Requests per IP address and window. */
    private const MAX_PER_IP = 10;

    /** Mails per e-mail address and window. */
    private const MAX_PER_ADDRESS = 3;

    /** The answer to every registration. */
    private const ANSWER = 'Wir haben dir eine E-Mail geschickt. Bitte öffne den Link darin, um die Registrierung abzuschliessen.';

    /**
     * @param UserDao               $userDao       Data access for accounts and persons with an e-mail address.
     * @param PersonDao             $personDao     Data access for persons.
     * @param RegistrationService   $registrations Keeps the data until the e-mail address is confirmed.
     * @param MailQueueDao          $mailQueue     Queue of the outgoing mails.
     * @param RecoveryRequestDao    $requests      Counter for the rate limit.
     * @param PersonNotificationDao $notifications Queue of the mails to the office.
     * @param Session               $session       Session of the current request.
     * @param string                $clientIp      IP address of the request (empty on the command line).
     */
    public function __construct(
        private readonly UserDao $userDao,
        private readonly PersonDao $personDao,
        private readonly RegistrationService $registrations,
        private readonly MailQueueDao $mailQueue,
        private readonly RecoveryRequestDao $requests,
        private readonly PersonNotificationDao $notifications,
        private readonly Session $session,
        private readonly string $clientIp = '',
    ) {
    }

    /**
     * Registers a helper: `POST /api/auth/registration`.
     *
     * Body: `firstName`, `lastName`, `phone`, `email`, `consent` (true) and the hidden field `website`, which stays
     * empty for a person (a bot that fills it gets the same answer and nothing happens).
     *
     * @param Request $request The request.
     *
     * @return Response The same message in every valid case.
     *
     * @throws HttpException       When the IP address sent too many requests (429).
     * @throws ValidationException When a field is missing or invalid.
     */
    public function register(Request $request): Response
    {
        $body = $request->getBody();
        $data = $this->validated($body);
        if (is_string($body['website'] ?? null) && trim($body['website']) !== '') {
            return Response::ok(['message' => self::ANSWER]); // honeypot
        }

        $now    = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $window = $now->sub(new DateInterval('PT' . self::WINDOW_SECONDS . 'S'));
        $ip     = hash('sha256', 'ip|' . $this->clientIp);
        $this->requests->purge($window);
        if ($this->requests->countSince($ip, $window) >= self::MAX_PER_IP) {
            throw new HttpException(429, 'Zu viele Anfragen. Bitte versuche es später erneut.');
        }
        $this->requests->record($ip);

        $address = hash('sha256', 'registration|' . $data['email']);
        if ($this->requests->countSince($address, $window) < self::MAX_PER_ADDRESS) {
            $this->requests->record($address);
            try {
                $this->sendMail($data);
            } catch (Throwable $exception) {
                // Whether it worked must not be visible to the caller.
                error_log('Registrierung: Mail nicht vorgemerkt: ' . $exception->getMessage());
            }
        }

        return Response::ok(['message' => self::ANSWER]);
    }

    /**
     * Checks a token before the form is shown: `POST /api/auth/registration/check`.
     *
     * @param Request $request Request with `token`.
     *
     * @return Response `{"status": "valid"|"expired"|"used"|"invalid"}`; never who it is for.
     */
    public function check(Request $request): Response
    {
        return Response::ok(['status' => $this->registrations->inspect($this->tokenOf($request))['status']]);
    }

    /**
     * Creates the person and the account and logs in: `POST /api/auth/registration/complete`.
     *
     * Body: `token`, `password` and `passwordRepeat`. The link is used up on success. The office is told about the
     * new person like for every person that somebody captured.
     *
     * @param Request $request The request.
     *
     * @return Response The logged-in account.
     *
     * @throws HttpException       When the link is unknown, expired or used.
     * @throws ValidationException When the password is not valid.
     */
    public function complete(Request $request): Response
    {
        $body  = $request->getBody();
        $check = $this->registrations->inspect($this->tokenOf($request));

        if ($check['status'] === InvitationService::USED) {
            throw new HttpException(410, 'Dieser Link wurde bereits verwendet. Bitte melde dich an.');
        }
        if ($check['status'] === InvitationService::EXPIRED) {
            throw new HttpException(410, 'Dieser Link ist abgelaufen. Bitte registriere dich erneut.');
        }
        $registration = $check['registration'];
        if ($check['status'] !== InvitationService::VALID || $registration === null || $this->isKnown($registration)) {
            throw new HttpException(404, 'Dieser Link ist ungültig.');
        }

        $password = is_string($body['password'] ?? null) ? $body['password'] : '';
        if ($password !== ($body['passwordRepeat'] ?? null)) {
            throw new ValidationException('passwordRepeat', 'Die Passwörter stimmen nicht überein');
        }
        $probe = new User();
        $probe->setPassword($password); // length and common passwords

        if (!$this->registrations->consume((string) $registration['id'])) {
            throw new HttpException(410, 'Dieser Link wurde bereits verwendet. Bitte melde dich an.');
        }
        $personId = null;
        try {
            $person = NaturalPerson::fromArray([
                'firstName' => $registration['firstName'],
                'lastName'  => $registration['lastName'],
                'email'     => $registration['email'],
                'phone'     => $registration['phone'],
            ]);
            $person->assertValid();
            $personId = $this->personDao->save($person);

            $account = User::forPerson($person);
            $account->setPasswordHash($probe->getPasswordHash());
            $account->touchCredentials();
            $this->userDao->save($account);
            $this->registrations->linkPerson((string) $registration['id'], $personId);
        } catch (Throwable $exception) {
            if ($personId !== null) {
                $this->personDao->delete($personId);
            }
            $this->registrations->release((string) $registration['id']);
            throw $exception;
        }

        try {
            $this->notifications->add($personId, PersonNotificationDao::KIND_PERSON_CREATED, $personId);
        } catch (Throwable $exception) {
            // The person is stored; a failed notification must never prevent the registration.
            error_log('Benachrichtigung der Geschäftsstelle nicht vorgemerkt: ' . $exception->getMessage());
        }
        $this->session->login($account);

        return Response::ok(['user' => $account->toArray()]);
    }

    /**
     * Checks the form and returns the cleaned values.
     *
     * @param array<string, mixed> $body Payload of the request.
     *
     * @return array{firstName: string, lastName: string, email: string, phone: string} The values.
     *
     * @throws ValidationException With one error per invalid field.
     */
    private function validated(array $body): array
    {
        $person = new NaturalPerson();
        $errors = [];
        $set    = static function (string $field, callable $setter) use (&$errors): void {
            try {
                $setter();
            } catch (ValidationException $exception) {
                $errors[] = ['field' => $field, 'message' => $exception->getMessage()];
            }
        };
        $text = static fn (string $key): ?string => is_string($body[$key] ?? null) ? $body[$key] : null;

        $set('firstName', static fn () => $person->setFirstName($text('firstName')));
        $set('lastName', static fn () => $person->setLastName($text('lastName')));
        $set('email', static fn () => $person->setEmail($text('email')));
        $set('phone', static fn () => $person->setPhone($text('phone')));
        if ($person->getEmail() === null && !in_array('email', array_column($errors, 'field'), true)) {
            $errors[] = ['field' => 'email', 'message' => 'Bitte E-Mail-Adresse eingeben'];
        }
        if ($person->getPhone() === null && !in_array('phone', array_column($errors, 'field'), true)) {
            $errors[] = ['field' => 'phone', 'message' => 'Bitte Mobilnummer eingeben'];
        }
        if (($body['consent'] ?? false) !== true) {
            $errors[] = ['field' => 'consent', 'message' => 'Bitte der Datenverarbeitung zustimmen'];
        }
        if ($errors !== []) {
            throw ValidationException::fromErrors($errors);
        }

        return [
            'firstName' => (string) $person->getFirstName(),
            'lastName'  => (string) $person->getLastName(),
            'email'     => (string) $person->getEmail(),
            'phone'     => (string) $person->getPhone(),
            // Version of the consent text, stored with the registration as proof (scenario 13).
            'consentVersion' => (string) Config::get('registration.consent_version', RegistrationService::CONSENT_VERSION),
        ];
    }

    /**
     * Sends the mail that fits: the confirmation link for a new person, a hint for a known one.
     *
     * @param array{firstName: string, lastName: string, email: string, phone: string} $data The data of the registration.
     */
    private function sendMail(array $data): void
    {
        $known = array_values(array_filter(
            $this->userDao->findPersonsByEmail($data['email']),
            static fn (User $person): bool => $person->hasName($data['firstName'], $data['lastName'])
        ));
        $name = $data['firstName'] . ' ' . $data['lastName'];

        if ($known === []) {
            $token   = $this->registrations->issue($data);
            $subject = 'Clubhüsli: Registrierung bestätigen';
            $text    = sprintf(
                "Du hast dich als Helfer im Clubhüsli registriert. Mit diesem Link bestätigst du deine E-Mail-Adresse und legst dein Passwort fest:\n\n%s\n\n"
                . "Der Link ist %d Stunden gültig und nur einmal verwendbar. Hast du dich nicht registriert, kannst du diese Mail ignorieren;"
                . ' es wird dann kein Konto angelegt.',
                self::link('registrierung', $token),
                $this->registrations->ttlHours()
            );
        } elseif ($known[0]->hasAccount()) {
            $subject = 'Clubhüsli: Registrierung';
            $text    = sprintf(
                "Für diese E-Mail-Adresse und deinen Namen besteht bereits ein Konto. Melde dich an: %s\n\n"
                . 'Hast du dein Passwort vergessen, wähle auf der Anmeldeseite «Zugang vergessen». Hast du dich nicht registriert, kannst du'
                . ' diese Mail ignorieren.',
                self::link(null, null)
            );
        } else {
            $subject = 'Clubhüsli: Registrierung';
            $text    = "Du bist im Clubhüsli bereits erfasst, dein Konto ist aber noch nicht aktiviert. Öffne den Einladungslink, den du von der\n"
                . 'Person erhalten hast, die dich erfasst hat, oder bitte die Geschäftsstelle um einen neuen Link. Hast du dich nicht registriert,'
                . ' kannst du diese Mail ignorieren.';
        }

        $this->mailQueue->enqueue([[
            'to'      => $data['email'],
            'subject' => $subject,
            'body'    => "Hallo {$name}\n\n{$text}\n\nClubhüsli",
        ]]);
    }

    /**
     * Tells whether the address and the name of a registration belong to a person in the meantime.
     *
     * @param array<string, mixed> $registration The registration.
     *
     * @return bool True when the same address and name are taken.
     */
    private function isKnown(array $registration): bool
    {
        foreach ($this->userDao->findPersonsByEmail((string) $registration['email']) as $person) {
            if ($person->hasName((string) $registration['firstName'], (string) $registration['lastName'])) {
                return true;
            }
        }

        return false;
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
     * Builds the link of the application, with a token when there is one: relative, or absolute when `app.url` is set.
     *
     * @param string|null $parameter Name of the query parameter.
     * @param string|null $token     The token.
     *
     * @return string The link.
     */
    private static function link(?string $parameter, ?string $token): string
    {
        $base = rtrim((string) Config::get('app.url', ''), '/');

        return ($base === '' ? '' : $base . '/') . ($parameter === null ? '' : '?' . $parameter . '=' . $token);
    }
}
