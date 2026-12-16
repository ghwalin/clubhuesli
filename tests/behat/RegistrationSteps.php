<?php

declare(strict_types=1);

namespace Clubhuesli\Behat;

use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Clubhuesli\Http\ApiKernel;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\NaturalPerson;
use RuntimeException;

/**
 * Steps of the self-registration of helpers. Used by the feature context.
 */
trait RegistrationSteps
{
    /** @var ApiKernel|null The kernel of the visitor, which stays logged in after the confirmation. */
    private ?ApiKernel $visitorKernel = null;

    /** @var string|null Token of the last confirmation link. */
    private ?string $registrationToken = null;

    /** @var array<string, mixed> The last registration form. */
    private array $registrationForm = [];

    /**
     * Returns the kernel of the visitor (nobody is logged in at first).
     *
     * @return ApiKernel The kernel.
     */
    private function visitor(): ApiKernel
    {
        return $this->visitorKernel ??= $this->buildKernel($this->userDao, new Session($this->userDao));
    }

    /**
     * Creates a person with an account (or without a password) for the scenario.
     *
     * @param string      $name     Full name.
     * @param string      $email    E-mail address.
     * @param string|null $password Password; null creates a person that has not activated the account.
     */
    #[Given('/^es gibt "([^"]+)" mit der E-Mail-Adresse "([^"]+)"(?P<state> und noch ohne aktiviertes Konto)?$/')]
    public function thereIsAPersonWithTheAddress(string $name, string $email, ?string $state = null): void
    {
        [$first, $last] = explode(' ', $name, 2);
        $person = NaturalPerson::fromArray(['firstName' => $first, 'lastName' => $last, 'email' => $email]);
        $this->personDao->save($person);
        $this->userDao->addForPerson($person, $state === null ? 'geheimes-pw-1234' : '');
    }

    /**
     * Sends the registration form.
     *
     * @param string $name  Full name.
     * @param string $email E-mail address.
     * @param string $phone Mobile number.
     */
    #[When('/^ich mich als Helfer "([^"]+)" mit der E-Mail-Adresse "([^"]+)" und der Mobilnummer "([^"]+)" registriere$/')]
    public function iRegisterAsAHelper(string $name, string $email, string $phone): void
    {
        [$first, $last] = explode(' ', $name, 2);
        $this->registrationForm = ['firstName' => $first, 'lastName' => $last, 'email' => $email, 'phone' => $phone, 'consent' => true];
        $this->response = $this->visitor()->handle(Request::create('POST', '/auth/registration', $this->registrationForm));
    }

    /**
     * Sends the registration form with a field left out.
     *
     * @param string $field The missing field.
     */
    #[When('/^ich mich als Helfer registriere, aber das Feld "([^"]+)" leer lasse$/')]
    public function iRegisterWithAMissingField(string $field): void
    {
        $form           = ['firstName' => 'Heidi', 'lastName' => 'Helfer', 'email' => 'heidi@helfer.ch', 'phone' => '079 123 45 67', 'consent' => true];
        $form[$field]   = $field === 'consent' ? false : '';
        $this->response = $this->visitor()->handle(Request::create('POST', '/auth/registration', $form));
    }

    /**
     * Checks that the answer does not tell whether the data was known.
     */
    #[Then('/^ist die Antwort dieselbe wie bei einer unbekannten Adresse$/')]
    public function theAnswerIsTheSameAsForAnUnknownAddress(): void
    {
        $actual = $this->responseData();
        $probe  = $this->visitor()->handle(Request::create('POST', '/auth/registration', [
            'firstName' => 'Unbekannt', 'lastName' => 'Person', 'email' => 'unbekannt@example.org', 'phone' => '079 000 00 00', 'consent' => true,
        ]));
        if ($probe->getStatus() !== $this->response()->getStatus() || $probe->getData() !== $actual) {
            throw new RuntimeException('Die Antwort verrät, ob die Angaben bekannt sind');
        }
    }

