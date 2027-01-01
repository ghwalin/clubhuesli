<?php

declare(strict_types=1);

namespace Clubhuesli\Behat;

use Behat\Behat\Hook\Scope\BeforeScenarioScope;
use Behat\Testwork\Hook\Scope\BeforeSuiteScope;
use Behat\Hook\BeforeScenario;
use Behat\Hook\BeforeSuite;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Behat\MinkExtension\Context\MinkContext;
use Clubhuesli\Config;
use Clubhuesli\Dao\Database;
use Clubhuesli\Dao\UserDao;
use Clubhuesli\Http\ApiKernel;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Session;
use RuntimeException;

/**
 * Browser steps of the UI suite.
 *
 * The suite talks to the application in headless Chrome and resets the
 * separate schema `clubhuesli_behat` before every scenario. It refuses to run
 * against any database whose name does not end in `_behat`.
 */
final class UiContext extends MinkContext
{
    /** @var string|null Id of the virtual passkey device of the browser (shared by all scenarios of a run). */
    private static ?string $authenticatorId = null;

    /** @var ApiKernel|null API used to prepare data directly in the test schema. */
    private ?ApiKernel $kernel = null;

    /** Tables in the order in which they can be emptied without breaking foreign keys. */
    private const TABLES = [
        'cash_expense', 'fine_payment', 'fine', 'fine_type', 'team_cash', 'team_treasurer',
        'data_check', 'invalid_email', 'mail_queue', 'helper_callout_recipient', 'helper_callout', 'helper_quota_override', 'helper_quota',
        'helper_assignment_log', 'helper_assignment_group', 'helper_assignment', 'helper_shift',
        'helper_event_game', 'helper_event', 'helper_event_type_position', 'helper_event_type',
        'helper_assignment_type_group', 'helper_assignment_type',
        'js_attendance', 'js_exclusion', 'js_course', 'js_offer',
        'setting', 'cashctrl_link', 'event_notification', 'participation', 'team_event', 'membership', 'group_hierarchy', 'club_group', 'guardianship', 'team_member',
        'natural_person', 'legal_person', 'person_role', 'passkey', 'account_token', 'registration', 'recovery_request', 'person', 'season',
    ];

    /**
     * Drops and creates all tables of the test schema once per run (`database/schema_behat.sql`).
     * The database user `clubhuesli_behat` needs DDL rights on the test schema (`database/bootstrap_behat.sql`).
     *
     * @param BeforeSuiteScope $scope Hook scope (unused).
     */
    #[BeforeSuite]
    public static function createSchema(BeforeSuiteScope $scope): void
    {
        putenv('CLUBHUESLI_ENV=behat');
        Config::set(null);
        Database::setConnection(null);
        $name = (string) Config::get('db.name', '');
        if (!str_ends_with($name, '_behat')) {
            throw new RuntimeException("Refusing to rebuild database «{$name}»: its name must end in _behat");
        }

        $sql = file_get_contents(__DIR__ . '/../../database/schema_behat.sql');
        if ($sql === false) {
            throw new RuntimeException('database/schema_behat.sql cannot be read');
        }
        $pdo = Database::connection();
        // A script with several statements needs emulated prepares; switch them on for this call only.
        $pdo->setAttribute(\PDO::ATTR_EMULATE_PREPARES, true);
        try {
            $statement = $pdo->query($sql);
            do {
                // Reading each result set raises the error of a failing later statement.
            } while ($statement !== false && $statement->nextRowset());
        } finally {
            $pdo->setAttribute(\PDO::ATTR_EMULATE_PREPARES, false);
        }
    }

    /**
     * Selects the test schema before anything reads the configuration.
     */
    public function __construct()
    {
        putenv('CLUBHUESLI_ENV=behat');
        Config::set(null);
        Database::setConnection(null);
    }

    /**
     * Empties the test schema and seeds it again (see {@see Fixtures}): admin account first.
     *
     * @param BeforeScenarioScope $scope Hook scope (unused).
     */
    #[BeforeScenario]
    public function resetDatabase(BeforeScenarioScope $scope): void
    {
        // Resetting the browser session only drops the cookies, and a change of the hash does not load the page
        // again: without a blank page the application could keep the sign-in of the previous scenario.
        if ($this->getSession()->isStarted()) {
            $this->getSession()->visit('about:blank');
        }

        $name = (string) Config::get('db.name', '');
        if (!str_ends_with($name, '_behat')) {
            throw new RuntimeException("Refusing to reset database «{$name}»: its name must end in _behat");
        }

        $pdo = Database::connection();
        foreach (self::TABLES as $table) {
            $pdo->exec('DELETE FROM `' . $table . '`');
        }

        $user    = Fixtures::seed();
        $userDao = new UserDao();

        $session      = new Session($userDao);
        $session->login($user);
        $this->kernel = new ApiKernel(null, $userDao, $session);
    }

    /**
     * Gives the browser a virtual passkey device (Chrome DevTools «WebAuthn» domain), so that
     * creating and using a passkey works without a person touching a security key.
     */
    #[Given('a virtual passkey device is available')]
    public function aVirtualPasskeyDeviceIsAvailable(): void
    {
        $this->visit('/');
        $driver = $this->getSession()->getDriver();
        $page   = (new \ReflectionProperty($driver, 'page'))->getValue($driver);
        $page->send('WebAuthn.enable', ['enableUI' => false]);
        // Chrome allows one internal authenticator per browser: add it once and only clear its passkeys later.
        if (self::$authenticatorId !== null) {
            $page->send('WebAuthn.clearCredentials', ['authenticatorId' => self::$authenticatorId]);

            return;
        }
        $result = $page->send('WebAuthn.addVirtualAuthenticator', ['options' => [
            'protocol'                    => 'ctap2',
            'transport'                   => 'internal',
            'hasResidentKey'              => true,
            'hasUserVerification'         => true,
            'isUserVerified'              => true,
            'automaticPresenceSimulation' => true,
        ]]);
        self::$authenticatorId = (string) $result['authenticatorId'];
    }

    /**
     * Logs out through the button in the header.
     */
    #[When('I log out')]
    public function iLogOut(): void
    {
        // The top bar can be wider than the headless window and the page scrolled: click through the script instead of the position.
        $this->getSession()->evaluateScript("document.getElementById('logout-button').click()");
        $this->iShouldEventuallySee('Chilis-Konto');
    }

