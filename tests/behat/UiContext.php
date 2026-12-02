<?php

declare(strict_types=1);

namespace Clubhuesli\Behat;

use Behat\Behat\Hook\Scope\BeforeScenarioScope;
use Behat\Hook\BeforeScenario;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Behat\MinkExtension\Context\MinkContext;
use Clubhuesli\Config;
use Clubhuesli\Dao\Database;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Dao\UserDao;
use Clubhuesli\Http\ApiKernel;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\Role;
use Clubhuesli\Model\NaturalPerson;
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
        'membership', 'group_hierarchy', 'club_group', 'guardianship', 'team_member',
        'natural_person', 'legal_person', 'person_role', 'passkey', 'person', 'season',
    ];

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
     * Empties the test schema and creates the admin account.
     *
     * @param BeforeScenarioScope $scope Hook scope (unused).
     */
    #[BeforeScenario]
    public function resetDatabase(BeforeScenarioScope $scope): void
    {
        $name = (string) Config::get('db.name', '');
        if (!str_ends_with($name, '_behat')) {
            throw new RuntimeException("Refusing to reset database «{$name}»: its name must end in _behat");
        }

        $pdo = Database::connection();
        foreach (self::TABLES as $table) {
            $pdo->exec('DELETE FROM `' . $table . '`');
        }

        $person = new NaturalPerson();
        $person->setFirstName('Admin');
        $person->setLastName('Example');
        $person->setEmail('admin@example.org');
        $personId = (new PersonDao())->save($person);

        $userDao = new UserDao();
        $user    = $userDao->findPerson($personId);
        $user->setPassword('geheim1234');
        $user->setRoles([Role::ADMIN]);
        $userDao->save($user);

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
        $this->pressButton('Abmelden');
        $this->iShouldEventuallySee('Chilis-Konto');
    }

    /**
     * Opens the page «Mein Profil».
     */
    #[When('I open my profile')]
    public function iOpenMyProfile(): void
    {
        $this->visit('/#/profile');
        $this->iShouldEventuallySee('Passkeys');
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
            throw new RuntimeException("The text «{$text}» did not appear within 5 seconds");
        }
    }

    /**
     * Logs in through the login form.
     */
    #[Given('I am logged in as admin')]
    public function iAmLoggedInAsAdmin(): void
    {
        $this->iAmLoggedInWith('admin@example.org', 'geheim1234');
    }

    /**
     * Logs in through the login form (unique e-mail address).
     *
     * @param string $email    E-mail address.
     * @param string $password Password.
     */
    #[Given('I am logged in with :email and :password')]
    public function iAmLoggedInWith(string $email, string $password): void
    {
        $this->iAmOnTheLoginPage();
        $this->pressButton('E-Mail');
        $this->fillField('E-Mail', $email);
        $this->pressButton('Weiter');
        $this->iShouldEventuallySee('Passwort');
        $this->fillField('Passwort', $password);
        $this->pressButton('Anmelden');
        $this->iShouldEventuallySee('Abmelden');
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
            sprintf("//tr[.//a[normalize-space()='%s']]//button[normalize-space()='%s']", $member, $button)
        );
        if ($row === null) {
            throw new RuntimeException("Button «{$button}» in der Zeile von «{$member}» nicht gefunden");
        }
        $row->click();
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
}