    /**
     * Checks the mails to an address.
     *
     * @param string $address E-mail address.
     * @param int    $count   Expected number of mails.
     */
    #[Then('/^liegen (\d+) Mails? an "([^"]+)" in der Warteschlange$/')]
    public function mailsAreQueued(int $count, string $address): void
    {
        $actual = count(array_filter($this->mailQueueDao->nextPackage(1000), static fn (array $mail): bool => $mail['to'] === $address));
        if ($actual !== $count) {
            throw new RuntimeException("Mails an {$address}: erwartet {$count}, erhalten {$actual}");
        }
    }

    /**
     * Checks that the last mail to an address has a confirmation link or does not.
     *
     * @param string      $address E-mail address.
     * @param string|null $without Set when the mail must not contain a link.
     */
    #[Then('/^enthält die letzte Mail an "([^"]+)" (?:(?P<without>keinen) )?Bestätigungslink$/')]
    public function theLastMailHasALink(string $address, ?string $without = null): void
    {
        $body = '';
        foreach ($this->mailQueueDao->nextPackage(1000) as $mail) {
            if ($mail['to'] === $address) {
                $body = $mail['body'];
            }
        }
        $hasLink = preg_match('/\?registrierung=([A-Za-z0-9_-]+)/', $body, $match) === 1;
        if ($without !== null ? $hasLink : !$hasLink) {
            throw new RuntimeException($without !== null ? 'Die Mail enthält einen Link' : 'Die Mail enthält keinen Link');
        }
        $this->registrationToken = $match[1] ?? $this->registrationToken;
    }

    /**
     * Checks that no person with that name exists yet.
     *
     * @param string $name Full name.
     * @param int    $count Expected number of persons with that name.
     */
    #[Then('/^gibt es (\d+) Person(?:en)? namens "([^"]+)"$/')]
    public function thereArePersonsNamed(int $count, string $name): void
    {
        $actual = count(array_filter($this->personDao->findAll(), static fn ($person): bool => $person->getDisplayName() === $name));
        if ($actual !== $count) {
            throw new RuntimeException("Personen namens {$name}: erwartet {$count}, erhalten {$actual}");
        }
    }

    /**
     * Opens the confirmation link and sets the password.
     *
     * @param string $password The password (also as repetition).
     */
    #[When('/^ich den Bestätigungslink öffne und das Passwort "([^"]*)" festlege$/')]
    public function iConfirmWithThePassword(string $password): void
    {
        $this->response = $this->visitor()->handle(Request::create('POST', '/auth/registration/complete', [
            'token'          => $this->registrationToken ?? '',
            'password'       => $password,
            'passwordRepeat' => $password,
        ]));
    }

    /**
     * Opens the confirmation link a second time.
     */
    #[When('/^ich den Bestätigungslink nochmals öffne$/')]
    public function iConfirmAgain(): void
    {
        $this->iConfirmWithThePassword('anderes-passwort-12');
    }

    /**
     * Checks the logged-in helper: the profile is open, other functions are not.
     */
    #[Then('/^bin ich angemeldet und habe nur den Basiszugang$/')]
    public function iAmLoggedInWithBasicAccessOnly(): void
    {
        $visitor = $this->visitor();
        if ($visitor->handle(Request::create('GET', '/me/profile'))->getStatus() !== 200) {
            throw new RuntimeException('Das Profil ist nicht erreichbar');
        }
        if ($visitor->handle(Request::create('GET', '/helper/available'))->getStatus() !== 200) {
            throw new RuntimeException('Die offenen Einsätze sind nicht erreichbar');
        }
        foreach (['/persons', '/groups', '/helper/events', '/helper/statistics'] as $path) {
            $status = $visitor->handle(Request::create('GET', $path))->getStatus();
            if ($status !== 403) {
                throw new RuntimeException("{$path}: erwartet 403, erhalten {$status}");
            }
        }
    }