    /**
     * Checks that the box of the participants is in the row right after the one of an event.
     *
     * @param string $title Title of the event.
     */
    #[Then('the participants are shown below the event :title')]
    public function theParticipantsAreShownBelow(string $title): void
    {
        $json = json_encode("({$title})", JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $above = "document.querySelector('[data-answers-row] .confirm')?.closest('tr').previousElementSibling.innerText.includes({$json})";
        if (!$this->getSession()->wait(5000, $above)) {
            throw new RuntimeException("The participants are not shown below the event «{$title}».");
        }
    }

    /**
     * Fills the form with which a coach cancels a player, from today for two weeks.
     */
    #[When('I enter a period of two weeks for the absence of the player')]
    public function iEnterAPeriodForThePlayer(): void
    {
        $from = (new \DateTimeImmutable())->format('Y-m-d');
        $to   = (new \DateTimeImmutable('+14 days'))->format('Y-m-d');
        $this->getSession()->executeScript(
            "document.getElementById('team-absence-from').value = '{$from}';"
            . "document.getElementById('team-absence-to').value = '{$to}';"
            . "document.getElementById('team-absence-reason').value = 'vacation';"
        );
    }

    /**
     * Clicks the button that deletes the absence in the member list.
     */
    #[When('I press "Löschen" in the absence of the player')]
    public function iDeleteTheAbsenceOfThePlayer(): void
    {
        $this->getSession()->getPage()->find('css', '[data-delete-absence]')?->click();
    }

    /**
     * Confirms in the box of the event; on the dashboard the button of the list has the same label.
     */
    #[When('I confirm the attendance')]
    public function iConfirmTheAttendance(): void
    {
        $this->getSession()->getPage()->find('css', '[data-answers-box] button[type="submit"]')?->click();
    }

    /**
     * Turns the coach account into one of a sports manager.
     *
     * @param string $email Login of the account.
     */
    #[Given('the account :email is a sports manager instead')]
    public function theAccountIsASportsManager(string $email): void
    {
        $users = new UserDao();
        $user  = $users->findByEmail($email)[0];
        $user->setRoles([\Clubhuesli\Model\Role::SPORTS_MANAGER]);
        $users->save($user);
    }

    /**
     * @param string $email Login of the account.
     */
    #[Given('the account :email has only the role communication')]
    public function theAccountIsForCommunication(string $email): void
    {
        $users = new UserDao();
        $user  = $users->findByEmail($email)[0];
        $user->setRoles([\Clubhuesli\Model\Role::COMMUNICATION]);
        $users->save($user);
    }

    /**
     * Opens the menu of the groups with the mouse, as a person does, and looks for both entries.
     */
    #[Then('the menu offers the group mails and the e-mail addresses')]
    public function theMenuOffersMailsAndAddresses(): void
    {
        if (!$this->getSession()->wait(5000, "!document.getElementById('nav-addresses').hidden && !document.getElementById('nav-mails').hidden")) {
            throw new RuntimeException('The menu entries are not there');
        }
        $this->getSession()->executeScript("document.querySelector('#menu-groups .topbar__toggle').click()");
        foreach (['nav-mails', 'nav-addresses'] as $id) {
            if (!$this->getSession()->wait(3000, "document.getElementById('{$id}').offsetParent !== null")) {
                throw new RuntimeException("The menu entry «{$id}» cannot be seen: " . $this->getSession()->evaluateScript(
                    "(() => { const link = document.getElementById('{$id}'); const out = []; for (let e = link; e; e = e.parentElement) { out.push(e.tagName + '#' + e.id + '.' + e.className + ' ' + getComputedStyle(e).display + ' ' + e.hidden); } return out.join(' | ') + ' width ' + window.innerWidth; })()"
                ));
            }
        }
    }

    /**
     * Opens the page of the e-mail addresses.
     */
    #[When('I visit the address page')]
    public function iVisitTheAddressPage(): void
    {
        $this->getSession()->executeScript("window.location.hash = '#/email-addresses'");
        if (!$this->getSession()->wait(5000, "document.querySelector('#address-rows [data-address]') !== null")) {
            throw new RuntimeException('The list of addresses did not appear');
        }
    }

    /**
     * @param string $address The address.
     */
    #[When('I mark the address :address as invalid')]
    public function iMarkTheAddressInvalid(string $address): void
    {
        $this->getSession()->getPage()->find('css', '#address-rows [data-address="' . $address . '"]')?->click();
    }

    #[When('I visit the data check page')]
    public function iVisitTheDataCheckPage(): void
    {
        // Within the running application, so that nothing is loaded again under the feet of the next step.
        $this->getSession()->executeScript("window.location.hash = '#/data-check'");
        if (!$this->getSession()->wait(5000, "document.querySelector('#check-rows tr') !== null || document.getElementById('check-empty')?.hidden === false")) {
            throw new RuntimeException('The data check page did not appear');
        }
    }

    #[When('I start the data check')]
    public function iStartTheDataCheck(): void
    {
        $this->getSession()->executeScript('window.confirm = () => true');
        $this->getSession()->getPage()->pressButton('check-start');
    }

    /**
     * @param string $email Recipient of the mail.
     */
    #[When('I open the data check link sent to :email')]
    public function iOpenTheDataCheckLink(string $email): void
    {
        $statement = Database::connection()->prepare('SELECT body FROM mail_queue WHERE recipient = :email ORDER BY id DESC LIMIT 1');
        $statement->execute(['email' => $email]);
        if (preg_match('/\?datacheck=([0-9a-f]{64})/', (string) $statement->fetchColumn(), $match) !== 1) {
            throw new RuntimeException("No data check link for {$email}");
        }
        $this->getSession()->visit($this->locatePath('/?datacheck=' . $match[1]));
    }

    #[When('I ask for deletion')]
    public function iAskForDeletion(): void
    {
        if (!$this->getSession()->wait(5000, "document.getElementById('answer-content')?.hidden === false")) {
            throw new RuntimeException('The data did not appear');
        }
        if ($this->getSession()->getPage()->find('css', '#app input, #app textarea, #app select') !== null) {
            throw new RuntimeException('The data must not be editable');
        }
        $this->getSession()->executeScript('window.confirm = () => true');
        $this->getSession()->getPage()->pressButton('Bitte löschen');
    }

    #[When('I anonymize the person')]
    public function iAnonymizeThePerson(): void
    {
        $this->getSession()->executeScript('window.confirm = () => true');
        $this->getSession()->getPage()->find('css', '#check-due [data-action="anonymize"]')?->click();
    }

    /**
     * Runs the reminder job against the test schema.
     */
    #[When('the reminder job runs')]
    public function theReminderJobRuns(): void
    {
        $groups  = new \Clubhuesli\Dao\GroupDao();
        $persons = new \Clubhuesli\Dao\PersonDao();
        $events  = new \Clubhuesli\Dao\TeamEventDao();
        $reader  = new \Clubhuesli\Service\MembershipReader($groups, new \Clubhuesli\Dao\SeasonDao(), new \Clubhuesli\Dao\MembershipDao(), $persons);
        (new \Clubhuesli\Service\EventReminderService(
            $events,
            $groups,
            $persons,
            new \Clubhuesli\Service\ParticipationService(new \Clubhuesli\Dao\ParticipationDao(), $events, $reader),
            new \Clubhuesli\Dao\EventNotificationDao(),
            new \Clubhuesli\Dao\MailQueueDao(),
            new \Clubhuesli\Service\GuardianshipService($persons)
        ))->run(new \DateTimeImmutable('now', new \DateTimeZone('Europe/Zurich')));
    }

    /**
     * Follows the answer link of the newest reminder to an address.
     */
    #[When('I follow the link :label of the reminder to :email')]
    public function iFollowTheReminderLink(string $label, string $email): void
    {
        $statement = Database::connection()->prepare('SELECT body FROM mail_queue WHERE recipient = :email ORDER BY id DESC LIMIT 1');
        $statement->execute(['email' => $email]);
        $answer = $label === 'Ich komme' ? 'attending' : 'absent';
        if (preg_match('/\?rsvp=[0-9a-f]{64}&answer=' . $answer . '/', (string) $statement->fetchColumn(), $match) !== 1) {
            throw new RuntimeException("No reminder with a link for {$email}");
        }
        $this->visit('/' . $match[0]);
    }

    /**
     * Opens the page «Mein Profil».
     */
    #[When('I open my profile')]
    public function iOpenMyProfile(): void
    {
        $this->visit('/#/profile');
        // The profile is filled after the request; the credentials are on a tab that is not shown at first.
        if (!$this->getSession()->wait(5000, "document.querySelector('#profile-name') !== null && document.querySelector('#profile-name').textContent !== ''")) {
            throw new RuntimeException('The profile did not load');
        }
    }

    /**
     * Opens the application and waits until the login form has been rendered.
     */
    #[Given('I am on the login page')]
    public function iAmOnTheLoginPage(): void
    {
        $this->visit('/');
        if (!$this->getSession()->wait(5000, "document.querySelector('#login-email') !== null")) {
            throw new RuntimeException('The login form did not appear');
        }
    }

    /**
     * Waits for text that the single-page application renders after a request.
     *
     * @param string $text Expected text.
     */
    #[Then('I should eventually see :text')]
    public function iShouldEventuallySee(string $text): void
    {
        $json = json_encode($text, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        if (!$this->getSession()->wait(5000, "document.body.innerText.includes({$json})")) {
            $page = (string) $this->getSession()->evaluateScript('document.body.innerText');
            throw new RuntimeException("The text «{$text}» did not appear within 5 seconds. Page text:\n" . mb_substr($page, 0, 3000));
        }
    }

    /**
     * Logs in through the login form.
     */
    #[Given('I am logged in as admin')]
    public function iAmLoggedInAsAdmin(): void
    {
        $this->iAmLoggedInWith('admin@example.org', 'geheimes-pw-1234');
    }

    /**
     * Logs in through the login dialog (e-mail address, name from the database, password).
     *
     * @param string $email    E-mail address.
     * @param string $password Password.
     */
    #[Given('I am logged in with :email and :password')]
    public function iAmLoggedInWith(string $email, string $password): void
    {
        $this->iAmOnTheLoginPage();
        $this->pressButton('E-Mail');
        $this->iShouldEventuallySee('Anmelden mit E-Mail');
        // The login always asks for the name; it is read from the database here.
        $statement = Database::connection()->prepare(
            'SELECT n.first_name, n.last_name FROM person p JOIN natural_person n ON n.person_id = p.id WHERE p.email = :email'
        );
        $statement->execute(['email' => $email]);
        $name = $statement->fetch();
        $this->fillField('login-email', $email);
        $this->fillField('login-first-name', (string) $name['first_name']);
        $this->fillField('login-last-name', (string) $name['last_name']);
        $this->fillField('login-password', $password);
        $this->pressButton('Anmelden');
        $this->iShouldBeLoggedIn();
    }

    /**
     * Creates a person with the role Geschäftsstelle through the API.
     *
     * @param string $email    E-mail address (also the login).
     * @param string $password Password.
     */
    #[Given('an office account :email with the password :password exists')]
    public function anOfficeAccountExists(string $email, string $password): void
    {
        $person = $this->api('POST', '/persons', [
            'personType' => 'NATURAL', 'firstName' => 'Office', 'lastName' => 'Konto', 'email' => $email,
        ]);
        $this->api('PUT', '/persons/' . $person['person']['id'] . '/account', ['roles' => ['office'], 'password' => $password]);
    }

    /**
     * Creates a person with the role Helferkoordinatorin through the API.
     *
     * @param string $email    E-mail address (also the login).
     * @param string $password Password.
     */
    #[Given('a helper coordinator account :email with the password :password exists')]
    public function aHelperCoordinatorAccountExists(string $email, string $password): void
    {
        $person = $this->api('POST', '/persons', [
            'personType' => 'NATURAL', 'firstName' => 'Helfer', 'lastName' => 'Koordination', 'email' => $email,
        ]);
        $this->api('PUT', '/persons/' . $person['person']['id'] . '/account', ['roles' => ['helper_coordinator'], 'password' => $password]);
    }

    #[Given('a J+S coordinator account :email with the password :password exists')]
    public function aJsCoordinatorAccountExists(string $email, string $password): void
    {
        $person = $this->api('POST', '/persons', [
            'personType' => 'NATURAL', 'firstName' => 'Jana', 'lastName' => 'Koordination', 'email' => $email,
        ]);
        $this->api('PUT', '/persons/' . $person['person']['id'] . '/account', ['roles' => ['js_coordinator'], 'password' => $password]);
    }

    /**
     * Creates a person with the role Finanzen through the API.
     *
     * @param string $email    E-mail address (also the login).
     * @param string $password Password.
     */
    #[Given('a finance account :email with the password :password exists')]
    public function aFinanceAccountExists(string $email, string $password): void
    {
        $person = $this->api('POST', '/persons', [
            'personType' => 'NATURAL', 'firstName' => 'Fina', 'lastName' => 'Konto', 'email' => $email,
        ]);
        $this->api('PUT', '/persons/' . $person['person']['id'] . '/account', ['roles' => ['finance'], 'password' => $password]);
    }

    /**
     * Gives an existing account the role helper coordinator.
     *
     * @param string $email E-mail address of the account.
     */
    #[Given('the account :email is also a helper coordinator')]
    public function theAccountIsAlsoACoordinator(string $email): void
    {
        $person = (string) (new UserDao())->findByEmail($email)[0]->getPersonId();
        $this->api('PUT', '/persons/' . $person . '/account', ['roles' => ['helper_coordinator']]);
    }

    /**
     * Stores a player whose licence still has to be applied for.
     *
     * @param string $name «First Last».
     * @param string $team Team name.
     */
    #[Given('a player :name of the team :team needs a licence')]
    public function aPlayerNeedsALicence(string $name, string $team): void
    {
        [$first, $last] = explode(' ', $name, 2);
        $this->api('POST', '/persons', [
            'personType' => 'NATURAL', 'teamMember' => true, 'teamRole' => 'PLAYER', 'licenseType' => 'new_license',
            'firstName' => $first, 'lastName' => $last, 'email' => 'lizenz@example.org',
            'birthDate' => (new \DateTimeImmutable('-20 years'))->format('Y-m-d'),
        ]);
    }

    /**
     * Stores a natural person through the API.
     *
     * @param string $name  «First Last».
     * @param string $email E-mail address.
     */
    #[Given('the person :name with the e-mail address :email exists')]
    public function thePersonExists(string $name, string $email): void
    {
        [$first, $last] = explode(' ', $name, 2);
        $this->api('POST', '/persons', [
            'personType' => 'NATURAL', 'firstName' => $first, 'lastName' => $last, 'email' => $email,
        ]);
    }

    /**
     * Opens the edit form of a person.
     *
     * @param string $name Display name.
     */
    #[When('I open the person :name')]
    public function iOpenThePerson(string $name): void
    {
        foreach ($this->api('GET', '/persons')['persons'] ?? [] as $person) {
            if ($person['displayName'] === $name) {
                $this->visit('/#/persons/' . $person['id']);
                $this->iShouldEventuallySee($name . ' bearbeiten');
                // The tabs appear when the groups and roles have been loaded.
                if (!$this->getSession()->wait(5000, "document.querySelector('#person-tabs') && !document.querySelector('#person-tabs').hidden")) {
                    throw new RuntimeException('Die Tabs des Personenformulars erscheinen nicht');
                }

                return;
            }
        }

        throw new RuntimeException("Person «{$name}» ist nicht erfasst");
    }

    /**
     * Opens a tab of the person form.
     *
     * @param string $name Label of the tab.
     */
    #[When('I open the tab :name')]
    public function iOpenTheTab(string $name): void
    {
        $tab = $this->getSession()->getPage()->find('xpath', "//button[@role='tab' and normalize-space()='{$name}']");
        if ($tab === null || !$tab->isVisible()) {
            throw new RuntimeException("Der Tab «{$name}» ist nicht sichtbar");
        }
        $tab->click();
    }

    /**
     * Checks that a tab is not offered.
     *
     * @param string $name Label of the tab.
     */
    #[Then('I should not see the tab :name')]
    public function iShouldNotSeeTheTab(string $name): void
    {
        $tab = $this->getSession()->getPage()->find('xpath', "//button[@role='tab' and normalize-space()='{$name}']");
        if ($tab !== null && $tab->isVisible()) {
            throw new RuntimeException("Der Tab «{$name}» ist unerwartet sichtbar");
        }
    }

    /**
     * Checks that a tab is offered.
     *
     * @param string $name Label of the tab.
     */
    #[Then('I should see the tab :name')]
    public function iShouldSeeTheTab(string $name): void
    {
        $tab = $this->getSession()->getPage()->find('xpath', "//button[@role='tab' and normalize-space()='{$name}']");
        if ($tab === null || !$tab->isVisible()) {
            throw new RuntimeException("Der Tab «{$name}» ist nicht sichtbar");
        }
    }

    /**
     * Stores the current season through the API.
     *
     * @param string $name Season name.
     */
    #[Given('the current season :name exists')]
    public function theCurrentSeasonExists(string $name): void
    {
        $this->api('POST', '/seasons', [
            'name'      => $name,
            'startDate' => (new \DateTimeImmutable('-100 days'))->format('Y-m-d'),
            'endDate'   => (new \DateTimeImmutable('+200 days'))->format('Y-m-d'),
        ]);
    }

    /**
     * Stores a group through the API.
     *
     * @param string $name Group name.
     * @param string $type TEAM, FUNCTIONARY or OTHER.
     */
    #[Given('the group :name of type :type exists')]
    public function theGroupExists(string $name, string $type): void
    {
        $this->api('POST', '/groups', ['name' => $name, 'groupType' => $type]);
    }

    /**
     * Stores an assignment type (Einsatzart) through the API.
     *
     * @param string $label Label of the assignment type.
     */
    #[Given('the assignment type :label exists')]
    public function theAssignmentTypeExists(string $label): void
    {
        $this->api('POST', '/helper/assignment-types', ['label' => $label, 'startOffsetMinutes' => -60, 'durationHours' => 3.5]);
    }

    /**
     * Stores an event type (Anlassart) with one position of an assignment type through the API.
     *
     * @param string $label      Label of the event type.
     * @param int    $quantity   Quantity.
     * @param string $assignment Label of the assignment type.
     */
    #[Given('the event type :label with :quantity of :assignment exists')]
    public function theEventTypeExists(string $label, int $quantity, string $assignment): void
    {
        $types = $this->api('GET', '/helper/assignment-types')['assignmentTypes'];
        $id    = array_values(array_filter($types, static fn (array $type): bool => $type['label'] === $assignment))[0]['id'];
        $this->api('POST', '/helper/event-types', [
            'label' => $label, 'positions' => [['assignmentTypeId' => $id, 'quantity' => $quantity]],
        ]);
    }

    /**
     * Creates a person with an account without a role (basic access) through the API.
     *
     * @param string $email    E-mail address (also the login).
     * @param string $password Password.
     */
    #[Given('a basic account :email with the password :password exists')]
    public function aBasicAccountExists(string $email, string $password): void
    {
        $person = $this->api('POST', '/persons', [
            'personType' => 'NATURAL', 'firstName' => 'Peter', 'lastName' => 'Muster', 'email' => $email, 'birthDate' => '1985-05-05',
        ]);
        $this->api('PUT', '/persons/' . $person['person']['id'] . '/account', ['roles' => [], 'password' => $password]);
    }

    /**
     * Stores a helper event of an event type some days ahead through the API.
     *
     * @param string $label Label of the event.
     * @param string $type  Label of the event type.
     * @param int    $days  Days from today.
     */
    #[Given('the helper event :label of the event type :type in :days days exists')]
    public function theHelperEventExists(string $label, string $type, int $days): void
    {
        $types = $this->api('GET', '/helper/event-types')['eventTypes'];
        $id    = array_values(array_filter($types, static fn (array $row): bool => $row['label'] === $type))[0]['id'];
        $this->api('POST', '/helper/events', [
            'label' => $label, 'eventTypeId' => $id, 'date' => (new \DateTimeImmutable("+{$days} days"))->format('Y-m-d'),
            'startTime' => '18:00', 'endTime' => '22:00',
        ]);
    }

    /**
     * Sets a stored group to inactive.
     *
     * @param string $name Name of the group.
     */
    #[Given('the group :name is inactive')]
    public function theGroupIsInactive(string $name): void
    {
        $dao   = new \Clubhuesli\Dao\GroupDao();
        $group = $dao->findByName($name) ?? throw new RuntimeException("Group «{$name}» is not stored");
        $group->setStatus('INACTIVE');
        $dao->save($group);
    }

    /**
     * Makes a group a child group through the API.
     *
     * @param string $child  Child group.
     * @param string $parent Parent group.
     */
    #[Given('the group :child is a subgroup of :parent')]
    public function theGroupIsASubgroup(string $child, string $parent): void
    {
        $this->api('POST', '/groups/' . $this->groupId($parent) . '/children', ['childId' => $this->groupId($child)]);
    }

    /**
     * Stores a natural person through the API and assigns it to a group.
     *
     * @param string $name   «First Last».
     * @param string $group  Group name.
     * @param string $season Season name.
     */
    #[Given('the person :name is assigned to the group :group in the season :season')]
    public function thePersonIsAssigned(string $name, string $group, string $season): void
    {
        [$first, $last] = explode(' ', $name, 2);
        $person = $this->api('POST', '/persons', [
            'personType' => 'NATURAL', 'firstName' => $first, 'lastName' => $last, 'email' => 'person@example.org',
        ]);
        $seasons = $this->api('GET', '/seasons')['seasons'] ?? [];
        $seasonId = null;
        foreach ($seasons as $row) {
            if ($row['name'] === $season) {
                $seasonId = $row['id'];
            }
        }
        $this->api('POST', '/memberships', [
            'groupId' => $this->groupId($group), 'personId' => $person['person']['id'], 'seasonId' => $seasonId,
        ]);
    }

    /**
     * Stores a player (a natural person) and assigns it to a team as player.
     *
     * @param string $name   «First Last».
     * @param string $group  Team name.
     * @param string $season Season name.
     */
    #[Given('the player :name is assigned to the team :group in the season :season')]
    public function thePlayerIsAssigned(string $name, string $group, string $season): void
    {
        [$first, $last] = explode(' ', $name, 2);
        $person = $this->api('POST', '/persons', [
            'personType' => 'NATURAL', 'teamMember' => true, 'firstName' => $first, 'lastName' => $last,
            'email' => 'spielerin@example.org', 'birthDate' => (new \DateTimeImmutable('-20 years'))->format('Y-m-d'),
        ]);
        $seasonId = null;
        foreach ($this->api('GET', '/seasons')['seasons'] ?? [] as $row) {
            if ($row['name'] === $season) {
                $seasonId = $row['id'];
            }
        }
        $this->api('POST', '/memberships', [
            'groupId' => $this->groupId($group), 'personId' => $person['person']['id'], 'seasonId' => $seasonId, 'role' => 'PLAYER',
        ]);
    }

    /**
     * Stores an adult player of a team with an account without a role and without a phone number.
     *
     * @param string $email    E-mail address (also the login).
     * @param string $password Password.
     * @param string $team     Team name.
     * @param string $season   Season name.
     */
    #[Given('a player account :email with the password :password exists for the team :team in the season :season')]
    public function aPlayerAccountExists(string $email, string $password, string $team, string $season): void
    {
        $player = $this->api('POST', '/persons', [
            'personType' => 'NATURAL', 'teamMember' => true, 'firstName' => 'Peter', 'lastName' => 'Muster',
            'email' => $email, 'birthDate' => (new \DateTimeImmutable('-20 years'))->format('Y-m-d'),
        ])['person']['id'];
        $seasonId = array_column($this->api('GET', '/seasons')['seasons'], 'id', 'name')[$season];
        $this->api('POST', '/memberships', [
            'groupId' => $this->groupId($team), 'personId' => $player, 'seasonId' => $seasonId, 'role' => 'PLAYER',
        ]);
        $this->api('PUT', '/persons/' . $player . '/account', ['roles' => [], 'password' => $password]);
    }

    /**
     * Books a fine of CHF 5.00 for the player (test data, directly in the storage).
     *
     * @param string $email E-mail address of the player.
     * @param string $team  Team name.
     */
    #[Given('the player :email has an open fine in the team :team')]
    public function thePlayerHasAnOpenFine(string $email, string $team): void
    {
        // Looked up among the persons: a child has no account.
        $person = (string) array_column($this->api('GET', '/persons')['persons'], 'id', 'email')[$email];
        (new \Clubhuesli\Dao\CashDao())->addFine($this->groupId($team), [
            'id' => \Clubhuesli\Uuid::generate(), 'personId' => $person, 'fineTypeId' => null, 'reason' => 'Zu spät',
            'amount' => 500, 'date' => date('Y-m-d'), 'eventId' => null, 'comment' => null,
        ], $person);
    }

    /**
     * Stores a match of a team directly (test data).
     *
     * @param string $team  Team name.
     * @param string $title Title of the match.
     * @param int    $days  Days from today.
     */
    #[Given('the team :team has a match :title in :days days')]
    public function theTeamHasAMatch(string $team, string $title, int $days): void
    {
        $match = new \Clubhuesli\Model\TeamEvent();
        $match->setTeamId($this->groupId($team));
        $match->setKind(\Clubhuesli\Model\EventKind::MATCH);
        $match->fillFromArray([
            'title' => $title, 'date' => (new \DateTimeImmutable("+{$days} days"))->format('Y-m-d'), 'startTime' => '18:00',
            'endTime' => '20:00', 'location' => 'Sporthalle Nord', 'opponent' => 'BC Gegner', 'home' => true,
        ]);
        $match->setDeadline($match->defaultDeadline());
        (new \Clubhuesli\Dao\TeamEventDao())->save($match);
    }

    /**
     * Moves a match of the team plan by one day (test data, directly in the storage).
     *
     * @param string $title Title of the match.
     */
    #[When('the match :title is moved by one day')]
    public function theMatchIsMovedByOneDay(string $title): void
    {
        $dao = new \Clubhuesli\Dao\TeamEventDao();
        foreach ((new \Clubhuesli\Dao\GroupDao())->findAll() as $group) {
            foreach ($dao->findByTeam((string) $group->getId()) as $match) {
                if ($match->getTitle() === $title) {
                    $match->fillFromArray(['date' => (new \DateTimeImmutable((string) $match->getDate()))->modify('+1 day')->format('Y-m-d')]);
                    $dao->save($match);

                    return;
                }
            }
        }
        throw new RuntimeException("Das Spiel {$title} ist nicht erfasst");
    }

    /**
     * Opens the detail page of a group and waits for its members.
     *
     * @param string $name Group name.
     */
    #[When('I open the group :name')]
    public function iOpenTheGroup(string $name): void
    {
        $this->visit('/#/groups/' . $this->groupId($name));
        $this->iShouldEventuallySee($name);
    }

    /**
     * Clicks a button in the table row of a member.
     *
     * @param string $button Button label.
     * @param string $member Name of the member.
     */
    #[When('I click :button in the row of :member')]
    public function iClickInTheRowOf(string $button, string $member): void
    {
        $this->iShouldEventuallySee($member);
        $row = $this->getSession()->getPage()->find(
            'xpath',
            sprintf("//tr[.//a[normalize-space()='%1\$s'] or td[normalize-space()='%1\$s']]//button[normalize-space()='%2\$s']", $member, $button)
        );
        if ($row === null) {
            throw new RuntimeException("Button «{$button}» in der Zeile von «{$member}» nicht gefunden");
        }
        $row->click();
    }

    /**
     * Empties the stand-in server for CashCtrl.
     */
    #[Given('CashCtrl has no contacts')]
    public function cashCtrlHasNoContacts(): void
    {
        if (@file_get_contents('http://localhost:8082/reset') === false) {
            throw new RuntimeException('Der Ersatzserver für CashCtrl läuft nicht (bin/behat_ui.sh)');
        }
    }

    /**
     * Selects the category of a new contact.
     */
    #[When('I choose the category :category for :member')]
    public function iChooseTheCategoryFor(string $category, string $member): void
    {
        $this->iShouldEventuallySee($member);
        $select = $this->getSession()->getPage()->find('css', sprintf('select[aria-label="Kategorie für %s"]', $member));
        if ($select === null) {
            throw new RuntimeException("Kategorienauswahl für «{$member}» nicht gefunden");
        }
        $select->selectOption($category);
    }

    /**
     * Makes the browser's confirm dialogs answer «OK» (they cannot be reached from the test otherwise).
     */
    #[When('I accept the next confirmation')]
    public function iAcceptTheNextConfirmation(): void
    {
        $this->getSession()->executeScript('window.confirm = () => true;');
    }

    /**
     * Clicks a button of the open confirmation box.
     *
     * @param string $button Button label.
     */
    #[When('I confirm with :button')]
    public function iConfirmWith(string $button): void
    {
        $this->clickInConfirmation($button);
    }

    /**
     * Checks that the open confirmation box offers a button.
     *
     * @param string $button Button label.
     */
    #[Then('the confirmation offers :button')]
    public function theConfirmationOffers(string $button): void
    {
        $this->iShouldEventuallySee($button);
        if ($this->getSession()->getPage()->find('xpath', "//div[contains(@class,'confirm')]//button[normalize-space()='{$button}']") === null) {
            throw new RuntimeException("Die Sicherheitsabfrage bietet «{$button}» nicht an");
        }
    }

    /**
     * Checks that a group is shown in the tree below another group.
     *
     * @param string $child  Child group.
     * @param string $parent Parent group.
     */
    #[Then('the tree shows :child below :parent')]
    public function theTreeShowsBelow(string $child, string $parent): void
    {
        $xpath = sprintf(
            "//ul[contains(@class,'tree')]//li[a[normalize-space()='%s']]/ul/li[a[normalize-space()='%s']]",
            $parent,
            $child
        );
        if ($this->getSession()->getPage()->find('xpath', $xpath) === null) {
            throw new RuntimeException("«{$child}» fehlt im Baum unter «{$parent}»");
        }
    }

    /**
     * Checks that a group is shown at the top level of the tree.
     *
     * @param string $name Group name.
     */
    #[Then('the tree shows :name as a root group')]
    public function theTreeShowsARoot(string $name): void
    {
        $xpath = sprintf("//ul[contains(@class,'tree')]/li[a[normalize-space()='%s']]", $name);
        if ($this->getSession()->getPage()->find('xpath', $xpath) === null) {
            throw new RuntimeException("«{$name}» ist keine Wurzelgruppe im Baum");
        }
    }

    /**
     * Clicks a button inside the confirmation box.
     *
     * @param string $button Button label.
     */
    private function clickInConfirmation(string $button): void
    {
        $element = $this->getSession()->getPage()->find(
            'xpath',
            "//div[contains(@class,'confirm')]//button[normalize-space()='{$button}']"
        );
        if ($element === null) {
            throw new RuntimeException("Die Sicherheitsabfrage bietet «{$button}» nicht an");
        }
        $element->click();
    }

    /**
     * Returns the id of a group.
     *
     * @param string $name Group name.
     *
     * @return string The id.
     */
    private function groupId(string $name): string
    {
        foreach ($this->api('GET', '/groups')['groups'] ?? [] as $group) {
            if ($group['name'] === $name) {
                return (string) $group['id'];
            }
        }

        throw new RuntimeException("Gruppe «{$name}» ist nicht erfasst");
    }

    /**
     * Calls the API directly and fails on an error.
     *
     * @param string               $method HTTP method.
     * @param string               $path   Path below /api.
     * @param array<string, mixed> $body   Body.
     *
     * @return array<string, mixed> The response data.
     */
    private function api(string $method, string $path, array $body = []): array
    {
        $response = $this->kernel->handle(Request::create($method, $path, $body));
        if ($response->getStatus() >= 400) {
            throw new RuntimeException("{$method} {$path}: " . json_encode($response->getData(), JSON_UNESCAPED_UNICODE));
        }
        $data = $response->getData();

        return is_array($data) ? $data : [];
    }

    // ---------------------------------------------------------------------
    // Self-registration of helpers
    // ---------------------------------------------------------------------

    /**
     * Reads the last mail to an address from the queue and returns the confirmation link of the registration.
     *
     * @param string $email     Recipient.
     * @param string $parameter Query parameter of the link: `registration` or `access`.
     *
     * @return string The link as written in the mail (relative to the application when `app.url` is not set).
     */
    private function registrationLinkOf(string $email, string $parameter = 'registration'): string
    {
        $statement = Database::connection()->prepare('SELECT body FROM mail_queue WHERE recipient = :email ORDER BY id DESC LIMIT 1');
        $statement->execute(['email' => $email]);
        $body = (string) $statement->fetchColumn();
        if (preg_match('~(\S*\?' . $parameter . '=[A-Za-z0-9_-]+)~', $body, $match) !== 1) {
            throw new RuntimeException("Die Mail an {$email} enthält keinen Bestätigungslink: {$body}");
        }

        return $match[1];
    }

    /**
     * Opens the confirmation link of the last registration mail, as a visitor who is not logged in.
     *
     * @param string $email Recipient of the mail.
     */
    #[When('I open the confirmation link from the mail to :email')]
    public function iOpenTheConfirmationLinkFromTheMail(string $email): void
    {
        $this->visit('/' . ltrim((string) preg_replace('~^https?://[^/]+/?~', '', $this->registrationLinkOf($email)), '/'));
        $this->getSession()->wait(5000, "document.querySelector('#invitation-checking') !== null || document.querySelector('#login-email') !== null");
    }

    /**
     * Opens the invitation link from the last invitation mail, as a visitor who is not logged in.
     *
     * @param string $email Recipient of the mail.
     */
    #[When('I open the confirmation link from the mail to :email as invitation')]
    public function iOpenTheInvitationLinkFromTheMail(string $email): void
    {
        $this->visit('/' . ltrim((string) preg_replace('~^https?://[^/]+/?~', '', $this->registrationLinkOf($email, 'invitation')), '/'));
        $this->getSession()->wait(5000, "document.querySelector('#invitation-checking') !== null || document.querySelector('#login-email') !== null");
    }

    /**
     * Opens the link of the last «Zugang vergessen» mail, as a visitor who is not logged in.
     *
     * @param string $email Recipient of the mail.
     */
    #[When('I open the reset link from the mail to :email')]
    public function iOpenTheResetLinkFromTheMail(string $email): void
    {
        $this->visit('/' . ltrim((string) preg_replace('~^https?://[^/]+/?~', '', $this->registrationLinkOf($email, 'access')), '/'));
        $this->getSession()->wait(5000, "document.querySelector('#recovery-checking') !== null");
    }

    /**
     * Registers a helper through the API and confirms the mail, so that the account exists (the visitor is not logged in).
     *
     * @param string $name     «First Last».
     * @param string $email    E-mail address.
     * @param string $password Password.
     */
    #[Given('a self-registered helper :name with the e-mail address :email and the password :password exists')]
    public function aSelfRegisteredHelperExists(string $name, string $email, string $password): void
    {
        [$first, $last] = explode(' ', $name, 2);
        $userDao = new UserDao();
        $visitor = new ApiKernel(null, $userDao, new Session($userDao));
        $answer  = $visitor->handle(Request::create('POST', '/auth/registration', [
            'firstName' => $first, 'lastName' => $last, 'email' => $email, 'phone' => '079 123 45 67', 'consent' => true,
        ]));
        if ($answer->getStatus() !== 200) {
            throw new RuntimeException('Registrierung fehlgeschlagen: ' . json_encode($answer->getData(), JSON_UNESCAPED_UNICODE));
        }
        $link  = $this->registrationLinkOf($email);
        $token = substr($link, (int) strpos($link, '?registration=') + strlen('?registration='));
        $done  = $visitor->handle(Request::create('POST', '/auth/registration/complete', [
            'token' => $token, 'password' => $password, 'passwordRepeat' => $password,
        ]));
        if ($done->getStatus() !== 200) {
            throw new RuntimeException('Bestätigung fehlgeschlagen: ' . json_encode($done->getData(), JSON_UNESCAPED_UNICODE));
        }
    }

    // ---------------------------------------------------------------------
    // Sprint 2: invitation link, coach, basic access
    // ---------------------------------------------------------------------

    /** @var string|null Invitation link read from the page, opened later as somebody else. */
    private ?string $invitationLink = null;

    /**
     * Opens the form for a new person.
     */
    #[When('I open the form for a new person')]
    public function iOpenTheFormForANewPerson(): void
    {
        $this->visit('/#/persons/new');
        if (!$this->getSession()->wait(5000, "document.querySelector('#firstName') !== null")) {
            throw new RuntimeException('Das Formular für neue Personen erscheint nicht');
        }
    }

    /**
     * Reads the invitation link that the page shows right after a person was captured.
     */
    #[When('I remember the invitation link')]
    public function iRememberTheInvitationLink(): void
    {
        $js = "(document.querySelector('#invitation-link-field') || {textContent: ''}).textContent !== ''";
        if (!$this->getSession()->wait(5000, $js)) {
            throw new RuntimeException('Es wird kein Einladungslink angezeigt');
        }
        $this->invitationLink = (string) $this->getSession()->evaluateScript("document.querySelector('#invitation-link-field').textContent");
        if (!str_contains($this->invitationLink, '?invitation=')) {
            throw new RuntimeException('Unerwarteter Einladungslink: ' . $this->invitationLink);
        }
    }

    /**
     * Opens the remembered invitation link, as a visitor who is not logged in.
     */
    #[When('I open the remembered invitation link')]
    public function iOpenTheRememberedInvitationLink(): void
    {
        $link = $this->invitationLink ?? throw new RuntimeException('Es wurde kein Einladungslink gemerkt');
        $this->visit($link);
        $this->getSession()->wait(5000, "document.querySelector('#invitation-checking') !== null || document.querySelector('#login-email') !== null");
    }

    /**
     * Checks that the address no longer carries the token.
     */
    #[Then('the address does not contain the token')]
    public function theAddressDoesNotContainTheToken(): void
    {
        $url = $this->getSession()->getCurrentUrl();
        if (str_contains($url, 'invitation=')) {
            throw new RuntimeException("Der Token steht noch in der Adresse: {$url}");
        }
    }

    /**
     * Lets the invitation of a person expire (the test schema is written to directly).
     *
     * @param string $name «First Last».
     */
    #[Given('the invitation of :name has expired')]
    public function theInvitationHasExpired(string $name): void
    {
        $statement = Database::connection()->prepare(
            "UPDATE account_token SET valid_until = '2000-01-01 00:00:00' WHERE person_id ="
            . " (SELECT person_id FROM natural_person WHERE CONCAT(first_name, ' ', last_name) = :name)"
        );
        $statement->execute(['name' => $name]);
        if ($statement->rowCount() === 0) {
            throw new RuntimeException("«{$name}» hat keine Einladung");
        }
    }

    /**
     * Creates a person with the role coach directly (the team assignment is not checked here).
     *
     * @param string $email    E-mail address (also the login).
     * @param string $password Password.
     */
    #[Given('a coach account :email with the password :password exists')]
    public function aCoachAccountExists(string $email, string $password): void
    {
        $created = $this->api('POST', '/persons', [
            'personType' => 'NATURAL', 'teamMember' => true, 'firstName' => 'Cora', 'lastName' => 'Trainerin', 'email' => $email,
            'birthDate' => (new \DateTimeImmutable('-35 years'))->format('Y-m-d'),
        ]);
        $id = $created['person']['id'];
        $users = new UserDao();
        $user  = $users->findPerson($id) ?? throw new RuntimeException('Person nicht gespeichert');
        $user->setPassword($password);
        $user->setRoles([\Clubhuesli\Model\Role::COACH]);
        $users->save($user);
        $this->coachPersonId = (string) $id;
    }

    #[Given('the coach also has the role admin')]
    public function theCoachAlsoHasTheRoleAdmin(): void
    {
        $users = new UserDao();
        $user  = $users->findPerson($this->coachPersonId) ?? throw new RuntimeException('Person nicht gespeichert');
        $user->setRoles([\Clubhuesli\Model\Role::COACH, \Clubhuesli\Model\Role::ADMIN]);
        $users->save($user);
    }

    #[When('I give myself the role of the treasurer')]
    public function iGiveMyselfTheTreasurerRole(): void
    {
        $this->getSession()->getPage()->find('css', '[data-treasurer]')?->click();
    }

    #[When('I fine the first member with :label')]
    public function iFineTheFirstMember(string $label): void
    {
        $page = $this->getSession()->getPage();
        $this->getSession()->executeScript("document.querySelector('#fine-persons option').selected = true");
        $page->selectFieldOption('fine-type', "{$label} (CHF 5.00)");
        $this->pressButton('Strafe vergeben');
    }

    #[Given('the next season :name exists')]
    public function theNextSeasonExists(string $name): void
    {
        $this->api('POST', '/seasons', [
            'name'      => $name,
            'startDate' => (new \DateTimeImmutable('+201 days'))->format('Y-m-d'),
            'endDate'   => (new \DateTimeImmutable('+565 days'))->format('Y-m-d'),
        ]);
    }

    #[When('I switch the first entry to the group :group')]
    public function iSwitchTheFirstEntry(string $group): void
    {
        $page = $this->getSession()->getPage();
        $page->find('css', '#change-rows [data-action="switch"]')?->click();
        $page->selectFieldOption('switch-group', $group);
        $this->pressButton('Wechsel speichern');
    }

    #[When('I take over the balance :balance with :amount open for the first member')]
    public function iTakeOverTheBalance(string $balance, string $amount): void
    {
        $page = $this->getSession()->getPage();
        $this->getSession()->executeScript("document.getElementById('takeover-date').value = new Date().toISOString().slice(0, 10)");
        $page->fillField('takeover-balance', $balance);
        $page->find('css', '#takeover-accounts [data-person]')?->setValue($amount);
        $this->pressButton('Anfangsbestand übernehmen');
    }

    #[When('I cancel the first entry because :reason')]
    public function iCancelTheFirstEntry(string $reason): void
    {
        $text = json_encode($reason, JSON_THROW_ON_ERROR);
        $this->getSession()->executeScript("window.prompt = () => {$text}");
        $this->getSession()->getPage()->find('css', '#cash-history-rows [data-cancel]')?->click();
    }

    #[When('I remind the first person')]
    public function iRemindTheFirstPerson(): void
    {
        $this->getSession()->getPage()->find('css', '[data-remind]')?->click();
    }

    #[When('I book everything as paid')]
    public function iBookEverythingAsPaid(): void
    {
        $page = $this->getSession()->getPage();
        $page->find('css', '[data-pay]')?->click();
        $page->selectFieldOption('payment-method', 'TWINT');
        $this->pressButton('Alles bezahlt');
    }

    /**
     * Stores a minor player of a team and an account without a role for a parent linked to it.
     *
     * @param string $email    E-mail address of the parent (also the login).
     * @param string $password Password.
     * @param string $child    «First Last» of the child.
     * @param string $team     Team name.
     * @param string $season   Season name.
     */
    #[Given('a parent account :email with the password :password exists for :child of the team :team in the season :season')]
    public function aParentAccountExists(string $email, string $password, string $child, string $team, string $season): void
    {
        [$first, $last] = explode(' ', $child, 2);
        $player = $this->api('POST', '/persons', [
            'personType' => 'NATURAL', 'teamMember' => true, 'firstName' => $first, 'lastName' => $last,
            'email' => 'kind@example.org', 'birthDate' => (new \DateTimeImmutable('-14 years'))->format('Y-m-d'),
        ])['person']['id'];
        $seasonId = null;
        foreach ($this->api('GET', '/seasons')['seasons'] ?? [] as $row) {
            if ($row['name'] === $season) {
                $seasonId = $row['id'];
            }
        }
        $this->api('POST', '/memberships', [
            'groupId' => $this->groupId($team), 'personId' => $player, 'seasonId' => $seasonId, 'role' => 'PLAYER',
        ]);
        $this->aBasicAccountExists($email, $password);
        $parent = (new UserDao())->findByEmail($email)[0] ?? null;
        $this->api('PUT', '/persons/' . $player . '/guardians', ['guardianIds' => [$parent?->getPersonId()]]);
    }

    /**
     * Waits until the list of the next events shows the new answer (it is loaded again after the confirmation).
     */
    #[Then('the list shows the event as registered')]
    public function theListShowsTheEventAsRegistered(): void
    {
        if (!$this->getSession()->wait(5000, "document.querySelector('#my-events [data-yes][aria-pressed=\"true\"]') !== null")) {
            throw new RuntimeException('The event is not shown as registered');
        }
    }

    /**
     * Signs a stored person up for the first open assignment of a helper event (test data, through the API).
     *
     * @param string $name       «First Last».
     * @param string $assignment Label of the assignment.
     * @param string $label      Label of the helper event.
     */
    #[Given(':name signed up for :assignment of the helper event :label')]
    public function thePersonSignedUp(string $name, string $assignment, string $label): void
    {
        $persons = array_column($this->api('GET', '/persons')['persons'], 'id', 'displayName');
        $events  = array_column($this->api('GET', '/helper/events')['events'], 'id', 'label');
        foreach ($this->api('GET', '/helper/events/' . $events[$label])['event']['shifts'] as $shift) {
            foreach ($shift['assignments'] as $row) {
                if ($row['label'] === $assignment) {
                    $this->api('POST', '/helper/assignments/' . $row['id'] . '/signup', ['helperId' => $persons[$name]]);

                    return;
                }
            }
        }
        throw new RuntimeException("No assignment «{$assignment}» in «{$label}»");
    }

    /**
     * Chooses the radio button of a match in the form of a helper event.
     */
    #[When('I choose the match of :team')]
    public function iChooseTheMatch(string $team): void
    {
        $json = json_encode($team, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $script = "(() => { const label = [...document.querySelectorAll('#helper-event-games label')]"
            . ".find((item) => item.textContent.includes({$json})); label?.click(); return label !== undefined; })()";
        if ($this->getSession()->evaluateScript($script) !== true) {
            throw new RuntimeException("No match of «{$team}» is offered");
        }
    }

    /**
     * Waits until all parts of the dashboard are filled; before that the links below them still move.
     */
    #[Then('the dashboard has loaded')]
    public function theDashboardHasLoaded(): void
    {
        if (!$this->getSession()->wait(5000, "document.querySelector('#app .page-title[data-loaded]') !== null")) {
            throw new RuntimeException('The dashboard did not finish loading');
        }
    }

    /**
     * Checks that a day of the calendar is marked as one with a helper assignment.
     */
    #[Then('the calendar marks a day with a helper assignment')]
    public function theCalendarMarksAHelperDay(): void
    {
        if (!$this->getSession()->wait(5000, "document.querySelector('#my-calendar .cal__day--helper') !== null")) {
            throw new RuntimeException('No day is marked');
        }
    }

    /**
     * Opens the page of the group mails through the menu.
     */
    #[When('I visit the group mail page')]
    public function iOpenTheGroupMails(): void
    {
        $this->getSession()->executeScript("window.location.hash = '#/group-mails'");
        if (!$this->getSession()->wait(5000, "document.querySelector('#mail-groups input') !== null")) {
            throw new RuntimeException('The form for group mails did not appear');
        }
    }

    /**
     * @param string $group Name of the group.
     */
    #[When('I check the mail group :group')]
    public function iCheckTheMailGroup(string $group): void
    {
        $this->getSession()->getPage()->checkField($group);
    }

    /**
     * @param string $group Name of the group.
     */
    #[When('I uncheck the mail group :group')]
    public function iUncheckTheMailGroup(string $group): void
    {
        $this->getSession()->getPage()->uncheckField($group);
    }

    /**
     * @param string $group Name of the group.
     * @param string $state «checked», «partly checked» or «unchecked».
     */
    #[Then('the mail group :group is :state')]
    public function theMailGroupIs(string $group, string $state): void
    {
        $name   = json_encode($group, JSON_UNESCAPED_UNICODE);
        $actual = $this->getSession()->evaluateScript(<<<JS
            (() => {
                const label = [...document.querySelectorAll('#mail-groups label')].find((each) => each.textContent.trim() === {$name});
                const box = label.querySelector('input');
                return box.indeterminate ? 'partly checked' : (box.checked ? 'checked' : 'unchecked');
            })()
            JS);
        if ($actual !== $state) {
            throw new RuntimeException("The group «{$group}» is {$actual}");
        }
    }

    /**
     * Writes a mail with bold text, a list and an attachment and sends it.
     *
     * @param string $subject Subject.
     * @param string $group   Name of the group.
     */
    #[When('I uncheck the first mail recipient')]
    public function iUncheckARecipient(): void
    {
        if (!$this->getSession()->wait(5000, "document.querySelector('#mail-recipients input') !== null")) {
            throw new RuntimeException('There are no recipients');
        }
        $this->getSession()->executeScript("document.querySelector('#mail-recipients input').click()");
    }

    /**
     * @param string $subject Subject of the mail.
     * @param string $group   Name of the group.
     */
    #[When('I write the group mail :subject to :group')]
    public function iWriteTheGroupMail(string $subject, string $group): void
    {
        $page = $this->getSession()->getPage();
        $page->checkField($group);
        if (!$this->getSession()->wait(5000, "!document.getElementById('mail-send').disabled")) {
            throw new RuntimeException('There are no recipients');
        }
        $page->fillField('mail-subject', $subject);
        // Type through the toolbar, as a person does, and attach a file built in the browser.
        $this->getSession()->executeScript(<<<'JS'
            const editor = document.getElementById('mail-text');
            editor.focus();
            document.querySelector('[data-command="bold"]').click();
            document.execCommand('insertText', false, 'Wichtig');
            const files = new DataTransfer();
            files.items.add(new File(['Programm'], 'programm.txt', { type: 'text/plain' }));
            document.getElementById('mail-files').files = files.files;
            window.confirm = () => true;
            JS);
        $page->pressButton('mail-send');
    }

    /**
     * Opens one entry of the log.
     *
     * @param string $subject Subject of the mail.
     */
    #[When('I open the logged mail :subject')]
    public function iOpenTheLoggedMail(string $subject): void
    {
        $this->getSession()->getPage()->pressButton($subject);
    }

    /**
     * Checks that the formatting of the editor arrived.
     */
    #[Then('the logged mail has bold text')]
    public function theLoggedMailHasBoldText(): void
    {
        if (!$this->getSession()->wait(5000, "document.querySelector('#mail-detail strong') !== null")) {
            throw new RuntimeException('No bold text in the logged mail');
        }
    }

    /**
     * Checks that the list has one navigation only: a view that is built twice has two.
     */
    #[Then('there is exactly one pager')]
    public function thereIsExactlyOnePager(): void
    {
        // Give a second rendering the time to finish.
        $this->getSession()->wait(1000, 'false');
        $count = (int) $this->getSession()->evaluateScript("return document.querySelectorAll('.pager').length");
        if ($count !== 1) {
            throw new RuntimeException("Expected one pager, found {$count}");
        }
    }

    /**
     * Fills in the cancellation for a period, from today, and sends it.
     *
     * @param int $days Length of the period.
     */
    #[When('I cancel the period of the next :days days')]
    public function iCancelThePeriod(int $days): void
    {
        // The value of a date field depends on the locale of the browser when typed: set it directly.
        $from = (new \DateTimeImmutable('today'))->format('Y-m-d');
        $to   = (new \DateTimeImmutable("+{$days} days"))->format('Y-m-d');
        $this->getSession()->executeScript(
            "document.getElementById('absence-from').value = '{$from}';"
            . "document.getElementById('absence-to').value = '{$to}';"
            . "document.getElementById('absence-reason').value = 'vacation';"
            . "document.getElementById('absence-form').requestSubmit();"
        );
    }

    /**
     * Sends the form with the reason of a cancellation (the top bar has a button «Abmelden» too: the logout).
     */
    #[When('I submit the cancellation')]
    public function iSubmitTheCancellation(): void
    {
        $button = $this->getSession()->getPage()->find('css', '[data-form] button[type=submit]')
            ?? throw new RuntimeException('There is no cancellation form');
        $button->press();
    }

    /**
     * Opens the calendar of a team.
     *
     * @param string $team Team name.
     */
    #[When('I open the calendar of the team :team')]
    public function iOpenTheCalendarOfTheTeam(string $team): void
    {
        $this->visit('/#/teams/' . $this->groupId($team) . '/events');
    }

    /** @var string|null Id of the person of the last coach account. */
    private ?string $coachPersonId = null;

    /**
     * Makes the admin a team member with an AHV number and the guardian of a new minor child.
     *
     * @param string $first First name of the child.
     * @param string $last  Last name of the child.
     */
    #[Given('the admin is a team member with the child :first :last')]
    public function theAdminIsATeamMemberWithTheChild(string $first, string $last): void
    {
        $persons = new \Clubhuesli\Dao\PersonDao();
        $admin   = (new UserDao())->findByEmail('admin@example.org')[0];
        $former  = $persons->find((string) $admin->getId());
        $member  = \Clubhuesli\Model\TeamMember::fromArray([
            'firstName' => $former->getFirstName(), 'lastName' => $former->getLastName(), 'email' => $former->getEmail(),
            'birthDate' => '1980-05-01', 'ahvNumber' => '756.1234.5678.97',
        ]);
        $member->setId((string) $admin->getId());
        $persons->save($member);

        $child = \Clubhuesli\Model\TeamMember::fromArray([
            'firstName' => $first, 'lastName' => $last,
            'birthDate' => (new \DateTimeImmutable('-10 years'))->format('Y-m-d'),
        ]);
        $child->setGuardians([$persons->find((string) $admin->getId())]);
        $persons->save($child);
    }

    /**
     * Stores a child with a guardian whose link waits for the confirmation.
     */
    #[Given('an unconfirmed guardian :guardianFirst :guardianLast of the child :first :last')]
    public function anUnconfirmedGuardian(string $guardianFirst, string $guardianLast, string $first, string $last): void
    {
        $persons  = new \Clubhuesli\Dao\PersonDao();
        $guardian = $persons->find($persons->save(\Clubhuesli\Model\NaturalPerson::fromArray([
            'firstName' => $guardianFirst, 'lastName' => $guardianLast, 'email' => 'nora@example.org',
        ])));
        $child = \Clubhuesli\Model\TeamMember::fromArray([
            'firstName' => $first, 'lastName' => $last,
            'birthDate' => (new \DateTimeImmutable('-10 years'))->format('Y-m-d'),
        ]);
        $child->setGuardians([$guardian]);
        $child->markGuardianUnconfirmed((string) $guardian->getId());
        $persons->save($child);
    }

    /**
     * Opens the edit form of a stored person by its address.
     *
     * @param string $name Display name of the person.
     */
    #[When('I open the form of the person :name')]
    public function iOpenTheFormOfThePerson(string $name): void
    {
        foreach ((new \Clubhuesli\Dao\PersonDao())->findAll() as $person) {
            if ($person->getDisplayName() === $name) {
                $this->getSession()->executeScript("window.location.hash = '#/persons/{$person->getId()}';");

                return;
            }
        }

        throw new RuntimeException("Person «{$name}» ist nicht erfasst");
    }

    /**
     * Assigns the last coach account to a team as coach.
     *
     * @param string $group  Team name.
     * @param string $season Season name.
     */
    #[Given('the coach is assigned to the team :group in the season :season')]
    public function theCoachIsAssignedToTheTeam(string $group, string $season): void
    {
        $seasonId = null;
        foreach ($this->api('GET', '/seasons')['seasons'] ?? [] as $row) {
            if ($row['name'] === $season) {
                $seasonId = $row['id'];
            }
        }
        $this->api('POST', '/memberships', [
            'groupId' => $this->groupId($group), 'personId' => $this->coachPersonId, 'seasonId' => $seasonId, 'role' => 'COACH',
        ]);
    }

    /**
     * Checks an entry of the navigation bar.
     *
     * @param string $text Label of the link.
     */
    #[Then('the navigation offers :text')]
    public function theNavigationOffers(string $text): void
    {
        if (!$this->navigationEntryVisible($text)) {
            throw new RuntimeException("Die Navigation bietet «{$text}» nicht an");
        }
    }

    /**
     * Checks that an entry of the navigation bar is missing.
     *
     * @param string $text Label of the link.
     */
    #[Then('the navigation does not offer :text')]
    public function theNavigationDoesNotOffer(string $text): void
    {
        if ($this->navigationEntryVisible($text)) {
            throw new RuntimeException("Die Navigation bietet «{$text}» unerwartet an");
        }
    }

    /** The user menu is only shown to a logged-in account; its entries are folded away. */
    #[Then('I should eventually be logged in')]
    public function iShouldBeLoggedIn(): void
    {
        if (!$this->getSession()->wait(5000, "document.getElementById('topbar-user')?.hidden === false")) {
            throw new RuntimeException('Nobody is logged in');
        }
    }

    /**
     * Tells whether a visible link with this label is in the navigation bar.
     *
     * @param string $text Label of the link.
     *
     * @return bool True when it is shown.
     */
    private function navigationEntryVisible(string $text): bool
    {
        $link = $this->getSession()->getPage()->find('xpath', "//nav[@id='topbar-nav']//a[normalize-space()='{$text}']");

        return $link !== null && $link->isVisible();
    }

    /**
     * Waits for a field with an id to carry a value.
     *
     * @param string $id    Id of the field.
     * @param string $value Expected value.
     */
    #[Then('the field :id should eventually contain :value')]
    public function theFieldShouldEventuallyContain(string $id, string $value): void
    {
        $js = sprintf(
            "(document.getElementById(%s) || {value: null}).value === %s",
            json_encode($id, JSON_THROW_ON_ERROR),
            json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)
        );
        if (!$this->getSession()->wait(5000, $js)) {
            throw new RuntimeException("Das Feld «{$id}» enthält nicht «{$value}»");
        }
    }
}