    /**
     * Checks that the person can log in with the password.
     *
     * @param string $name     Full name.
     * @param string $email    E-mail address.
     * @param string $password Password.
     */
    #[Then('/^kann sich "([^"]+)" mit "([^"]+)" und "([^"]+)" anmelden, ohne dass eine Rolle zugewiesen ist$/')]
    public function theHelperCanLogIn(string $name, string $email, string $password): void
    {
        [$first, $last] = explode(' ', $name, 2);
        $kernel         = $this->buildKernel($this->userDao, new Session($this->userDao));
        $login          = $kernel->handle(Request::create('POST', '/auth/login', [
            'email' => $email, 'password' => $password, 'firstName' => $first, 'lastName' => $last,
        ]));
        if ($login->getStatus() !== 200 || ($login->getData()['user']['roles'] ?? null) !== []) {
            throw new RuntimeException('Anmeldung fehlgeschlagen oder Rolle vorhanden: ' . json_encode($login->getData(), JSON_UNESCAPED_UNICODE));
        }
    }

    /**
     * Checks the field errors of the last response.
     *
     * @param string $field The field that must have an error.
     */
    #[Then('/^steht beim Feld "([^"]+)" eine Fehlermeldung$/')]
    public function theFieldHasAnError(string $field): void
    {
        if ($this->response()->getStatus() !== 422 || !in_array($field, array_column($this->responseData()['errors'] ?? [], 'field'), true)) {
            throw new RuntimeException("Beim Feld {$field} fehlt die Fehlermeldung: " . json_encode($this->responseData(), JSON_UNESCAPED_UNICODE));
        }
    }

    /**
     * Checks that the person list marks a person as self-registered.
     *
     * @param string $name Full name.
     */
    #[Then('/^zeigt die Personenliste "([^"]+)" als selbst registriert$/')]
    public function theListShowsSelfRegistered(string $name): void
    {
        $this->iLoadThePersonList();
        foreach ($this->responseData()['persons'] ?? [] as $person) {
            if ($person['displayName'] === $name) {
                if (($person['selfRegistered'] ?? false) !== true) {
                    throw new RuntimeException("«{$name}» ist nicht als selbst registriert markiert");
                }

                return;
            }
        }
        throw new RuntimeException("«{$name}» fehlt in der Personenliste");
    }

    /**
     * Registers a helper through the form, confirms the mail and stays logged in as this helper.
     *
     * @param string $name Full name; the e-mail address is derived from it.
     */
    #[Given('/^ich habe mich als Helfer "([^"]+)" selbst registriert und bin angemeldet$/')]
    public function iRegisteredAsAHelperAndAmLoggedIn(string $name): void
    {
        $email = mb_strtolower(str_replace(' ', '.', $name)) . '@helfer.example';
        $this->iRegisterAsAHelper($name, $email, '079 123 45 67');
        $this->theLastMailHasALink($email);
        $this->iConfirmWithThePassword('geheimes-passwort-1');
        if ($this->response()->getStatus() !== 200) {
            throw new RuntimeException('Die Registrierung ist fehlgeschlagen: ' . json_encode($this->responseData(), JSON_UNESCAPED_UNICODE));
        }
        $this->kernel = $this->visitor();
    }

    /**
     * Loads the own events (trainings, matches and events of the teams).
     */
    #[When('/^ich meine Termine abrufe$/')]
    public function iLoadMyEvents(): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/me/termine'));
    }

    /**
     * Checks the number of events of the last response.
     *
     * @param int $count Expected number.
     */
    #[Then('/^enthält die Terminliste (\d+) Termine?$/')]
    public function theEventListHasEntries(int $count): void
    {
        $actual = count($this->responseData()['events'] ?? []);
        if ($actual !== $count) {
            throw new RuntimeException("Terminliste: erwartet {$count}, erhalten {$actual}");
        }
    }

    /**
     * Loads the own group memberships of the current season.
     */
    #[When('/^ich meine Gruppenzugehörigkeiten abrufe$/')]
    public function iLoadMyMemberships(): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/me/memberships'));
    }

    /**
     * Checks that the person has no membership at all.
     */
    #[Then('/^gehöre ich keinem Team an$/')]
    public function iBelongToNoTeam(): void
    {
        $data = $this->responseData();
        if (($data['memberships'] ?? null) !== [] || ($data['derived'] ?? null) !== []) {
            throw new RuntimeException('Es gibt Zugehörigkeiten: ' . json_encode($data, JSON_UNESCAPED_UNICODE));
        }
    }
}
