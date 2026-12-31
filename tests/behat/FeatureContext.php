<?php

declare(strict_types=1);

namespace Clubhuesli\Behat;

use Behat\Behat\Context\Context;
use Behat\Hook\BeforeSuite;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Behat\Testwork\Hook\Scope\BeforeSuiteScope;
use Clubhuesli\Http\ApiKernel;
use Clubhuesli\Http\Request;
use Clubhuesli\Http\Response;
use Clubhuesli\Http\Session;
use Clubhuesli\Model\Role;
use Clubhuesli\Auth\WebAuthn;
use Clubhuesli\Behat\Mysql\MysqlAccountTokenDao;
use Clubhuesli\Behat\Mysql\MysqlUserDao;
use Clubhuesli\Config;
use Clubhuesli\Dao\AccountTokenDao;
use Clubhuesli\Dao\Database;
use Clubhuesli\Dao\GroupDao;
use Clubhuesli\Dao\MembershipDao;
use Clubhuesli\Dao\ParticipationDao;
use Clubhuesli\Dao\PasskeyDao;
use Clubhuesli\Dao\PersonDao;
use Clubhuesli\Dao\SeasonDao;
use Clubhuesli\Dao\TeamEventDao;
use Clubhuesli\Dao\UserDao;
use Clubhuesli\Tests\Fake\AccountFixture;
use Clubhuesli\Tests\Fake\FakeAuthenticator;
use Clubhuesli\Tests\Fake\TokenFixture;
use Clubhuesli\Tests\Fake\InMemoryAccountTokenDao;
use Clubhuesli\Tests\Fake\InMemoryGroupDao;
use Clubhuesli\Tests\Fake\InMemoryMembershipDao;
use Clubhuesli\Tests\Fake\InMemoryPasskeyDao;
use Clubhuesli\Tests\Fake\InMemoryPersonDao;
use Clubhuesli\Tests\Fake\InMemorySeasonDao;
use Clubhuesli\Tests\Fake\InMemoryUserDao;
use DateTimeImmutable;
use PDO;
use RuntimeException;

/**
 * Steps of the acceptance criteria.
 *
 * The scenarios run against the JSON API. The suite parameter `backend` chooses the data access:
 * `mysql` (suite `default`) uses the real DAOs on the database of the section `db_behat` of
 * config/config.php, emptied before every scenario; `memory` (suite `memory`) uses DAOs that keep
 * their data in memory, so no database is needed.
 */
final class FeatureContext implements Context
{
    /** @var \Clubhuesli\Dao\JsOfferDao|null «Jugend+Sport» offers; null uses the database. */
    private ?\Clubhuesli\Dao\JsOfferDao $jsOfferDao = null;

    /** @var \Clubhuesli\Dao\JsAttendanceDao|null J+S details of events; null uses the database. */
    private ?\Clubhuesli\Dao\JsAttendanceDao $jsAttendanceDao = null;

    use AuditSteps;
    use CalendarSteps;
    use CashSteps;
    use SeasonChangeSteps;
    use DataCheckSteps;
    use GroupMailSteps;
    use ReminderSteps;

    /** @var \Clubhuesli\Dao\EventNotificationDao Log of the reminders. */
    private \Clubhuesli\Dao\EventNotificationDao $eventNotificationDao;

    use HelperSteps;
    use RegistrationSteps;
    use RecoverySteps;
    use RetentionSteps;

    /** @var \Clubhuesli\Dao\InvalidEmailDao Addresses marked as invalid. */
    private \Clubhuesli\Dao\InvalidEmailDao $invalidEmailDao;

    /** @var PersonDao Data access for persons. */
    private PersonDao $personDao;

    private TeamEventDao $eventDao;

    private ParticipationDao $participationDao;

    /** @var SeasonDao Data access for seasons. */
    private SeasonDao $seasonDao;

    /** @var GroupDao Data access for groups. */
    private GroupDao $groupDao;

    /** @var MembershipDao Data access for group memberships. */
    private MembershipDao $membershipDao;

    /** @var \Clubhuesli\Dao\PersonNotificationDao Queue of the mails to the office. */
    private \Clubhuesli\Dao\PersonNotificationDao $notificationDao;

    /** @var \Clubhuesli\Tests\Fake\RecordingMailTransport Mails that were "sent" in the scenario. */
    private \Clubhuesli\Tests\Fake\RecordingMailTransport $mails;

    /** @var string Id of the person whose retention a scenario checks. */
    private string $retentionPersonId = '';

    /** @var \Clubhuesli\Dao\AuditLogDao Audit log of the scenario. */
    private \Clubhuesli\Dao\AuditLogDao $auditLogDao;

    /** @var \Clubhuesli\Dao\AuthChallengeDao Challenges of the passkeys. */
    private \Clubhuesli\Dao\AuthChallengeDao $authChallengeDao;

    /** @var \Clubhuesli\Dao\RefreshTokenDao Refresh tokens. */
    private \Clubhuesli\Dao\RefreshTokenDao $refreshTokenDao;

    /** @var \Clubhuesli\Dao\CalendarFeedDao Calendar links of the scenario. */
    private \Clubhuesli\Dao\CalendarFeedDao $calendarFeedDao;

    /** @var PasskeyDao Passkeys of the scenario. */
    private PasskeyDao $passkeyDao;

    /** @var AccountTokenDao&TokenFixture Invitation tokens of the scenario. */
    private AccountTokenDao&TokenFixture $tokenDao;

    /** @var \Clubhuesli\Dao\RegistrationDao Self-registrations of helpers. */
    private \Clubhuesli\Dao\RegistrationDao $registrationDao;

    /** @var \Clubhuesli\Dao\RecoveryRequestDao Counter of the requests of «Zugang vergessen» and of the registration. */
    private \Clubhuesli\Dao\RecoveryRequestDao $recoveryRequestDao;

    /** @var FakeAuthenticator The device of the person in the scenario. */
    private FakeAuthenticator $device;

    /** @var Session|null Second session of the logged-in account (to see that a password change ends it). */
    private ?Session $otherSession = null;

    /** @var UserDao&AccountFixture Accounts of the scenario. */
    private UserDao&AccountFixture $userDao;

    /** @var string `mysql` or `memory`. */
    private string $backend;

    /** @var PDO|null Connection to the test database (backend mysql). */
    private static ?PDO $pdo = null;

    /** @var ApiKernel The API under test. */
    private ApiKernel $kernel;

    /** @var Response|null Response of the last request. */
    private ?Response $response = null;

    /**
     * Starts every scenario with an empty data set and nobody logged in.
     */
    public function __construct(string $backend = 'mysql')
    {
        $this->backend = $backend;
        $this->theTestEnvironmentIsSetUp();
    }

    /**
     * Recreates the test database once per run, before the first scenario of the suite `default`:
     * every table is dropped (also unknown ones) and created again from database/schema_behat.sql, so the schema is
     * always the current one and no data of an earlier run is left. The scenarios then start from
     * empty tables (see {@see self::emptyTestDatabase()}).
     *
     * @param BeforeSuiteScope $scope The suite that starts.
     *
     * @throws RuntimeException When the schema file cannot be read.
     */
    #[BeforeSuite]
    public static function recreateTestDatabase(BeforeSuiteScope $scope): void
    {
        if ($scope->getSuite()->getName() !== 'default') {
            return;
        }
        $file = dirname(__DIR__, 2) . '/database/schema_behat.sql';
        $sql  = file_get_contents($file);
        if ($sql === false) {
            throw new RuntimeException("{$file} kann nicht gelesen werden");
        }
        /** @var array{name?: string} $db */
        $db   = Config::get('db_behat', []);
        $name = $db['name'] ?? 'clubhuesli_behat';

        $pdo = self::testDatabase();
        // Drop everything that is there, also tables the schema file does not know (any more).
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
            $pdo->exec('DROP TABLE `' . $table . '`');
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        $pdo->exec(str_replace('USE clubhuesli_behat;', 'USE `' . $name . '`;', $sql));
        $pdo->exec('USE `' . $name . '`');
    }

    /**
     * Opens the connection to the test database once.
     *
     * @return PDO The connection (native prepared statements, like in production).
     */
    private static function testDatabase(): PDO
    {
        if (self::$pdo === null) {
            /** @var array{host?: string, port?: int|string, name?: string, user?: string, pass?: string} $db */
            $db  = Config::get('db_behat', []);
            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                $db['host'] ?? '127.0.0.1',
                (string) ($db['port'] ?? 3306),
                $db['name'] ?? 'clubhuesli_behat'
            );
            self::$pdo = new PDO($dsn, $db['user'] ?? '', $db['pass'] ?? '', [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        }

        return self::$pdo;
    }

    /**
     * Empties every table of the test database (foreign keys are not checked meanwhile).
     *
     * @param PDO $pdo The connection.
     */
    private static function emptyTestDatabase(PDO $pdo): void
    {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
            $pdo->exec('DELETE FROM `' . $table . '`');
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    /**
     * Creates an account DAO of the backend; it starts with one account (default: an admin).
     *
     * @param string                $email     Login e-mail address.
     * @param string                $password  Clear-text password.
     * @param Role|array<int, Role> $role      Role or roles.
     * @param string                $firstName First name.
     * @param string                $lastName  Last name.
     *
     * @return UserDao&AccountFixture The DAO.
     */
    private function newUserDao(
        string $email = 'admin@example.org',
        string $password = 'geheimes-pw-1234',
        Role|array $role = Role::ADMIN,
        string $firstName = 'Admin',
        string $lastName = 'Example',
    ): UserDao&AccountFixture {
        if ($this->backend === 'mysql') {
            return new MysqlUserDao(self::testDatabase(), $this->personDao, $email, $password, $role, $firstName, $lastName);
        }

        $userDao = new InMemoryUserDao($email, $password, $role, $firstName, $lastName);
        if (isset($this->userDao) && $this->userDao instanceof InMemoryUserDao) {
            $userDao->takeOver($this->userDao);
        }

        return $userDao;
    }

    /**
     * Resets the API and the data.
     */
    #[Given('the test environment is set up')]
    #[Given('/^die Testumgebung ist aufgesetzt$/')]
    public function theTestEnvironmentIsSetUp(): void
    {
        $this->device        = new FakeAuthenticator();
        $this->mails         = new \Clubhuesli\Tests\Fake\RecordingMailTransport();
        $this->otherSession  = null;
        if ($this->backend === 'mysql') {
            $pdo = self::testDatabase();
            self::emptyTestDatabase($pdo);
            Database::setConnection($pdo);
            $this->personDao        = new PersonDao($pdo);
            $this->invalidEmailDao  = new \Clubhuesli\Dao\InvalidEmailDao($pdo);
            $this->dataCheckDao     = new \Clubhuesli\Dao\DataCheckDao($pdo);
            $this->passkeyDao       = new PasskeyDao($pdo);
            $this->calendarFeedDao  = new \Clubhuesli\Dao\CalendarFeedDao($pdo);
            $this->auditLogDao      = new \Clubhuesli\Dao\AuditLogDao($pdo);
            $this->authChallengeDao = new \Clubhuesli\Dao\AuthChallengeDao($pdo);
            $this->refreshTokenDao  = new \Clubhuesli\Dao\RefreshTokenDao($pdo);
            $this->notificationDao  = new \Clubhuesli\Dao\PersonNotificationDao($pdo);
            $this->tokenDao         = new MysqlAccountTokenDao($pdo);
            $this->registrationDao  = new \Clubhuesli\Dao\RegistrationDao($pdo);
            $this->recoveryRequestDao = new \Clubhuesli\Dao\RecoveryRequestDao($pdo);
            $this->seasonDao        = new SeasonDao($pdo);
            $this->groupDao         = new GroupDao($pdo);
            $this->membershipDao    = new MembershipDao($pdo);
            $this->eventDao         = new TeamEventDao($pdo);
            $this->eventNotificationDao = new \Clubhuesli\Dao\EventNotificationDao($pdo);
            $this->participationDao = new ParticipationDao($pdo);
            $this->resetHelperData($pdo);
            $this->cashDao          = new \Clubhuesli\Dao\CashDao($pdo);
        } else {
            $this->personDao        = new InMemoryPersonDao();
            $this->invalidEmailDao  = new \Clubhuesli\Tests\Fake\InMemoryInvalidEmailDao($this->personDao);
            $this->dataCheckDao     = new \Clubhuesli\Tests\Fake\InMemoryDataCheckDao();
            $this->passkeyDao       = new InMemoryPasskeyDao();
            $this->calendarFeedDao  = new \Clubhuesli\Tests\Fake\InMemoryCalendarFeedDao();
            $this->auditLogDao      = new \Clubhuesli\Tests\Fake\InMemoryAuditLogDao();
            $this->authChallengeDao = new \Clubhuesli\Tests\Fake\InMemoryAuthChallengeDao();
            $this->refreshTokenDao  = new \Clubhuesli\Tests\Fake\InMemoryRefreshTokenDao();
            $this->notificationDao  = new \Clubhuesli\Tests\Fake\InMemoryPersonNotificationDao();
            $this->tokenDao         = new InMemoryAccountTokenDao();
            $this->registrationDao  = new \Clubhuesli\Tests\Fake\InMemoryRegistrationDao();
            $this->recoveryRequestDao = new \Clubhuesli\Tests\Fake\InMemoryRecoveryRequestDao();
            $this->seasonDao        = new InMemorySeasonDao();
            $this->groupDao         = new InMemoryGroupDao();
            $this->membershipDao    = new InMemoryMembershipDao();
            $this->eventDao         = new \Clubhuesli\Tests\Fake\InMemoryTeamEventDao();
            $this->eventNotificationDao = new \Clubhuesli\Tests\Fake\InMemoryEventNotificationDao();
            $this->participationDao = new \Clubhuesli\Tests\Fake\InMemoryParticipationDao();
            $this->resetHelperData(null);
            $this->cashDao          = new \Clubhuesli\Tests\Fake\InMemoryCashDao();
            $this->jsOfferDao       = new \Clubhuesli\Tests\Fake\InMemoryJsOfferDao();
            $this->jsAttendanceDao  = new \Clubhuesli\Tests\Fake\InMemoryJsAttendanceDao();
        }
        unset($this->userDao); // a new scenario starts without accounts
        $userDao             = $this->newUserDao();
        $this->userDao       = $userDao;
        $this->kernel        = $this->buildKernel($userDao, new Session($userDao));
        $this->response      = null;
    }

    /**
     * Logs an account of the given role in.
     *
     * @param string $role German label of the role.
     */
    #[Given('/^ich bin mit der Rolle (Admin|Geschäftsstelle|Coach|Helferkoordinatorin|Finanzen|Kommunikation) angemeldet$/')]
    public function iAmLoggedInAs(string $role): void
    {
        $userDao = $this->newUserDao(
            'user@example.org',
            'geheimes-pw-1234',
            self::roleOf($role)
        );
        $session = new Session($userDao);
        $session->login($userDao->getUser());

        $this->userDao = $userDao;
        $this->kernel  = $this->buildKernel($userDao, $session);
    }

    /**
     * Makes sure nobody is logged in.
     */
    #[Given('/^ich bin nicht angemeldet$/')]
    public function iAmNotLoggedIn(): void
    {
        $userDao       = $this->newUserDao();
        $this->userDao = $userDao;
        $this->kernel  = $this->buildKernel($userDao, new Session($userDao));
    }

    /**
     * Logs in through the API.
     *
     * @param string $email    Login e-mail address.
     * @param string $password Password.
     */
    #[When('/^ich mich mit "([^"]*)" und "([^"]*)" anmelde$/')]
    public function iLogIn(string $email, string $password): void
    {
        [$firstName, $lastName] = $this->nameOfAccount($email);
        $this->response = $this->kernel->handle(Request::create('POST', '/auth/login', [
            'email' => $email, 'password' => $password, 'firstName' => $firstName, 'lastName' => $lastName,
        ]));
    }

    /**
     * Logs in with e-mail address and password only, without a name.
     *
     * @param string $email    Login e-mail address.
     * @param string $password Password.
     */
    #[When('/^ich mich ohne Namen mit "([^"]*)" und "([^"]*)" anmelde$/')]
    public function iLogInWithoutAName(string $email, string $password): void
    {
        $this->response = $this->kernel->handle(
            Request::create('POST', '/auth/login', ['email' => $email, 'password' => $password])
        );
    }

    // ---------------------------------------------------------------------
    // Licence and mails to the office (Geschaeftsstelle_ueber_neue_Person_informieren)
    // ---------------------------------------------------------------------

    /**
     * Adds an employee of the office (an account with the role Geschäftsstelle).
     *
     * @param string $name  Display name.
     * @param string $email E-mail address.
     */
    #[Given('/^die Geschäftsstelle hat die Mitarbeiterin "([^"]*)" mit der E-Mail-Adresse "([^"]*)"$/')]
    public function theOfficeHasAnEmployee(string $name, string $email): void
    {
        $parts = explode(' ', $name, 2);
        $this->userDao->add($email, 'geheimes-pw-1234', Role::OFFICE, $parts[0], $parts[1] ?? 'Muster');
    }

    /**
     * Treats the mails queued so far (e.g. for persons the scenario set up) as sent.
     */
    #[Given('/^alle bisherigen Benachrichtigungen sind erledigt$/')]
    public function allNotificationsSoFarAreDone(): void
    {
        foreach ($this->notificationDao->findPending(\Clubhuesli\Dao\PersonNotificationDao::KIND_PERSON_CREATED) as $notification) {
            $this->notificationDao->markSent($notification['id']);
        }
    }

    /**
     * Makes the mail server fail or work again.
     *
     * @param string $state «nicht erreichbar» or «erreichbar».
     */
    #[Given('/^der Mailserver ist (nicht erreichbar|erreichbar)$/')]
    public function theMailServerIs(string $state): void
    {
        $this->mails->failing = $state === 'nicht erreichbar';
    }

    /**
     * Runs the job that sends the queued mails.
     */
    #[When('/^die Benachrichtigungen versendet werden$/')]
    public function theNotificationsAreSent(): void
    {
        $notifier = new \Clubhuesli\Service\OfficeNotifier(
            $this->notificationDao,
            $this->personDao,
            $this->userDao,
            new \Clubhuesli\Service\MembershipReader($this->groupDao, $this->seasonDao, $this->membershipDao, $this->personDao),
            $this->mails
        );
        $notifier->run();
    }

    /**
     * Checks how many mails were sent in total.
     *
     * @param int $count Expected number.
     */
    #[Then('/^wurden (\d+) Mails? verschickt$/')]
    public function mailsWereSent(int $count): void
    {
        if (count($this->mails->sent) !== $count) {
            throw new RuntimeException(sprintf('Erwartet %d Mails, verschickt %d', $count, count($this->mails->sent)));
        }
    }

    /**
     * Checks that a mail to an address contains a text.
     *
     * @param string $address Recipient.
     * @param string $text    Text that must be in the mail.
     */
    #[Then('/^enthält die Mail an "([^"]*)" den Text "([^"]*)"$/')]
    public function theMailContains(string $address, string $text): void
    {
        $body = $this->mailTo($address);
        if (!str_contains($body, $text)) {
            throw new RuntimeException("Die Mail an {$address} enthält «{$text}» nicht:\n{$body}");
        }
    }

    /**
     * Checks that a mail to an address does not contain a text.
     *
     * @param string $address Recipient.
     * @param string $text    Text that must not be in the mail.
     */
    #[Then('/^enthält die Mail an "([^"]*)" den Text "([^"]*)" nicht$/')]
    public function theMailDoesNotContain(string $address, string $text): void
    {
        if (str_contains($this->mailTo($address), $text)) {
            throw new RuntimeException("Die Mail an {$address} enthält «{$text}»");
        }
    }

    /**
     * Returns subject and body of the first mail to an address.
     *
     * @param string $address Recipient.
     *
     * @return string Subject and body.
     */
    private function mailTo(string $address): string
    {
        foreach ($this->mails->sent as $mail) {
            if ($mail['to'] === $address) {
                return $mail['subject'] . "\n" . $mail['body'];
            }
        }

        throw new RuntimeException("An {$address} wurde keine Mail verschickt");
    }

    /**
     * Checks the licence of a player in the stored record.
     *
     * @param string $name    Display name.
     * @param string $license Expected value of `licenseType` (empty = nicht angegeben).
     */
    #[Then('/^hat "([^"]*)" die Lizenz "([^"]*)"$/')]
    public function thePlayerHasTheLicense(string $name, string $license): void
    {
        $person = $this->personDao->find($this->idOf($name));
        $actual = $person instanceof \Clubhuesli\Model\TeamMember ? (string) $person->getLicense()?->value : '';
        if ($actual !== $license) {
            throw new RuntimeException("Lizenz von «{$name}»: erwartet «{$license}», erhalten «{$actual}»");
        }
    }

    /**
     * Opens the view «Offene Lizenzen» (or the list of the applied ones).
     *
     * @param string $which «Offene» or «Beantragte».
     */
    #[When('/^ich die (Offenen|Beantragten) Lizenzen abrufe$/')]
    public function iLoadTheLicenses(string $which): void
    {
        $this->response = $this->kernel->handle(
            Request::create('GET', '/licenses', [], ['open' => $which === 'Offenen' ? '1' : '0'])
        );
    }

    /**
     * Checks the names in the view of the licences.
     *
     * @param string $names Comma separated display names; empty for none.
     */
    #[Then('/^zeigen die Lizenzen genau: "([^"]*)"$/')]
    public function theLicensesShowExactly(string $names): void
    {
        $actual   = array_map(static fn (array $row): string => (string) $row['displayName'], $this->responseData()['licenses'] ?? []);
        $expected = $names === '' ? [] : array_map('trim', explode(',', $names));
        sort($actual);
        sort($expected);
        if ($actual !== $expected) {
            throw new RuntimeException('Lizenzen: erwartet [' . implode(', ', $expected) . '], erhalten [' . implode(', ', $actual) . ']');
        }
    }

    /**
     * Checks a column of a row in the view of the licences.
     *
     * @param string $name  Display name.
     * @param string $field Key of the row.
     * @param string $value Expected value.
     */
    #[Then('/^zeigt die Lizenzansicht bei "([^"]*)" das Feld "([^"]*)" als "([^"]*)"$/')]
    public function theLicenseViewShows(string $name, string $field, string $value): void
    {
        foreach ($this->responseData()['licenses'] ?? [] as $row) {
            if ($row['displayName'] === $name) {
                $actual = is_array($row[$field] ?? null) ? implode(', ', $row[$field]) : (string) ($row[$field] ?? '');
                if ($actual !== $value) {
                    throw new RuntimeException("{$field} von «{$name}»: erwartet «{$value}», erhalten «{$actual}»");
                }

                return;
            }
        }

        throw new RuntimeException("«{$name}» steht nicht in der Lizenzansicht");
    }

    /**
     * Marks the application for a licence as done.
     *
     * @param string $name Display name.
     */
    #[When('/^ich die Lizenz von "([^"]*)" als beantragt markiere$/')]
    public function iMarkTheLicenseAsApplied(string $name): void
    {
        $this->response = $this->kernel->handle(Request::create('POST', '/persons/' . $this->idOf($name) . '/license/applied'));
    }

    /**
     * Records that the licence of a player has been granted.
     *
     * @param string $name Display name.
     */
    #[When('/^ich die Lizenz von "([^"]*)" als erteilt markiere$/')]
    public function iMarkTheLicenseAsGranted(string $name): void
    {
        $this->response = $this->kernel->handle(Request::create('POST', '/persons/' . $this->idOf($name) . '/license/granted'));
    }

    /**
     * Logs in several times in a row (for the lock after failed attempts); the last response counts.
     *
     * @param string $times    Number of attempts.
     * @param string $email    Login e-mail address.
     * @param string $password Password.
     */
    #[When('/^ich mich (\d+)-mal mit "([^"]*)" und "([^"]*)" anmelde$/')]
    public function iLogInSeveralTimes(string $times, string $email, string $password): void
    {
        for ($i = 0; $i < (int) $times; $i++) {
            $this->iLogIn($email, $password);
        }
    }

    /**
     * Ends the lock of an account: the waiting time is over.
     *
     * @param string $email E-mail address of the only account.
     */
    #[Given('/^die Wartezeit der Sperre von "([^"]*)" ist abgelaufen$/')]
    public function theLockOfTheAccountHasExpired(string $email): void
    {
        $user = $this->userDao->findByEmail($email)[0];
        $user->restoreLoginState($user->getFailedAttempts(), time() - 1, $user->getLockoutLevel(), $user->getPrivilegedSince());
        $this->userDao->save($user);
    }

    /**
     * Checks the length of the current lock of an account.
     *
     * @param string $email   E-mail address of the only account.
     * @param string $minutes Expected waiting time in minutes.
     */
    #[Then('/^ist die Passwort-Anmeldung von "([^"]*)" für (\d+) Minuten gesperrt$/')]
    public function thePasswordLoginIsLockedFor(string $email, string $minutes): void
    {
        $lockedUntil = $this->userDao->findByEmail($email)[0]->getLockedUntil();
        $remaining   = $lockedUntil === null ? 0 : $lockedUntil - time();
        if (abs($remaining - (int) $minutes * 60) > 5) {
            throw new RuntimeException("Erwartet {$minutes} Minuten Sperre, übrig {$remaining} Sekunden");
        }
    }

    /**
     * Checks that a message contains a text.
     *
     * @param string $text Text the message must contain.
     */
    #[Then('/^sehe ich eine Meldung, die "([^"]*)" enthält$/')]
    public function iSeeAMessageContaining(string $text): void
    {
        $actual = (string) ($this->responseData()['error'] ?? '');
        if (!str_contains($actual, $text)) {
            throw new RuntimeException("Die Meldung «{$actual}» enthält «{$text}» nicht");
        }
    }

    /**
     * Gives an account a passkey (without a ceremony).
     *
     * @param string $email E-mail address of the only account.
     */
    #[Given('/^das Konto "([^"]*)" hat einen Passkey$/')]
    public function theAccountHasAPasskey(string $email): void
    {
        $this->passkeyDao->add((string) $this->userDao->findByEmail($email)[0]->getId(), random_bytes(32), 'pem', 0, null);
    }

    /**
     * Resets the access of a person and remembers the new invitation link.
     *
     * @param string $name Display name of the person.
     */
    #[When('/^ich den Zugang von "([^"]*)" zurücksetze$/')]
    public function iResetTheAccess(string $name): void
    {
        $this->response = $this->kernel->handle(Request::create('POST', '/persons/' . $this->idOf($name) . '/access/reset'));
        if ($this->response->getStatus() < 300) {
            $this->rememberInvitation($name);
        }
    }

    /**
     * Checks how many passkeys a person has.
     *
     * @param string $name  Display name of the person.
     * @param int    $count Expected number.
     */
    #[Then('/^hat "([^"]*)" (\d+) Passkeys?$/')]
    public function thePersonHasPasskeys(string $name, int $count): void
    {
        $actual = count($this->passkeyDao->findByPerson($this->idOf($name)));
        if ($actual !== $count) {
            throw new RuntimeException("«{$name}» hat {$actual} Passkeys, erwartet {$count}");
        }
    }

    /**
     * Checks the request in the profile to set up a passkey.
     *
     * @param string|null $days Days until the end of the period; null when no passkey is demanded.
     */
    #[Then('/^verlangt das Profil einen Passkey bis in (\d+) Tagen$/')]
    public function theProfileDemandsAPasskey(string $days): void
    {
        $until = $this->responseData()['profile']['passkeyRequiredUntil'] ?? null;
        if (!is_string($until)) {
            throw new RuntimeException('Das Profil verlangt keinen Passkey');
        }
        $actual = (strtotime($until) - time()) / 86400;
        if (abs($actual - (int) $days) > 0.5) {
            throw new RuntimeException(sprintf('Frist in %.1f Tagen, erwartet %d', $actual, (int) $days));
        }
    }

    /**
     * Checks that the profile demands no passkey.
     */
    #[Then('/^verlangt das Profil keinen Passkey$/')]
    public function theProfileDemandsNoPasskey(): void
    {
        if (($this->responseData()['profile']['passkeyRequiredUntil'] ?? null) !== null) {
            throw new RuntimeException('Das Profil verlangt einen Passkey');
        }
    }

    /**
     * Sets how long an account has had the role admin or office.
     *
     * @param string $email E-mail address of the only account.
     * @param string $days  Days since the role was assigned.
     */
    #[Given('/^die Rolle des Kontos "([^"]*)" wurde vor (\d+) Tagen zugewiesen$/')]
    public function theRoleWasAssignedDaysAgo(string $email, string $days): void
    {
        $user = $this->userDao->findByEmail($email)[0];
        $user->restoreLoginState($user->getFailedAttempts(), $user->getLockedUntil(), $user->getLockoutLevel(), time() - (int) $days * 86400);
        $this->userDao->save($user);
    }

    /**
     * Returns the name of the only account with an e-mail address: the login always asks for the name, and the
     * steps that name only the address fill it in here. Unknown or shared addresses give no name.
     *
     * @param string $email E-mail address.
     *
     * @return array{0: string, 1: string} First and last name, or two empty strings.
     */
    private function nameOfAccount(string $email): array
    {
        $accounts = $this->userDao->findByEmail($email);

        return count($accounts) === 1 ? [(string) $accounts[0]->getFirstName(), (string) $accounts[0]->getLastName()] : ['', ''];
    }

    /**
     * Checks that the login succeeded and reports the role.
     *
     * @param string $role German label of the expected role.
     */
    #[Then('/^bin ich mit der Rolle (Admin|Geschäftsstelle|Coach|Helferkoordinatorin|Finanzen) angemeldet$/')]
    public function iAmLoggedInWithRole(string $role): void
    {
        if ($this->response()->getStatus() !== 200) {
            throw new RuntimeException('Die Anmeldung ist fehlgeschlagen');
        }
        $actual = (string) ($this->responseData()['user']['roleLabel'] ?? '');
        if ($actual !== $role) {
            throw new RuntimeException("Erwartete Rolle «{$role}», erhalten «{$actual}»");
        }
    }

    /**
     * Creates accounts of persons who share an e-mail address (a family).
     *
     * @param string    $email Shared e-mail address.
     * @param TableNode $table Persons (firstName, lastName, password).
     */
    #[Given('/^die Personen teilen sich die E-Mail-Adresse "([^"]*)" und haben ein Konto:$/')]
    public function thePersonsShareAnEmailAddress(string $email, TableNode $table): void
    {
        foreach ($table->getHash() as $row) {
            $this->userDao->add($email, $row['password'], Role::OFFICE, $row['firstName'], $row['lastName']);
        }
    }

    /**
     * Step 1 of the login: asks for the next step.
     *
     * @param string $email E-mail address.
     */
    #[When('/^ich im ersten Schritt die E-Mail-Adresse "([^"]*)" eingebe$/')]
    public function iEnterTheEmailAddress(string $email): void
    {
        $this->response = $this->kernel->handle(Request::create('POST', '/auth/identify', ['email' => $email]));
    }

    /**
     * Checks the next step of the login.
     *
     * @param string $step «Name» or «Passwort».
     */
    #[Then('/^werde ich nach dem (Namen|Passwort) gefragt$/')]
    public function iAmAskedFor(string $step): void
    {
        $expected = $step === 'Namen' ? 'name' : 'password';
        $actual   = $this->responseData()['next'] ?? null;
        if ($actual !== $expected) {
            throw new RuntimeException("Nächster Schritt: erwartet «{$expected}», erhalten «{$actual}»");
        }
    }

    /**
     * Logs in with e-mail address, name and password (shared address).
     *
     * @param string $email     E-mail address.
     * @param string $firstName First name.
     * @param string $lastName  Last name.
     * @param string $password  Password.
     */
    #[When('/^ich mich mit "([^"]*)", dem Namen "([^"]*)" "([^"]*)" und "([^"]*)" anmelde$/')]
    public function iLogInWithTheName(string $email, string $firstName, string $lastName, string $password): void
    {
        $this->response = $this->kernel->handle(Request::create('POST', '/auth/login', [
            'email' => $email, 'firstName' => $firstName, 'lastName' => $lastName, 'password' => $password,
        ]));
    }

    /**
     * Checks the name of the logged-in account.
     *
     * @param string $name Expected display name.
     */
    #[Then('/^bin ich als "([^"]*)" angemeldet$/')]
    public function iAmLoggedInAsName(string $name): void
    {
        if ($this->response()->getStatus() !== 200) {
            throw new RuntimeException(
                'Die Anmeldung ist fehlgeschlagen: ' . json_encode($this->responseData(), JSON_UNESCAPED_UNICODE)
            );
        }
        $actual = (string) ($this->responseData()['user']['displayName'] ?? '');
        if ($actual !== $name) {
            throw new RuntimeException("Erwartet angemeldet als «{$name}», erhalten «{$actual}»");
        }
    }

    /**
     * Loads the account of a person.
     *
     * @param string $name Display name of the person.
     */
    #[When('/^ich die Rolle von "([^"]*)" abrufe$/')]
    public function iLoadTheRoleOf(string $name): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/persons/' . $this->idOf($name) . '/account'));
    }

    /**
     * Assigns one or two roles, optionally with a password.
     *
     * @param string      $name     Display name of the person.
     * @param string      $first    German label of the first role.
     * @param string|null $second  German label of the second role, if any.
     * @param string|null $password Password, if any.
     */
    #[When('/^ich "(?P<name>[^"]*)" die Rollen? (?P<first>Admin|Geschäftsstelle|Coach|Helferkoordinatorin|Finanzen)(?: und (?P<second>Admin|Geschäftsstelle|Coach|Helferkoordinatorin|Finanzen))? gebe(?: mit dem Passwort "(?P<password>[^"]*)")?$/')]
    public function iAssignTheRoles(string $name, string $first, ?string $second = null, ?string $password = null): void
    {
        $labels = array_filter([$first, $second]);
        // Without a password the field is left out: the Geschäftsstelle may send the roles only.
        $body = ['roles' => array_map(static fn (string $label): string => self::roleOf($label)->value, $labels)];
        if ($password !== null && $password !== '') {
            $body['password'] = $password;
        }
        $this->response = $this->kernel->handle(Request::create('PUT', '/persons/' . $this->idOf($name) . '/account', $body));
    }

    /**
     * Removes one role and keeps the others.
     *
     * @param string $name Display name of the person.
     * @param string $role German label of the role to remove.
     */
    #[When('/^ich "([^"]*)" die Rolle (Admin|Geschäftsstelle|Coach|Helferkoordinatorin|Finanzen) entziehe$/')]
    public function iRemoveTheRole(string $name, string $role): void
    {
        $current = $this->kernel->handle(Request::create('GET', '/persons/' . $this->idOf($name) . '/account'))->getData();
        $remove  = self::roleOf($role)->value;
        $this->response = $this->kernel->handle(Request::create('PUT', '/persons/' . $this->idOf($name) . '/account', [
            'roles' => array_values(array_diff($current['account']['roles'] ?? [], [$remove])),
        ]));
    }

    /**
     * Changes the active flag of an account.
     *
     * @param string $name  Display name of the person.
     * @param string $state «aktiv» or «inaktiv».
     */
    #[When('/^ich das Konto von "([^"]*)" auf (aktiv|inaktiv) setze$/')]
    public function iSetTheAccountState(string $name, string $state): void
    {
        $current        = $this->kernel->handle(Request::create('GET', '/persons/' . $this->idOf($name) . '/account'))->getData();
        $this->response = $this->kernel->handle(Request::create('PUT', '/persons/' . $this->idOf($name) . '/account', [
            'roles'  => $current['account']['roles'] ?? [],
            'active' => $state === 'aktiv',
        ]));
    }

    /**
     * Checks the roles of a person.
     *
     * @param string $name  Display name of the person.
     * @param string $roles «keine», one label or labels joined with « und ».
     */
    #[Then('/^hat "([^"]*)" die Rollen? (keine|(?:Admin|Geschäftsstelle|Coach|Helferkoordinatorin|Finanzen)(?: und (?:Admin|Geschäftsstelle|Coach|Helferkoordinatorin|Finanzen))?)$/')]
    public function thePersonHasTheRoles(string $name, string $roles): void
    {
        $data     = $this->kernel->handle(Request::create('GET', '/persons/' . $this->idOf($name) . '/account'))->getData();
        $actual   = $data['account']['roleLabels'] ?? [];
        $expected = $roles === 'keine' ? [] : explode(' und ', $roles);
        sort($actual);
        sort($expected);
        if ($actual !== $expected) {
            throw new RuntimeException(sprintf(
                'Rollen von «%s»: erwartet «%s», erhalten «%s»',
                $name,
                implode(' und ', $expected) ?: 'keine',
                implode(' und ', $actual) ?: 'keine'
            ));
        }
    }

    /**
     * Tries a password login of an account in a new session.
     *
     * @param string $name     Display name (for the message).
     * @param string $email    E-mail address.
     * @param string $password Password.
     */
    #[Then('/^kann sich "([^"]*)" mit "([^"]*)" und "([^"]*)" anmelden$/')]
    public function thePersonCanLogIn(string $name, string $email, string $password): void
    {
        $firstName = explode(' ', $name, 2)[0];
        $lastName  = explode(' ', $name, 2)[1] ?? '';
        if ($name === '') {
            [$firstName, $lastName] = $this->nameOfAccount($email);
        }
        $kernel    = $this->buildKernel($this->userDao, new Session($this->userDao));
        $response  = $kernel->handle(Request::create('POST', '/auth/login', [
            'email' => $email, 'password' => $password, 'firstName' => $firstName, 'lastName' => $lastName,
        ]));
        if ($response->getStatus() !== 200) {
            throw new RuntimeException("«{$name}» kann sich nicht anmelden: " . json_encode($response->getData(), JSON_UNESCAPED_UNICODE));
        }
    }

    /**
     * Checks that a login is refused.
     *
     * @param string $name     Display name (for the message).
     * @param string $email    E-mail address.
     * @param string $password Password.
     */
    #[Then('/^kann sich "([^"]*)" mit "([^"]*)" und "([^"]*)" nicht anmelden$/')]
    public function thePersonCannotLogIn(string $name, string $email, string $password): void
    {
        try {
            $this->thePersonCanLogIn($name, $email, $password);
        } catch (RuntimeException) {
            return;
        }

        throw new RuntimeException("«{$name}» kann sich unerwartet anmelden");
    }

    // ---------------------------------------------------------------------
    // Own profile (Eigenes_Profil_bearbeiten)
    // ---------------------------------------------------------------------

    /**
     * Opens the own profile.
     */
    #[When('/^ich mein Profil öffne$/')]
    public function iOpenMyProfile(): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/me/profile'));
    }

    /**
     * Checks a value of the profile.
     *
     * @param string $field Field of the profile.
     * @param string $value Expected value.
     */
    #[Then('/^zeigt das Profil als (Name|E-Mail-Adresse|Rollen) "([^"]*)"$/')]
    public function theProfileShows(string $field, string $value): void
    {
        $profile = $this->responseData()['profile'] ?? [];
        $actual  = match ($field) {
            'Name'           => (string) ($profile['displayName'] ?? ''),
            'E-Mail-Adresse' => (string) ($profile['email'] ?? ''),
            default          => implode(', ', $profile['roleLabels'] ?? []),
        };
        if ($actual !== $value) {
            throw new RuntimeException("Profil, {$field}: erwartet «{$value}», erhalten «{$actual}»");
        }
    }

    /**
     * Changes the own e-mail address.
     *
     * @param string $email    New address.
     * @param string $password Current password.
     */
    #[When('/^ich meine E-Mail-Adresse auf "([^"]*)" ändere und mit dem Passwort "([^"]*)" bestätige$/')]
    public function iChangeMyEmail(string $email, string $password): void
    {
        $this->response = $this->kernel->handle(Request::create('PUT', '/me/email', ['email' => $email, 'currentPassword' => $password]));
    }

    /**
     * Changes the own password.
     *
     * @param string      $current Current password.
     * @param string      $new     New password.
     * @param string|null $repeat  Repetition; the new password when not given.
     */
    #[When('/^ich mein Passwort von "(?P<current>[^"]*)" auf "(?P<new>[^"]*)"(?: mit der Wiederholung "(?P<repeat>[^"]*)")? ändere$/')]
    public function iChangeMyPassword(string $current, string $new, ?string $repeat = null): void
    {
        $this->response = $this->kernel->handle(Request::create('PUT', '/me/password', [
            'currentPassword' => $current, 'newPassword' => $new, 'newPasswordRepeat' => $repeat ?? $new,
        ]));
    }

    /**
     * Logs in with the account in a new, separate session.
     *
     * @param string $email    E-mail address.
     * @param string $password Password.
     */
    #[Then('/^kann ich mich mit "([^"]*)" und "([^"]*)" anmelden$/')]
    public function iCanLogInWith(string $email, string $password): void
    {
        $this->thePersonCanLogIn('', $email, $password);
    }

    /**
     * Checks that a login is refused.
     *
     * @param string $email    E-mail address.
     * @param string $password Password.
     */
    #[Then('/^kann ich mich mit "([^"]*)" und "([^"]*)" nicht anmelden$/')]
    public function iCannotLogInWith(string $email, string $password): void
    {
        $this->thePersonCannotLogIn('', $email, $password);
    }

    /**
     * Opens a second session of the same account.
     */
    #[Given('/^ich bin zusätzlich in einer zweiten Sitzung angemeldet$/')]
    public function iAmLoggedInInASecondSession(): void
    {
        $this->otherSession = new Session($this->userDao);
        $this->otherSession->login($this->userDao->getUser());
        usleep(2000);
    }

    /**
     * Checks whether the second session is still valid.
     *
     * @param string $state «beendet» or «aktiv».
     */
    #[Then('/^ist die zweite Sitzung (beendet|aktiv)$/')]
    public function theSecondSessionIs(string $state): void
    {
        $active = $this->otherSession?->getCurrentUser() !== null;
        if ($active !== ($state === 'aktiv')) {
            throw new RuntimeException('Die zweite Sitzung ist ' . ($active ? 'aktiv' : 'beendet') . ", erwartet {$state}");
        }
    }

    /**
     * Checks whether the first session is still valid.
     */
    #[Then('/^bleibt meine Sitzung aktiv$/')]
    public function myOwnSessionStaysActive(): void
    {
        $this->iOpenMyProfile();
        if ($this->response()->getStatus() !== 200) {
            throw new RuntimeException('Die eigene Sitzung ist beendet');
        }
    }

    /**
     * Links the account of the scenario to a Chilis-Konto (Microsoft).
     */
    #[Given('/^mein Konto ist mit einem Chilis-Konto verknüpft$/')]
    public function myAccountIsLinkedToMicrosoft(): void
    {
        $user = $this->userDao->getUser();
        $user->setExternalId('oid-' . bin2hex(random_bytes(4)));
        $this->userDao->save($user);
    }

    /**
     * Creates a passkey on the device of the scenario.
     *
     * Adding a passkey is confirmed with the current password (the one of the scenario unless another is given);
     * a person without password is confirmed by a fresh login with a passkey.
     *
     * @param string|null $label    Optional name.
     * @param string|null $password Optional password to confirm with.
     */
    #[When('/^ich einen Passkey(?: mit der Bezeichnung "(?P<label>[^"]*)")?(?: mit dem Passwort "(?P<password>[^"]*)")? hinzufüge$/')]
    public function iAddAPasskey(?string $label = null, ?string $password = null): void
    {
        $confirmation = ['currentPassword' => $password ?? 'geheimes-pw-1234'];
        $options = $this->kernel->handle(Request::create('POST', '/me/passkeys/options', $confirmation));
        if ($options->getStatus() !== 200) {
            $this->response = $options;

            return;
        }
        $body = ['credential' => $this->device->register($options->getData()['options'])] + $confirmation;
        if ($label !== null) {
            $body['label'] = $label;
        }
        $this->response = $this->kernel->handle(Request::create('POST', '/me/passkeys', $body));
    }

    /**
     * The device aborts: nothing reaches the server (or the answer is invalid).
     */
    #[When('/^ich einen Passkey hinzufügen will und die Prüfung auf dem Gerät fehlschlägt$/')]
    public function theDeviceCheckFails(): void
    {
        $options = $this->kernel->handle(Request::create('POST', '/me/passkeys/options', ['currentPassword' => 'geheimes-pw-1234']))->getData()['options'];
        $this->response = $this->kernel->handle(Request::create('POST', '/me/passkeys', [
            'credential'      => $this->device->register($options, 'https://fremd.example'),
            'currentPassword' => 'geheimes-pw-1234',
        ]));
    }

    /**
     * Tries to add the passkey of the device a second time.
     */
    #[When('/^ich denselben Passkey nochmals hinzufüge$/')]
    public function iAddTheSamePasskeyAgain(): void
    {
        $this->iAddAPasskey();
    }

    /**
     * Checks the number of passkeys in the profile.
     *
     * @param int $count Expected number.
     */
    #[Then('/^enthält meine Passkey-Liste (\d+) (?:Eintrag|Einträge)$/')]
    public function myPasskeyListHasEntries(int $count): void
    {
        $this->iOpenMyProfile();
        $actual = count($this->responseData()['profile']['passkeys'] ?? []);
        if ($actual !== $count) {
            throw new RuntimeException("Passkey-Liste: erwartet {$count}, erhalten {$actual}");
        }
    }

    /**
     * Checks the label of the first passkey.
     *
     * @param string $label Expected label.
     */
    #[Then('/^trägt der Passkey die Bezeichnung "([^"]*)"$/')]
    public function thePasskeyHasTheLabel(string $label): void
    {
        $this->iOpenMyProfile();
        $actual = $this->responseData()['profile']['passkeys'][0]['label'] ?? null;
        if ($actual !== $label) {
            throw new RuntimeException("Bezeichnung: erwartet «{$label}», erhalten «{$actual}»");
        }
    }

    /**
     * Removes the first passkey, confirmed with the current password (the one of the scenario unless another is given).
     *
     * @param string|null $password Optional password to confirm with.
     */
    #[When('/^ich den Passkey(?: mit dem Passwort "(?P<password>[^"]*)")? entferne$/')]
    public function iRemoveThePasskey(?string $password = null): void
    {
        $this->iOpenMyProfile();
        $id             = $this->responseData()['profile']['passkeys'][0]['id'] ?? '';
        $this->response = $this->kernel->handle(Request::create('DELETE', '/me/passkeys/' . $id, ['currentPassword' => $password ?? 'geheimes-pw-1234']));
    }

    /**
     * Signs in with the passkey in a new session.
     *
     * @param string $name Expected display name of the person.
     */
    #[Then('/^kann ich mich mit dem Passkey als "([^"]*)" anmelden$/')]
    public function iCanLogInWithThePasskey(string $name): void
    {
        $session = new Session($this->userDao);
        $kernel  = $this->buildKernel($this->userDao, $session);
        $options = $kernel->handle(Request::create('POST', '/auth/passkey/options'))->getData()['options'];
        $login   = $kernel->handle(Request::create('POST', '/auth/passkey/verify', ['credential' => $this->device->sign($options)]));
        if ($login->getStatus() !== 200 || ($login->getData()['user']['displayName'] ?? '') !== $name) {
            throw new RuntimeException('Die Anmeldung mit dem Passkey ist fehlgeschlagen: ' . json_encode($login->getData(), JSON_UNESCAPED_UNICODE));
        }
    }

    /**
     * Checks that the passkey cannot be used any more.
     */
    #[Then('/^kann ich mich mit dem Passkey nicht mehr anmelden$/')]
    public function iCannotLogInWithThePasskey(): void
    {
        try {
            $this->iCanLogInWithThePasskey((string) $this->userDao->getUser()->getDisplayName());
        } catch (RuntimeException) {
            return;
        }

        throw new RuntimeException('Der Passkey funktioniert noch');
    }

    /**
     * Stores a person that the scenario needs up front.
     *
     * @param TableNode $table Attributes of the person.
     */
    #[Given('/^die Person ist erfasst:$/')]
    public function thePersonIsStored(TableNode $table): void
    {
        $this->iCreateThePerson($table);
        $this->thePersonIsSaved();
    }

    /**
     * Creates a person through the API.
     *
     * @param TableNode $table Attributes of the person.
     */
    #[When('/^ich die Person mit folgenden Daten erfasse:$/')]
    public function iCreateThePerson(TableNode $table): void
    {
        $this->response = $this->kernel->handle(Request::create('POST', '/persons', $this->payload($table)));
    }

    /**
     * Captures a minor player together with one guardian, as a coach does it.
     *
     * @param string $name     Display name «First Last» of the player.
     * @param string $team     Name of the team.
     * @param string $guardian Display name «First Last» of the guardian.
     * @param string $email    E-mail address of the guardian; may be empty.
     */
    #[When('/^ich die minderjährige Spielerin "([^"]*)" für das Team "([^"]*)" mit "([^"]*)" \("([^"]*)"\) als erziehungsberechtigter Person erfasse$/')]
    public function iCaptureAPlayerWithGuardian(string $name, string $team, string $guardian, string $email): void
    {
        [$first, $last]                 = explode(' ', $name, 2);
        [$guardianFirst, $guardianLast] = explode(' ', $guardian, 2);
        $this->response = $this->kernel->handle(Request::create('POST', '/persons', [
            'personType'   => 'NATURAL',
            'firstName'    => $first,
            'lastName'     => $last,
            'birthDate'    => (new \DateTimeImmutable('-10 years'))->format('Y-m-d'),
            'teamId'       => $this->groupId($team),
            'licenseType'  => 'new_license',
            'newGuardians' => [['firstName' => $guardianFirst, 'lastName' => $guardianLast, 'email' => $email]],
        ]));
    }

    /**
     * Adds a guardian to a stored player, as a coach does it.
     *
     * @param string $guardian Display name «First Last» of the guardian.
     * @param string $email    E-mail address of the guardian.
     * @param string $child    Display name of the player.
     */
    #[When('/^ich "([^"]*)" \("([^"]*)"\) bei "([^"]*)" als erziehungsberechtigte Person ergänze$/')]
    public function iAddAGuardian(string $guardian, string $email, string $child): void
    {
        [$first, $last] = explode(' ', $guardian, 2);
        $this->response = $this->kernel->handle(Request::create('PUT', '/persons/' . $this->idOf($child), [
            'newGuardians' => [['firstName' => $first, 'lastName' => $last, 'email' => $email]],
        ]));
    }

    /**
     * Confirms a guardian as the person that is logged in.
     */
    #[When('/^ich die Verknüpfung von "([^"]*)" mit "([^"]*)" bestätige$/')]
    public function iConfirmTheGuardian(string $guardian, string $child): void
    {
        $this->response = $this->kernel->handle(Request::create('POST', '/persons/' . $this->idOf($child) . '/guardians/' . $this->idOf($guardian) . '/confirm'));
    }

    #[Then('/^wird die Bestätigung mit dem Status (\d+) abgelehnt$/')]
    public function theConfirmationIsRefused(int $status): void
    {
        if ($this->response->getStatus() !== $status) {
            throw new RuntimeException("Status {$this->response->getStatus()} statt {$status}");
        }
    }

    #[Then('/^wartet die Verknüpfung von "([^"]*)" mit "([^"]*)" auf eine Bestätigung$/')]
    public function theLinkWaits(string $guardian, string $child): void
    {
        if (!in_array($this->idOf($guardian), $this->personDao->findUnconfirmedGuardianIds($this->idOf($child)), true)) {
            throw new RuntimeException('Die Verknüpfung wartet nicht auf eine Bestätigung');
        }
    }

    #[Then('/^ist die Verknüpfung von "([^"]*)" mit "([^"]*)" bestätigt$/')]
    public function theLinkIsConfirmed(string $guardian, string $child): void
    {
        $guardians = array_map(static fn ($person): string => (string) $person->getId(), $this->personDao->findGuardiansOf($this->idOf($child)));
        if (!in_array($this->idOf($guardian), $guardians, true)
            || in_array($this->idOf($guardian), $this->personDao->findUnconfirmedGuardianIds($this->idOf($child)), true)) {
            throw new RuntimeException('Die Verknüpfung ist nicht bestätigt');
        }
    }

    /**
     * Captures a player of full age with an AHV number, as a coach does it.
     *
     * @param string $name Display name «First Last».
     * @param string $team Name of the team.
     * @param string $ahv  AHV number.
     */
    #[When('/^ich die Spielerin "([^"]*)" für das Team "([^"]*)" mit der AHV-Nummer "([^"]*)" erfasse$/')]
    public function iCaptureAPlayerWithAhvNumber(string $name, string $team, string $ahv): void
    {
        [$first, $last] = explode(' ', $name, 2);
        $this->response = $this->kernel->handle(Request::create('POST', '/persons', [
            'personType'  => 'NATURAL',
            'firstName'   => $first,
            'lastName'    => $last,
            'email'       => mb_strtolower($first . '.' . $last) . '@example.org',
            'birthDate'   => (new \DateTimeImmutable('-25 years'))->format('Y-m-d'),
            'teamId'      => $this->groupId($team),
            'licenseType' => 'new_license',
            'ahvNumber'   => $ahv,
        ]));
    }

    /**
     * Checks that the last answer does not reveal the AHV number, neither after saving nor when reading.
     *
     * @param string $name Display name of the person.
     */
    #[Then('/^sehe ich die AHV-Nummer von "([^"]*)" nicht$/')]
    public function iDoNotSeeTheAhvNumber(string $name): void
    {
        $answers = [
            $this->responseData(),
            $this->kernel->handle(Request::create('GET', '/persons/' . $this->idOf($name)))->getData(),
            $this->kernel->handle(Request::create('GET', '/persons'))->getData(),
        ];
        if (str_contains((string) json_encode($answers), '756.')) {
            throw new RuntimeException('Die AHV-Nummer wird ausgeliefert');
        }
    }

    /**
     * Checks the stored AHV number.
     *
     * @param string $name Display name of the person.
     * @param string $ahv  Expected number.
     */
    #[Then('/^ist bei "([^"]*)" die AHV-Nummer "([^"]*)" gespeichert$/')]
    public function theAhvNumberIsStored(string $name, string $ahv): void
    {
        $person = $this->personDao->find($this->idOf($name));
        if (!$person instanceof \Clubhuesli\Model\TeamMember || $person->getAhvNumber() !== $ahv) {
            throw new RuntimeException("AHV-Nummer von «{$name}» stimmt nicht");
        }
    }

    /**
     * Checks that a person is stored exactly the given number of times.
     *
     * @param string $name  Display name.
     * @param int    $count Expected number.
     */
    #[Then('/^ist "([^"]*)" (\d+)-mal erfasst$/')]
    public function thePersonIsStoredTimes(string $name, string $count): void
    {
        $actual = count(array_filter($this->personDao->findAll(), static fn ($person): bool => $person->getDisplayName() === $name));
        if ($actual !== (int) $count) {
            throw new RuntimeException("«{$name}» ist {$actual}-mal erfasst, erwartet {$count}");
        }
    }

    /**
     * Updates a person through the API.
     *
     * @param string    $name  Display name of the person.
     * @param TableNode $table Attributes to send.
     */
    #[When('/^ich bei "([^"]*)" folgende Daten speichere:$/')]
    public function iUpdateThePerson(string $name, TableNode $table): void
    {
        $this->response = $this->kernel->handle(
            Request::create('PUT', '/persons/' . $this->idOf($name), $this->payload($table))
        );
    }

    /**
     * Links a guardian to a minor team member.
     *
     * @param string $guardian Display name of the guardian.
     * @param string $child    Display name of the team member.
     */
    #[When('/^ich "([^"]*)" als erziehungsberechtigt mit "([^"]*)" verknüpfe$/')]
    public function iLinkTheGuardian(string $guardian, string $child): void
    {
        $this->response = $this->kernel->handle(Request::create(
            'PUT',
            '/persons/' . $this->idOf($child) . '/guardians',
            ['guardianIds' => [$this->idOf($guardian)]]
        ));
    }

    /**
     * Deletes a person.
     *
     * @param string $name Display name of the person.
     */
    #[When('/^ich "([^"]*)" lösche und die Sicherheitsabfrage bestätige$/')]
    public function iDeleteThePerson(string $name): void
    {
        $this->response = $this->kernel->handle(Request::create('DELETE', '/persons/' . $this->idOf($name)));
    }

    /**
     * Loads the person list.
     */
    #[When('/^ich die Personenliste abrufe$/')]
    public function iLoadThePersonList(): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/persons'));
    }

    /**
     * Loads the person list filtered by the invitation status.
     *
     * @param string $status Filter: open, expired, active or none.
     */
    #[When('/^ich die Personenliste mit dem Einladungsstatus "([^"]*)" abrufe$/')]
    public function iLoadThePersonListByInvitation(string $status): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/persons', [], ['invitation' => $status]));
    }

    /**
     * Loads the person list filtered by a role.
     *
     * @param string $role Filter: a role value or none.
     */
    #[When('/^ich die Personenliste mit der Rolle "([^"]*)" abrufe$/')]
    public function iLoadThePersonListByRole(string $role): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/persons', [], ['role' => $role]));
    }

    /**
     * Checks the roles shown for a person in the list.
     *
     * @param string $name  Display name.
     * @param string $roles Expected role values, separated by comma (empty for none).
     */
    #[Then('/^zeigt die Personenliste bei "([^"]*)" die Rollen "([^"]*)"$/')]
    public function theListShowsTheRoles(string $name, string $roles): void
    {
        $entry = $this->listEntry($name) ?? throw new RuntimeException("«{$name}» fehlt in der Liste");
        $actual = $entry['roles'] ?? null;
        $expected = $roles === '' ? [] : explode(',', $roles);
        if (!is_array($actual) || array_diff($expected, $actual) !== [] || count($actual) !== count($expected)) {
            throw new RuntimeException("«{$name}»: " . json_encode($entry['roles'] ?? 'keine Rollen'));
        }
    }

    /**
     * Checks that the list carries no roles.
     */
    #[Then('/^enthält die Personenliste keine Rollen$/')]
    public function theListHasNoRoles(): void
    {
        foreach ($this->responseData()['persons'] ?? [] as $person) {
            if (array_key_exists('roles', $person)) {
                throw new RuntimeException('Die Liste enthält Rollen');
            }
        }
    }

    /**
     * Returns an entry of the person list of the last response.
     *
     * @param string $name Display name.
     *
     * @return array<string, mixed>|null The entry, or null when the person is not listed.
     */
    private function listEntry(string $name): ?array
    {
        foreach ($this->responseData()['persons'] ?? [] as $person) {
            if (($person['displayName'] ?? null) === $name) {
                return $person;
            }
        }

        return null;
    }

    /**
     * Checks the invitation status of a person in the list.
     *
     * @param string $name   Display name.
     * @param string $status open, expired, active or none.
     */
    #[Then('/^zeigt die Personenliste bei "([^"]*)" den Einladungsstatus "([^"]*)"$/')]
    public function theListShowsTheInvitationStatus(string $name, string $status): void
    {
        $entry = $this->listEntry($name);
        if ($entry === null) {
            throw new RuntimeException("«{$name}» steht nicht in der Personenliste");
        }
        $actual = $entry['invitationStatus'] ?? 'none';
        if ($actual !== $status) {
            throw new RuntimeException("Einladungsstatus von «{$name}»: erwartet «{$status}», erhalten «{$actual}»");
        }
    }

    /**
     * Checks that the list has no column for the invitation status.
     */
    #[Then('/^zeigt die Personenliste keinen Einladungsstatus$/')]
    public function theListShowsNoInvitationStatus(): void
    {
        foreach ($this->responseData()['persons'] ?? [] as $person) {
            if (array_key_exists('invitationStatus', $person)) {
                throw new RuntimeException('Die Personenliste zeigt den Einladungsstatus');
            }
        }
    }

    /**
     * Checks that a person is (not) in the list.
     *
     * @param string $name Display name.
     * @param string $not  «nicht» when the person must be missing.
     */
    #[Then('/^zeigt die Personenliste die Person "([^"]*)"( nicht)?$/')]
    public function theListShowsThePerson(string $name, string $not = ''): void
    {
        $listed = $this->listEntry($name) !== null;
        if ($listed === ($not !== '')) {
            throw new RuntimeException("«{$name}» " . ($listed ? 'steht unerwartet' : 'fehlt') . ' in der Personenliste');
        }
    }

    /**
     * Checks that the list does not carry a field of a person.
     *
     * @param string $name  Display name.
     * @param string $field Field that must be missing.
     */
    #[Then('/^zeigt die Personenliste bei "([^"]*)" das Feld "([^"]*)" nicht$/')]
    public function theListHidesTheField(string $name, string $field): void
    {
        $entry = $this->listEntry($name);
        if ($entry === null) {
            throw new RuntimeException("«{$name}» steht nicht in der Personenliste");
        }
        if (array_key_exists($field, $entry)) {
            throw new RuntimeException("Die Personenliste zeigt bei «{$name}» das Feld «{$field}»");
        }
    }

    /**
     * Checks that the opened person does not carry a field.
     *
     * @param string $field Field that must be missing.
     */
    #[Then('/^enthält die Person das Feld "([^"]*)" nicht$/')]
    public function thePersonHidesTheField(string $field): void
    {
        if (array_key_exists($field, $this->responseData()['person'] ?? [])) {
            throw new RuntimeException("Die Person enthält das Feld «{$field}»");
        }
    }

    /**
     * Checks the assignment of a person to a team in the current season.
     *
     * @param string $name Display name.
     * @param string $team Name of the team.
     */
    #[Then('/^ist "([^"]*)" dem Team "([^"]*)" als Spielerin zugeordnet$/')]
    public function thePersonIsAssignedToTheTeam(string $name, string $team): void
    {
        $teamId = $this->groupId($team);
        foreach ($this->membershipDao->findByPerson($this->idOf($name)) as $membership) {
            if ($membership->getGroupId() === $teamId && $membership->getRole()->value === 'PLAYER') {
                return;
            }
        }

        throw new RuntimeException("«{$name}» ist dem Team «{$team}» nicht als Spielerin zugeordnet");
    }

    /**
     * Searches the person list.
     *
     * @param string $search Search text.
     */
    #[When('/^ich die Personenliste nach "([^"]*)" durchsuche$/')]
    public function iSearchThePersonList(string $search): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/persons', [], ['search' => $search]));
    }

    /**
     * Opens a single person.
     *
     * @param string $name Display name of the person.
     */
    #[When('/^ich "([^"]*)" öffne$/')]
    public function iOpenThePerson(string $name): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/persons/' . $this->idOf($name)));
    }

    /**
     * Checks that the last request succeeded.
     */
    #[Then('/^wird die Person gespeichert$/')]
    public function thePersonIsSaved(): void
    {
        $status = $this->response()->getStatus();
        if ($status !== 200 && $status !== 201) {
            throw new RuntimeException(sprintf(
                'Erwartet war ein Erfolg, erhalten: %d – %s',
                $status,
                (string) ($this->responseData()['error'] ?? '')
            ));
        }
    }

    /**
     * Checks that the last request failed with the given message.
     *
     * @param string $message Expected message.
     */
    #[Then('/^wird nicht gespeichert und ich sehe die Meldung "([^"]*)"$/')]
    public function nothingIsSavedAndISeeTheMessage(string $message): void
    {
        $status = $this->response()->getStatus();
        if ($status < 400) {
            throw new RuntimeException("Erwartet war eine Ablehnung, erhalten: {$status}");
        }
        $actual = (string) ($this->responseData()['error'] ?? '');
        if ($actual !== $message) {
            throw new RuntimeException("Erwartete Meldung «{$message}», erhalten «{$actual}»");
        }
    }

    /**
     * Checks that the last request was saved and carries the given warning.
     *
     * @param string $message Expected warning, as a prefix (the season name follows).
     */
    #[Then('/^wird gespeichert und ich sehe die Warnung "([^"]*)"$/')]
    public function savedWithWarning(string $message): void
    {
        $status = $this->response()->getStatus();
        if ($status >= 400) {
            throw new RuntimeException("Erwartet war Speichern, erhalten: {$status}");
        }
        foreach ((array) ($this->responseData()['warnings'] ?? []) as $warning) {
            if (str_starts_with((string) $warning, $message)) {
                return;
            }
        }
        throw new RuntimeException("Warnung «{$message}» fehlt");
    }

    /**
     * Checks the message of the last response.
     *
     * @param string $message Expected message.
     */
    #[Then('/^sehe ich die Meldung "([^"]*)"$/')]
    public function iSeeTheMessage(string $message): void
    {
        $actual = (string) ($this->responseData()['error'] ?? '');
        if ($actual !== $message) {
            throw new RuntimeException("Erwartete Meldung «{$message}», erhalten «{$actual}»");
        }
    }

    /**
     * Checks that the last request was refused.
     */
    #[Then('/^wird die Anfrage abgewiesen$/')]
    public function theRequestIsRefused(): void
    {
        if ($this->response()->getStatus() < 400) {
            throw new RuntimeException('Erwartet war eine Ablehnung');
        }
    }

    /**
     * Checks that a person appears in the person list.
     *
     * @param string $name Display name of the person.
     */
    #[Then('/^erscheint "([^"]*)" in der Personenliste$/')]
    public function thePersonAppearsInTheList(string $name): void
    {
        if (!in_array($name, $this->displayNamesOfTheList(), true)) {
            throw new RuntimeException("«{$name}» fehlt in der Personenliste");
        }
    }

    /**
     * Checks that a person does not appear in the person list.
     *
     * @param string $name Display name of the person.
     */
    #[Then('/^erscheint "([^"]*)" nicht in der Personenliste$/')]
    public function thePersonDoesNotAppearInTheList(string $name): void
    {
        if (in_array($name, $this->displayNamesOfTheList(), true)) {
            throw new RuntimeException("«{$name}» erscheint noch in der Personenliste");
        }
    }

    /**
     * Loads the person list without touching the response of the step before,
     * so that the steps checking the list can be combined with those checking
     * single attributes.
     *
     * @return array<int, string> The display names in the list.
     */
    private function displayNamesOfTheList(): array
    {
        $previous       = $this->response;
        $this->iLoadThePersonList();
        $names          = array_column($this->responseData()['persons'] ?? [], 'displayName');
        $this->response = $previous;

        return $names;
    }

    /**
     * Checks the number of persons in the list.
     *
     * @param int $count Expected number.
     */
    #[Then('/^enthält die Personenliste (\d+) (?:Person|Personen)$/')]
    public function theListContainsPersons(int $count): void
    {
        $actual = count($this->responseData()['persons']);
        if ($actual !== $count) {
            throw new RuntimeException("Erwartet waren {$count} Personen, erhalten {$actual}");
        }
    }

    /**
     * Checks an attribute of the person of the last response.
     *
     * @param string $field Name of the attribute.
     * @param string $value Expected value.
     */
    #[Then('/^ist das Feld "([^"]*)" auf "([^"]*)" gesetzt$/')]
    public function theFieldHasTheValue(string $field, string $value): void
    {
        $person = $this->responseData()['person'] ?? [];
        $actual = $person[$field] ?? null;
        $actual = is_bool($actual) ? ($actual ? 'true' : 'false') : (string) $actual;
        if ($actual !== $value) {
            throw new RuntimeException("Feld «{$field}»: erwartet «{$value}», erhalten «{$actual}»");
        }
    }

    /**
     * Checks that the person of the last response has no such attribute.
     *
     * @param string $field Name of the attribute.
     */
    #[Then('/^wird das Feld "([^"]*)" nicht angeboten$/')]
    public function theFieldIsNotOffered(string $field): void
    {
        $person = $this->responseData()['person'] ?? [];
        if (array_key_exists($field, $person)) {
            throw new RuntimeException("Feld «{$field}» wird unerwartet angeboten");
        }
    }

    /**
     * Checks that a guardian is linked to a team member.
     *
     * @param string $child    Display name of the team member.
     * @param string $guardian Display name of the guardian.
     */
    #[Then('/^ist bei "([^"]*)" die erziehungsberechtigte Person "([^"]*)" sichtbar$/')]
    public function theGuardianIsVisibleAtTheChild(string $child, string $guardian): void
    {
        $names = $this->namesOfThePerson($child, 'guardians');
        if (!in_array($guardian, $names, true)) {
            throw new RuntimeException("«{$guardian}» ist bei «{$child}» nicht als erziehungsberechtigt sichtbar");
        }
    }

    /**
     * Checks that a child is linked to a guardian.
     *
     * @param string $guardian Display name of the guardian.
     * @param string $child    Display name of the child.
     */
    #[Then('/^ist bei "([^"]*)" das Kind "([^"]*)" sichtbar$/')]
    public function theChildIsVisibleAtTheGuardian(string $guardian, string $child): void
    {
        $names = $this->namesOfThePerson($guardian, 'children');
        if (!in_array($child, $names, true)) {
            throw new RuntimeException("«{$child}» ist bei «{$guardian}» nicht als Kind sichtbar");
        }
    }

    /**
     * Loads a person and returns the display names of one of its relations,
     * keeping the response of the step before.
     *
     * @param string $name     Display name of the person.
     * @param string $relation Key of the relation, `guardians` or `children`.
     *
     * @return array<int, string> The display names.
     */
    private function namesOfThePerson(string $name, string $relation): array
    {
        $previous       = $this->response;
        $this->iOpenThePerson($name);
        $names          = array_column($this->responseData()['person'][$relation] ?? [], 'displayName');
        $this->response = $previous;

        return $names;
    }

    /**
     * Builds the API with the in-memory data access objects of the scenario.
     *
     * @param UserDao $userDao Data access for accounts.
     * @param Session         $session Session of the scenario.
     *
     * @return ApiKernel The kernel.
     */
    private function buildKernel(UserDao $userDao, Session $session): ApiKernel
    {
        return new ApiKernel(
            $this->personDao,
            $userDao,
            $session,
            $this->seasonDao,
            $this->groupDao,
            $this->membershipDao,
            $this->passkeyDao,
            new WebAuthn('localhost', 'http://localhost'),
            $this->tokenDao,
            $this->eventDao,
            $this->participationDao,
            $this->notificationDao,
            $this->helperTypeDao,
            $this->helperEventTypeDao,
            $this->helperEventDao,
            $this->helperQuotaDao,
            $this->helperCalloutDao,
            $this->mailQueueDao,
            $this->recoveryRequestDao,
            $this->registrationDao,
            $this->calendarFeedDao,
            $this->auditLogDao,
            $this->authChallengeDao,
            $this->refreshTokenDao,
            $this->groupMailDao,
            $this->eventNotificationDao,
            $this->cashDao,
            jsOfferDao: $this->jsOfferDao,
            jsAttendanceDao: $this->jsAttendanceDao,
            invalidEmailDao: $this->invalidEmailDao,
            dataCheckDao: $this->dataCheckDao
        );
    }

    /**
     * Stores a season that the scenario needs.
     *
     * @param string $name  Name of the season.
     * @param string $start Start date.
     * @param string $end   End date.
     */
    #[Given('/^die Saison "([^"]*)" von ([\d-]+) bis ([\d-]+) ist erfasst$/')]
    public function theSeasonIsStored(string $name, string $start, string $end): void
    {
        $this->iCreateTheSeason($name, $start, $end);
        $this->theRecordIsSaved();
    }

    /**
     * Stores a season around today and returns nothing; used as the current season.
     *
     * @param string $name Name of the season.
     */
    #[Given('/^die aktuelle Saison "([^"]*)" ist erfasst$/')]
    public function theCurrentSeasonIsStored(string $name): void
    {
        $this->theSeasonIsStored(
            $name,
            (new DateTimeImmutable('-100 days'))->format('Y-m-d'),
            (new DateTimeImmutable('+200 days'))->format('Y-m-d')
        );
    }

    /**
     * Creates a season through the API.
     *
     * @param string $name  Name of the season.
     * @param string $start Start date.
     * @param string $end   End date.
     */
    #[When('/^ich die Saison "([^"]*)" von ([\d-]+) bis ([\d-]+) erfasse$/')]
    public function iCreateTheSeason(string $name, string $start, string $end): void
    {
        $this->response = $this->kernel->handle(Request::create(
            'POST',
            '/seasons',
            ['name' => $name, 'startDate' => $start, 'endDate' => $end]
        ));
    }

    /**
     * Stores a group that the scenario needs.
     *
     * @param string $name Name of the group.
     * @param string $type Group type.
     */
    #[Given('/^die Gruppe "([^"]*)" der Art (TEAM|FUNCTIONARY|OTHER) ist erfasst$/')]
    public function theGroupIsStored(string $name, string $type): void
    {
        $this->response = $this->kernel->handle(Request::create('POST', '/groups', ['name' => $name, 'groupType' => $type]));
        $this->theRecordIsSaved();
    }

    /**
     * Links two groups that the scenario needs.
     *
     * @param string $child  Name of the child group.
     * @param string $parent Name of the parent group.
     */
    #[Given('/^die Gruppe "([^"]*)" ist Untergruppe von "([^"]*)"$/')]
    public function theGroupIsChildOf(string $child, string $parent): void
    {
        $this->iLinkTheParent($parent, $child);
        $this->theRecordIsSaved();
    }

    /**
     * Makes a group the parent of another one.
     *
     * @param string $parent Name of the parent group.
     * @param string $child  Name of the child group.
     */
    #[When('/^ich die Gruppe "([^"]*)" als Obergruppe von "([^"]*)" zuordne$/')]
    public function iLinkTheParent(string $parent, string $child): void
    {
        $this->response = $this->kernel->handle(Request::create(
            'POST',
            '/groups/' . $this->groupId($parent) . '/children',
            ['childId' => $this->groupId($child)]
        ));
    }

    /**
     * Sets a group inactive.
     *
     * @param string $name Name of the group.
     */
    #[When('/^ich die Gruppe "([^"]*)" auf inaktiv setze$/')]
    public function iDeactivateTheGroup(string $name): void
    {
        $group          = $this->groupDao->findByName($name);
        $this->response = $this->kernel->handle(Request::create('PUT', '/groups/' . $this->groupId($name), [
            'name' => $name, 'groupType' => $group?->getGroupType()?->value, 'status' => 'INACTIVE',
        ]));
    }

    /**
     * Tries to delete a group.
     *
     * @param string $name Name of the group.
     */
    #[When('/^ich die Gruppe "([^"]*)" löschen will$/')]
    public function iTryToDeleteTheGroup(string $name): void
    {
        $this->response = $this->kernel->handle(Request::create('DELETE', '/groups/' . $this->groupId($name)));
    }

    /**
     * Checks that no group with this name is stored.
     *
     * @param string $name Name of the group.
     */
    #[Then('/^gibt es die Gruppe "([^"]*)" nicht mehr$/')]
    public function theGroupIsGone(string $name): void
    {
        if ($this->groupDao->findByName($name) !== null) {
            throw new RuntimeException("Gruppe «{$name}» ist noch erfasst");
        }
    }

    /**
     * Stores a membership that the scenario needs.
     *
     * @param string $person Display name of the person.
     * @param string $group  Name of the group.
     * @param string $season Name of the season.
     * @param string $role   Optional role (PLAYER or COACH), empty outside of teams.
     */
    #[Given('/^"([^"]*)" ist in der Saison "([^"]*)" der Gruppe "([^"]*)" zugeordnet(?: als (PLAYER|COACH))?$/')]
    public function thePersonIsAssigned(string $person, string $season, string $group, string $role = ''): void
    {
        $this->iAssignThePerson($person, $group, $season, $role);
        $this->theRecordIsSaved();
    }

    /**
     * Assigns a person to a group for a season.
     *
     * @param string $person Display name of the person.
     * @param string $group  Name of the group.
     * @param string $season Name of the season.
     * @param string $role   Optional role (PLAYER or COACH).
     */
    #[When('/^ich "([^"]*)" der Gruppe "([^"]*)" für die Saison "([^"]*)" zuordne(?: als (PLAYER|COACH))?$/')]
    public function iAssignThePerson(string $person, string $group, string $season, string $role = ''): void
    {
        $this->response = $this->kernel->handle(Request::create('POST', '/memberships', [
            'groupId'  => $this->groupId($group),
            'personId' => $this->idOf($person),
            'seasonId' => $this->seasonId($season),
            'role'     => $role === '' ? null : $role,
        ]));
    }

    /**
     * Records an exit date at a membership.
     *
     * @param string $person Display name of the person.
     * @param string $group  Name of the group.
     * @param string $season Name of the season.
     * @param string $date   Exit date (`YYYY-MM-DD` or «heute»).
     */
    #[When('/^ich bei "([^"]*)" in der Gruppe "([^"]*)" und der Saison "([^"]*)" das Austrittsdatum (.+) erfasse$/')]
    public function iRecordTheExit(string $person, string $group, string $season, string $date): void
    {
        $this->response = $this->kernel->handle(Request::create(
            'PUT',
            '/memberships/' . $this->membershipId($person, $group, $season),
            ['exitDate' => $this->date($date, $season)]
        ));
    }

    /**
     * Reactivates an ended membership by removing its exit date.
     *
     * @param string $person Display name of the person.
     * @param string $group  Name of the group.
     * @param string $season Name of the season.
     */
    #[When('/^ich die Zuordnung von "([^"]*)" zur Gruppe "([^"]*)" in der Saison "([^"]*)" wieder aufnehme$/')]
    public function iReactivateTheMembership(string $person, string $group, string $season): void
    {
        $this->response = $this->kernel->handle(Request::create(
            'PUT',
            '/memberships/' . $this->membershipId($person, $group, $season),
            ['exitDate' => null]
        ));
    }

    /**
     * Checks whether a membership is ended (exit date set) or active.
     *
     * @param string $person Display name of the person.
     * @param string $group  Name of the group.
     * @param string $season Name of the season.
     * @param string $state  «beendet» or «aktiv».
     */
    #[Then('/^ist die Zuordnung von "([^"]*)" zur Gruppe "([^"]*)" in der Saison "([^"]*)" (beendet|aktiv)$/')]
    public function theMembershipIs(string $person, string $group, string $season, string $state): void
    {
        $membership = $this->membershipDao->find($this->membershipId($person, $group, $season));
        $actual     = $membership?->getExitDate() === null ? 'aktiv' : 'beendet';
        if ($actual !== $state) {
            throw new RuntimeException("Die Zuordnung ist {$actual}, erwartet {$state}");
        }
    }

    /**
     * Deletes a membership.
     *
     * @param string $person Display name of the person.
     * @param string $group  Name of the group.
     * @param string $season Name of the season.
     */
    #[When('/^ich die Zuordnung von "([^"]*)" zur Gruppe "([^"]*)" in der Saison "([^"]*)" lösche und die Warnung bestätige$/')]
    public function iDeleteTheMembership(string $person, string $group, string $season): void
    {
        $this->response = $this->kernel->handle(
            Request::create('DELETE', '/memberships/' . $this->membershipId($person, $group, $season))
        );
    }

    /**
     * Checks that the last request succeeded (any 2xx status).
     */
    #[Then('/^wird gespeichert$/')]
    public function theRecordIsSaved(): void
    {
        $status = $this->response()->getStatus();
        if ($status < 200 || $status >= 300) {
            throw new RuntimeException(sprintf(
                'Erwartet war ein Erfolg, erhalten: %d – %s',
                $status,
                (string) ($this->responseData()['error'] ?? '')
            ));
        }
    }

    /**
     * Checks whether a person belongs to a group in a season (including child groups).
     *
     * @param string $person Display name of the person.
     * @param string $group  Name of the group.
     * @param string $season Name of the season.
     * @param string $not    «nicht» when the person must not belong to the group.
     */
    #[Then('/^ist "([^"]*)" in der Saison "([^"]*)" (nicht )?Mitglied der Gruppe "([^"]*)"$/')]
    public function thePersonIsMember(string $person, string $season, string $not, string $group): void
    {
        $response = $this->kernel->handle(Request::create(
            'GET',
            '/groups/' . $this->groupId($group) . '/members',
            [],
            ['seasonId' => (string) $this->seasonId($season)]
        ));
        $names    = array_column($response->getData()['members'] ?? [], 'displayName');
        $isMember = in_array($person, $names, true);
        if ($isMember === ($not !== '')) {
            throw new RuntimeException(sprintf(
                '«%s» %s in der Saison «%s» Mitglied der Gruppe «%s»',
                $person,
                $not === '' ? 'ist nicht' : 'ist',
                $season,
                $group
            ));
        }
    }

    /**
     * Checks the status of a group.
     *
     * @param string $name   Name of the group.
     * @param string $status «aktiv» or «inaktiv».
     */
    #[Then('/^ist die Gruppe "([^"]*)" (aktiv|inaktiv)$/')]
    public function theGroupHasStatus(string $name, string $status): void
    {
        $actual = $this->groupDao->findByName($name)?->isActive() ? 'aktiv' : 'inaktiv';
        if ($actual !== $status) {
            throw new RuntimeException("Die Gruppe «{$name}» ist {$actual}, erwartet {$status}");
        }
    }

    /**
     * Returns the id of a stored group.
     *
     * @param string $name Name of the group.
     *
     * @return int The id.
     */
    private function groupId(string $name): string
    {
        $group = $this->groupDao->findByName($name);
        if ($group === null) {
            throw new RuntimeException("Gruppe «{$name}» ist nicht erfasst");
        }

        return (string) $group->getId();
    }

    /**
     * Returns the id of a stored season.
     *
     * @param string $name Name of the season.
     *
     * @return int The id.
     */
    private function seasonId(string $name): int
    {
        $season = $this->seasonDao->findByName($name);
        if ($season === null) {
            throw new RuntimeException("Saison «{$name}» ist nicht erfasst");
        }

        return (int) $season->getId();
    }

    /**
     * Returns the id of a stored membership.
     *
     * @param string $person Display name of the person.
     * @param string $group  Name of the group.
     * @param string $season Name of the season.
     *
     * @return int The id.
     */
    private function membershipId(string $person, string $group, string $season): int
    {
        $memberships = $this->membershipDao->findByGroups([$this->groupId($group)], $this->seasonId($season));
        foreach ($memberships as $membership) {
            if ($membership->getPersonId() === $this->idOf($person)) {
                return (int) $membership->getId();
            }
        }

        throw new RuntimeException("Zuordnung von «{$person}» zur Gruppe «{$group}» ist nicht erfasst");
    }

    /**
     * Returns the response of the last request.
     *
     * @return Response The response.
     */
    private function response(): Response
    {
        if ($this->response === null) {
            throw new RuntimeException('Es wurde noch keine Anfrage gesendet');
        }

        return $this->response;
    }

    /**
     * Returns the payload of the last response.
     *
     * @return array<string, mixed> The payload.
     */
    private function responseData(): array
    {
        $data = $this->response()->getData();

        return is_array($data) ? $data : [];
    }

    /**
     * Turns a step table into the payload of the API.
     *
     * Values are read as text; `true` and `false` become booleans, `vor N
     * Jahren` becomes the date N years ago and a comma-separated list of names
     * under `guardians` becomes the ids of those persons.
     *
     * @param TableNode $table Table of the step.
     *
     * @return array<string, mixed> The payload.
     */
    private function payload(TableNode $table): array
    {
        $payload = [];
        foreach ($table->getRowsHash() as $field => $value) {
            if ($field === 'guardians') {
                $payload['guardianIds'] = array_map(
                    fn (string $name): string => $this->idOf(trim($name)),
                    array_filter(explode(',', $value), static fn (string $name): bool => trim($name) !== '')
                );
                continue;
            }
            if ($field === 'team') {
                $payload['teamId'] = $this->groupId($value);
                continue;
            }
            $payload[$field] = $this->value($value);
        }

        return $payload;
    }

    /**
     * Converts a single table value.
     *
     * @param string $value Raw value.
     *
     * @return mixed The converted value.
     */
    private function value(string $value): mixed
    {
        $value = trim($value);

        if ($value === 'true' || $value === 'false') {
            return $value === 'true';
        }
        if ($value === '' || $value === '-') {
            return null;
        }
        if (preg_match('/^vor (\d+) Jahren$/', $value, $matches) === 1) {
            return (new DateTimeImmutable("-{$matches[1]} years"))->format('Y-m-d');
        }

        return $value;
    }

    /**
     * Returns the id of a stored person.
     *
     * @param string $name Display name of the person.
     *
     * @return int The id.
     */
    private function idOf(string $name): string
    {
        foreach ($this->personDao->findAll() as $person) {
            if ($person->getDisplayName() === $name) {
                return (string) $person->getId();
            }
        }

        throw new RuntimeException("Person «{$name}» ist nicht erfasst");
    }

    // ---------------------------------------------------------------------
    // Additional steps for the remaining sprint 1 scenarios
    // ---------------------------------------------------------------------

    /**
     * Stores a season in the past that does not touch the current one.
     *
     * @param string $name Season name.
     */
    #[Given('/^die vergangene Saison "([^"]*)" ist erfasst$/')]
    public function thePastSeasonIsStored(string $name): void
    {
        $this->theSeasonIsStored(
            $name,
            (new DateTimeImmutable('-465 days'))->format('Y-m-d'),
            (new DateTimeImmutable('-101 days'))->format('Y-m-d')
        );
    }

    /**
     * Stores a season in the future that does not touch the current one.
     *
     * @param string $name Season name.
     */
    #[Given('/^die künftige Saison "([^"]*)" ist erfasst$/')]
    public function theFutureSeasonIsStored(string $name): void
    {
        $this->theSeasonIsStored(
            $name,
            (new DateTimeImmutable('+201 days'))->format('Y-m-d'),
            (new DateTimeImmutable('+565 days'))->format('Y-m-d')
        );
    }

    /**
     * Tries to delete a season.
     *
     * @param string $name Season name.
     */
    #[When('/^ich die Saison "([^"]*)" löschen will$/')]
    public function iTryToDeleteTheSeason(string $name): void
    {
        $this->response = $this->kernel->handle(Request::create('DELETE', '/seasons/' . $this->seasonId($name)));
    }

    /**
     * Records the exit from the club.
     *
     * @param string $name Display name of the person.
     */
    #[When('/^ich bei "([^"]*)" den Austritt aus dem Verein wähle und die Sicherheitsabfrage bestätige$/')]
    public function iLeaveTheClub(string $name): void
    {
        $this->response = $this->kernel->handle(Request::create('POST', '/persons/' . $this->idOf($name) . '/leave-club'));
    }

    /**
     * Checks the person number in the person list.
     *
     * @param string $number Expected number.
     * @param string $name   Display name of the person.
     */
    #[Then('/^zeigt die Personenliste bei "([^"]*)" die Personennummer "([^"]*)"$/')]
    public function theListShowsThePersonNumber(string $name, string $number): void
    {
        $previous = $this->response;
        $this->iLoadThePersonList();
        $actual   = null;
        foreach ($this->responseData()['persons'] ?? [] as $person) {
            if (($person['displayName'] ?? null) === $name) {
                $actual = $person['personNumber'] ?? null;
            }
        }
        $this->response = $previous;
        if ((string) $actual !== $number) {
            throw new RuntimeException("Personennummer von «{$name}»: erwartet «{$number}», erhalten «{$actual}»");
        }
    }

    /**
     * Checks how many person records carry a name.
     *
     * @param string $name  Display name.
     * @param int    $count Expected number of records.
     */
    #[Then('/^gibt es für "([^"]*)" genau (\d+) Personen-Datensatz$/')]
    public function thereIsExactlyOnePersonRecord(string $name, int $count): void
    {
        $actual = 0;
        foreach ($this->personDao->findAll() as $person) {
            $actual += $person->getDisplayName() === $name ? 1 : 0;
        }
        if ($actual !== $count) {
            throw new RuntimeException("Für «{$name}» gibt es {$actual} Datensätze, erwartet {$count}");
        }
    }

    /**
     * Assigns a person with further attributes.
     *
     * @param string    $person Display name of the person.
     * @param string    $group  Group name.
     * @param string    $season Season name.
     * @param TableNode $table  Attributes (role, function, shirtNumber).
     */
    #[When('/^ich "([^"]*)" der Gruppe "([^"]*)" für die Saison "([^"]*)" zuordne mit:$/')]
    public function iAssignThePersonWith(string $person, string $group, string $season, TableNode $table): void
    {
        $this->response = $this->kernel->handle(Request::create('POST', '/memberships', [
            'groupId'  => $this->groupId($group),
            'personId' => $this->idOf($person),
            'seasonId' => $this->seasonId($season),
        ] + $this->membershipPayload($table, $season)));
    }

    /**
     * Same as above, as a precondition.
     *
     * @param string    $person Display name of the person.
     * @param string    $group  Group name.
     * @param string    $season Season name.
     * @param TableNode $table  Attributes (role, function, shirtNumber).
     */
    #[Given('/^"([^"]*)" ist in der Saison "([^"]*)" der Gruppe "([^"]*)" zugeordnet mit:$/')]
    public function thePersonIsAssignedWith(string $person, string $season, string $group, TableNode $table): void
    {
        $this->iAssignThePersonWith($person, $group, $season, $table);
        $this->theRecordIsSaved();
    }

    /**
     * Changes attributes of a membership.
     *
     * @param string    $person Display name of the person.
     * @param string    $group  Group name.
     * @param string    $season Season name.
     * @param TableNode $table  Attributes (role, function, shirtNumber, exitDate, season).
     */
    #[When('/^ich bei "([^"]*)" in der Gruppe "([^"]*)" und der Saison "([^"]*)" folgende Daten speichere:$/')]
    public function iChangeTheMembership(string $person, string $group, string $season, TableNode $table): void
    {
        $this->response = $this->kernel->handle(Request::create(
            'PUT',
            '/memberships/' . $this->membershipId($person, $group, $season),
            $this->membershipPayload($table, $season)
        ));
    }

    /**
     * Checks the exit date of a membership.
     *
     * @param string $person Display name of the person.
     * @param string $group  Group name.
     * @param string $season Season name.
     * @param string $date   Expected date, a date token or «keines».
     */
    #[Then('/^hat die Zuordnung von "([^"]*)" zur Gruppe "([^"]*)" in der Saison "([^"]*)" das Austrittsdatum (.+)$/')]
    public function theMembershipHasTheExitDate(string $person, string $group, string $season, string $date): void
    {
        $membership = $this->membershipDao->find($this->membershipId($person, $group, $season));
        $actual     = $membership?->getExitDate()?->format('Y-m-d');
        $expected   = $date === 'keines' ? null : $this->date($date, $season);
        if ($actual !== $expected) {
            throw new RuntimeException(sprintf('Austrittsdatum: erwartet %s, erhalten %s', $expected ?? 'keines', $actual ?? 'keines'));
        }
    }

    /**
     * Checks that a membership exists or not.
     *
     * @param string $person Display name of the person.
     * @param string $group  Group name.
     * @param string $season Season name.
     * @param string $not    « nicht» when it must not exist.
     */
    #[Then('/^besteht die Zuordnung von "([^"]*)" zur Gruppe "([^"]*)" in der Saison "([^"]*)"( nicht)?$/')]
    public function theMembershipExists(string $person, string $group, string $season, string $not = ''): void
    {
        try {
            $this->membershipId($person, $group, $season);
            $exists = true;
        } catch (RuntimeException) {
            $exists = false;
        }
        if ($exists === ($not !== '')) {
            throw new RuntimeException(sprintf(
                'Die Zuordnung von «%s» zur Gruppe «%s» in der Saison «%s» %s',
                $person,
                $group,
                $season,
                $exists ? 'besteht noch' : 'fehlt'
            ));
        }
    }

    /**
     * Checks the persons that were members in other seasons only (list of former members).
     *
     * @param string    $group    Group name.
     * @param string    $season   Season name.
     * @param TableNode $expected Expected rows (name, seasons).
     */
    #[Then('/^zeigt die Mitgliederliste der Gruppe "([^"]*)" für die Saison "([^"]*)" als Ehemalige aus anderen Saisons:$/')]
    public function theMemberListShowsFormerMembers(string $group, string $season, TableNode $expected): void
    {
        $response = $this->kernel->handle(Request::create(
            'GET',
            '/groups/' . $this->groupId($group) . '/members',
            [],
            ['seasonId' => (string) $this->seasonId($season), 'includeFormer' => '1']
        ));
        $actual   = [];
        foreach ($response->getData()['previousSeasons'] ?? [] as $row) {
            $actual[] = ['name' => $row['displayName'], 'seasons' => implode(', ', $row['seasons'])];
        }
        if ($actual !== $expected->getHash()) {
            throw new RuntimeException('Ehemalige aus anderen Saisons: ' . json_encode($actual, JSON_UNESCAPED_UNICODE));
        }
    }

    /**
     * Checks the member list of a group, row by row (sorting included).
     *
     * @param string    $group    Group name.
     * @param string    $season   Season name.
     * @param string    $former   « mit Ehemaligen» when former members are requested.
     * @param TableNode $expected Expected rows; only the given columns are compared.
     */
    #[Then('/^zeigt die Mitgliederliste der Gruppe "(?P<group>[^"]*)" für die Saison "(?P<season>[^"]*)"(?P<former> mit Ehemaligen)?:$/')]
    public function theMemberListShows(string $group, string $season, TableNode $expected, ?string $former = null): void
    {
        $members = $this->memberList($group, $season, $former !== null && $former !== '');
        $rows    = $expected->getHash();
        if (count($members) !== count($rows)) {
            throw new RuntimeException(sprintf(
                'Die Mitgliederliste enthält %d Einträge (%s), erwartet %d',
                count($members),
                implode(', ', array_column($members, 'displayName')),
                count($rows)
            ));
        }
        foreach ($rows as $index => $row) {
            foreach ($row as $column => $value) {
                $actual = $this->cell($members[$index], $column);
                if ($column === 'exitDate') {
                    $value = $this->date($value, $season);
                }
                if ($actual !== $value) {
                    throw new RuntimeException(sprintf(
                        'Zeile %d, Spalte «%s»: erwartet «%s», erhalten «%s»',
                        $index + 1,
                        $column,
                        $value,
                        $actual
                    ));
                }
            }
        }
    }

    /**
     * Checks that the member list of a group is empty.
     *
     * @param string $group  Group name.
     * @param string $season Season name.
     */
    #[Then('/^zeigt die Mitgliederliste der Gruppe "(?P<group>[^"]*)" für die Saison "(?P<season>[^"]*)"(?P<former> mit Ehemaligen)? keine Einträge$/')]
    public function theMemberListIsEmpty(string $group, string $season, ?string $former = null): void
    {
        $names = array_column($this->memberList($group, $season, $former !== null && $former !== ''), 'displayName');
        if ($names !== []) {
            throw new RuntimeException('Die Mitgliederliste ist nicht leer: ' . implode(', ', $names));
        }
    }

    /**
     * Counts the members of a group by person type (filter by person type).
     *
     * @param string $group  Group name.
     * @param string $season Season name.
     * @param string $type   NATURAL or LEGAL.
     * @param string $names  Comma separated expected names.
     */
    #[Then('/^zeigt die Mitgliederliste der Gruppe "([^"]*)" für die Saison "([^"]*)" gefiltert nach Personenart (NATURAL|LEGAL) genau "([^"]*)"$/')]
    public function theMemberListFilteredByTypeShows(string $group, string $season, string $type, string $names): void
    {
        $actual = [];
        foreach ($this->memberList($group, $season, false) as $member) {
            if ($member['personType'] === $type) {
                $actual[] = $member['displayName'];
            }
        }
        $this->assertSameNames($names, $actual);
    }

    /**
     * Checks the groups of a person, all seasons (direct and derived).
     *
     * @param string    $person   Display name of the person.
     * @param TableNode $expected Expected rows (group, season, role, function, via, exitDate); each must exist.
     */
    #[Then('/^zeigen die Gruppen von "([^"]*)":$/')]
    public function theGroupsOfThePersonShow(string $person, TableNode $expected): void
    {
        $response = $this->kernel->handle(Request::create('GET', '/persons/' . $this->idOf($person) . '/memberships'));
        $data     = $response->getData();
        $entries  = [];
        foreach ($data['memberships'] ?? [] as $row) {
            $entries[] = [
                'group'    => (string) $row['groupName'],
                'season'   => (string) $row['seasonName'],
                'role'     => (string) $row['role'],
                'function' => (string) ($row['function'] ?? ''),
                'shirtNumber' => (string) ($row['shirtNumber'] ?? ''),
                'via'      => '',
                'exitDate' => (string) ($row['exitDate'] ?? ''),
            ];
        }
        foreach ($data['derived'] ?? [] as $row) {
            $entries[] = [
                'group'    => (string) $row['groupName'],
                'season'   => (string) $row['seasonName'],
                'role'     => '',
                'function' => '',
                'shirtNumber' => '',
                'via'      => implode(', ', $row['via'] ?? []),
                'exitDate' => (string) ($row['exitDate'] ?? ''),
            ];
        }
        foreach ($expected->getHash() as $wanted) {
            $found = false;
            foreach ($entries as $entry) {
                if (array_diff_assoc($wanted, array_intersect_key($entry, $wanted)) === []) {
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                throw new RuntimeException('Bei «' . $person . '» fehlt der Eintrag ' . json_encode($wanted, JSON_UNESCAPED_UNICODE));
            }
        }
    }

    /**
     * Creates a group from a table (also with missing fields).
     *
     * @param TableNode $table Attributes.
     */
    #[When('/^ich die Gruppe mit folgenden Daten erfasse:$/')]
    public function iCreateTheGroup(TableNode $table): void
    {
        $this->response = $this->kernel->handle(Request::create('POST', '/groups', $this->payload($table)));
    }

    /**
     * Renames a group.
     *
     * @param string $name    Current name.
     * @param string $newName New name.
     */
    #[When('/^ich die Gruppe "([^"]*)" in "([^"]*)" umbenenne$/')]
    public function iRenameTheGroup(string $name, string $newName): void
    {
        $group          = $this->groupDao->findByName($name);
        $this->response = $this->kernel->handle(Request::create('PUT', '/groups/' . $this->groupId($name), [
            'name' => $newName, 'groupType' => $group?->getGroupType()?->value, 'status' => $group?->getStatus()->value,
        ]));
    }

    /**
     * Changes the group type.
     *
     * @param string $name Group name.
     * @param string $type New group type.
     */
    #[When('/^ich die Gruppenart der Gruppe "([^"]*)" auf (TEAM|FUNCTIONARY|OTHER) ändere$/')]
    public function iChangeTheGroupType(string $name, string $type): void
    {
        $group          = $this->groupDao->findByName($name);
        $this->response = $this->kernel->handle(Request::create('PUT', '/groups/' . $this->groupId($name), [
            'name' => $name, 'groupType' => $type, 'status' => $group?->getStatus()->value,
        ]));
    }

    /**
     * Reactivates a group.
     *
     * @param string $name Group name.
     */
    #[When('/^ich die Gruppe "([^"]*)" auf aktiv setze$/')]
    public function iActivateTheGroup(string $name): void
    {
        $group          = $this->groupDao->findByName($name);
        $this->response = $this->kernel->handle(Request::create('PUT', '/groups/' . $this->groupId($name), [
            'name' => $name, 'groupType' => $group?->getGroupType()?->value, 'status' => 'ACTIVE',
        ]));
    }

    /**
     * Makes a group the child of another one, starting at the child.
     *
     * @param string $child  Child group.
     * @param string $parent Parent group.
     */
    #[When('/^ich der Gruppe "([^"]*)" die Gruppe "([^"]*)" als Obergruppe zuordne$/')]
    public function iAddTheParentToTheChild(string $child, string $parent): void
    {
        $this->response = $this->kernel->handle(Request::create(
            'POST',
            '/groups/' . $this->groupId($child) . '/parents',
            ['parentId' => $this->groupId($parent)]
        ));
    }

    /**
     * Assigns a person without naming a season (the current season is the default).
     *
     * @param string $person Display name of the person.
     * @param string $group  Group name.
     */
    #[When('/^ich "([^"]*)" der Gruppe "([^"]*)" ohne Saison zuordne$/')]
    public function iAssignThePersonWithoutSeason(string $person, string $group): void
    {
        $this->response = $this->kernel->handle(Request::create('POST', '/memberships', [
            'groupId'  => $this->groupId($group),
            'personId' => $this->idOf($person),
        ]));
    }

    /**
     * Removes every season (used to check the mandatory season).
     */
    #[Given('/^alle Saisons sind gelöscht$/')]
    public function allSeasonsAreDeleted(): void
    {
        foreach ($this->seasonDao->findAll() as $season) {
            $this->seasonDao->delete((int) $season->getId());
        }
    }

    /**
     * Makes a group a child of another one, starting at the parent.
     *
     * @param string $child  Child group.
     * @param string $parent Parent group.
     */
    #[When('/^ich die Gruppe "([^"]*)" als Untergruppe von "([^"]*)" zuordne$/')]
    public function iAddTheChildToTheParent(string $child, string $parent): void
    {
        $this->iLinkTheParent($parent, $child);
    }

    /**
     * Checks that the last request was rejected.
     */
    #[Then('/^wird nicht gespeichert$/')]
    public function nothingIsSaved(): void
    {
        if ($this->response()->getStatus() < 400) {
            throw new RuntimeException('Erwartet war eine Ablehnung, erhalten: ' . $this->response()->getStatus());
        }
    }

    /**
     * Tries to link a group with itself.
     *
     * @param string $name Group name.
     */
    #[When('/^ich die Gruppe "([^"]*)" sich selbst zuordnen will$/')]
    public function iLinkTheGroupWithItself(string $name): void
    {
        $this->iLinkTheParent($name, $name);
    }

    /**
     * Removes the link between two groups.
     *
     * @param string $child  Child group.
     * @param string $parent Parent group.
     */
    #[When('/^ich die Zuordnung von "([^"]*)" als Untergruppe von "([^"]*)" entferne$/')]
    public function iRemoveTheLink(string $child, string $parent): void
    {
        $this->response = $this->kernel->handle(Request::create(
            'DELETE',
            '/groups/' . $this->groupId($parent) . '/children/' . $this->groupId($child)
        ));
    }

    /**
     * Checks that a field is flagged in the validation errors.
     *
     * @param string $field Field name.
     */
    #[Then('/^wird das Feld "([^"]*)" markiert$/')]
    public function theFieldIsFlagged(string $field): void
    {
        if ($this->response()->getStatus() < 400) {
            throw new RuntimeException('Erwartet war eine Ablehnung');
        }
        if (!in_array($field, array_column($this->responseData()['errors'] ?? [], 'field'), true)) {
            throw new RuntimeException("Das Feld «{$field}» ist nicht markiert");
        }
    }

    /**
     * Checks the group list: a group with its direct parents and children.
     *
     * @param string $name     Group name.
     * @param string $parents  Comma separated names of the parents, «-» for none.
     * @param string $children Comma separated names of the children, «-» for none.
     */
    #[Then('/^zeigt die Gruppenliste bei "([^"]*)" die Obergruppen "([^"]*)" und die Untergruppen "([^"]*)"$/')]
    public function theGroupListShowsTheLinks(string $name, string $parents, string $children): void
    {
        $group = $this->groupFromList($name);
        $this->assertSameNames($parents, $this->groupNames($group['parentIds']));
        $this->assertSameNames($children, $this->groupNames($group['childIds']));
    }

    /**
     * Checks type and status of a group in the group list.
     *
     * @param string $name   Group name.
     * @param string $type   Group type.
     * @param string $status Status.
     */
    #[Then('/^zeigt die Gruppenliste bei "([^"]*)" die Art (TEAM|FUNCTIONARY|OTHER) und den Status (ACTIVE|INACTIVE)$/')]
    public function theGroupListShowsTypeAndStatus(string $name, string $type, string $status): void
    {
        $group = $this->groupFromList($name);
        if (($group['groupType'] ?? null) !== $type || ($group['status'] ?? null) !== $status) {
            throw new RuntimeException("Gruppe «{$name}»: erwartet {$type}/{$status}, erhalten {$group['groupType']}/{$group['status']}");
        }
    }

    /**
     * Filters the group list and checks the result.
     *
     * @param string $type   Group type.
     * @param string $status Status.
     * @param string $names  Comma separated expected names.
     */
    #[Then('/^zeigt die nach Art (TEAM|FUNCTIONARY|OTHER) und Status (ACTIVE|INACTIVE) gefilterte Gruppenliste genau "([^"]*)"$/')]
    public function theFilteredGroupListShows(string $type, string $status, string $names): void
    {
        $response = $this->kernel->handle(Request::create('GET', '/groups', [], ['groupType' => $type, 'status' => $status]));
        $this->assertSameNames($names, array_column($response->getData()['groups'] ?? [], 'name'));
    }

    /**
     * Checks that a group is a root of the tree (no parent groups).
     *
     * @param string $name Group name.
     */
    #[Then('/^ist die Gruppe "([^"]*)" eine Wurzelgruppe$/')]
    public function theGroupIsARoot(string $name): void
    {
        if ($this->groupFromList($name)['parentIds'] !== []) {
            throw new RuntimeException("Die Gruppe «{$name}» hat Obergruppen");
        }
    }

    /**
     * Returns the list entry of a group.
     *
     * @param string $name Group name.
     *
     * @return array<string, mixed> The entry.
     */
    private function groupFromList(string $name): array
    {
        $response = $this->kernel->handle(Request::create('GET', '/groups'));
        foreach ($response->getData()['groups'] ?? [] as $group) {
            if (($group['name'] ?? null) === $name) {
                return $group;
            }
        }

        throw new RuntimeException("Die Gruppe «{$name}» fehlt in der Gruppenliste");
    }

    /**
     * Turns group ids into names.
     *
     * @param array<int, string> $ids Group ids.
     *
     * @return array<int, string> The names.
     */
    private function groupNames(array $ids): array
    {
        $names = [];
        foreach ($this->groupDao->findAll() as $group) {
            if (in_array($group->getId(), $ids, true)) {
                $names[] = $group->getName();
            }
        }

        return $names;
    }

    /**
     * Compares a comma separated list of names with the actual names, order-free.
     *
     * @param string             $expected Comma separated names, «-» for none.
     * @param array<int, string> $actual   Actual names.
     */
    private function assertSameNames(string $expected, array $actual): void
    {
        $wanted = $expected === '-' ? [] : array_map('trim', explode(',', $expected));
        sort($wanted);
        sort($actual);
        if ($wanted !== $actual) {
            throw new RuntimeException(sprintf('Erwartet «%s», erhalten «%s»', implode(', ', $wanted), implode(', ', $actual)));
        }
    }

    /**
     * Loads the member list of a group through the API.
     *
     * @param string $group  Group name.
     * @param string $season Season name.
     * @param bool   $former Whether former members are included.
     *
     * @return array<int, array<string, mixed>> The members.
     */
    private function memberList(string $group, string $season, bool $former): array
    {
        $response = $this->kernel->handle(Request::create(
            'GET',
            '/groups/' . $this->groupId($group) . '/members',
            [],
            ['seasonId' => (string) $this->seasonId($season), 'includeFormer' => $former ? '1' : '0']
        ));

        return $response->getData()['members'] ?? [];
    }

    /**
     * Returns one cell of a member list row as text.
     *
     * @param array<string, mixed> $member Row of the member list.
     * @param string               $column Column name of the feature table.
     *
     * @return string The text.
     */
    private function cell(array $member, string $column): string
    {
        $value = match ($column) {
            'name'        => $member['displayName'],
            'role'        => $member['roleLabel'],
            'via'         => implode(', ', $member['via'] ?? []),
            'former'      => $member['former'] ? 'ja' : 'nein',
            default       => $member[$column] ?? '',
        };

        return (string) $value;
    }

    /**
     * Builds the changeable attributes of a membership from a table.
     *
     * @param TableNode $table  Attributes.
     * @param string    $season Season name for date tokens.
     *
     * @return array<string, mixed> The payload.
     */
    private function membershipPayload(TableNode $table, string $season): array
    {
        $payload = [];
        foreach ($table->getRowsHash() as $field => $value) {
            $value = $this->value($value);
            if ($field === 'season') {
                $payload['seasonId'] = $this->seasonId((string) $value);
                continue;
            }
            if ($field === 'exitDate' && is_string($value)) {
                $value = $this->date($value, $season);
            }
            $payload[$field] = $value;
        }

        return $payload;
    }

    /**
     * Turns a date token into a date.
     *
     * Understands «heute», «gestern», «morgen», «Saisonbeginn», «Saisonende»,
     * «vor dem Saisonbeginn», «nach dem Saisonende» (of the season given) and
     * plain dates (YYYY-MM-DD).
     *
     * @param string $token  Date token.
     * @param string $season Season name for the season based tokens.
     *
     * @return string The date as YYYY-MM-DD.
     */
    private function date(string $token, string $season): string
    {
        $token = trim($token);
        $day   = static fn (string $modifier): string => (new DateTimeImmutable($modifier))->format('Y-m-d');
        $found = $this->seasonDao->findByName($season);
        $shift = static fn (?DateTimeImmutable $date, string $by): string => ($date ?? new DateTimeImmutable('today'))
            ->modify($by)->format('Y-m-d');

        return match ($token) {
            'heute'                => $day('today'),
            'gestern'              => $day('yesterday'),
            'morgen'               => $day('tomorrow'),
            'Saisonbeginn'         => $shift($found?->getStartDate(), '+0 days'),
            'Saisonende'           => $shift($found?->getEndDate(), '+0 days'),
            'vor dem Saisonbeginn' => $shift($found?->getStartDate(), '-1 day'),
            'nach dem Saisonende'  => $shift($found?->getEndDate(), '+1 day'),
            default                => $token,
        };
    }

    // ---------------------------------------------------------------------
    // Sprint 2: Coach role, invitation link, basic access, own personal data
    // ---------------------------------------------------------------------

    /** @var array<string, string> Invitation tokens by display name of the person (latest one). */
    private array $invitationTokens = [];

    /** @var array<string, array<int, string>> Invitation tokens that were replaced by a newer one. */
    private array $replacedTokens = [];

    /**
     * Returns the role for its German label.
     *
     * @param string $label «Admin», «Geschäftsstelle», «Coach» or «Helferkoordinatorin».
     *
     * @return Role The role.
     */
    private static function roleOf(string $label): Role
    {
        return match ($label) {
            'Admin'  => Role::ADMIN,
            'Coach'  => Role::COACH,
            'Helferkoordinatorin' => Role::HELPER_COORDINATOR,
            'Finanzen' => Role::FINANCE,
            'Kommunikation' => Role::COMMUNICATION,
            default  => Role::OFFICE,
        };
    }

    /**
     * Remembers the invitation of the last response so that later steps can open its link.
     *
     * @param string $name Display name of the person the invitation is for.
     */
    private function rememberInvitation(string $name): void
    {
        $link = (string) ($this->responseData()['invitation']['link'] ?? '');
        if ($link === '' || !str_contains($link, '?invitation=')) {
            return;
        }
        if (isset($this->invitationTokens[$name])) {
            $this->replacedTokens[$name][] = $this->invitationTokens[$name];
        }
        $this->invitationTokens[$name] = substr($link, strpos($link, '?invitation=') + strlen('?invitation='));
    }

    /**
     * Returns the remembered invitation token of a person.
     *
     * @param string $name Display name of the person.
     *
     * @return string The token.
     */
    private function tokenOfInvitation(string $name): string
    {
        return $this->invitationTokens[$name] ?? throw new RuntimeException("Für «{$name}» gibt es keinen Einladungslink");
    }

    /**
     * Sends a request without login (a visitor who opened an invitation link).
     *
     * @param string               $path Path of the API.
     * @param array<string, mixed> $body Body of the request.
     *
     * @return Response The response.
     */
    private function asVisitor(string $path, array $body): Response
    {
        $kernel = $this->buildKernel($this->userDao, new Session($this->userDao));

        return $kernel->handle(Request::create('POST', $path, $body));
    }

    /**
     * Captures a person and remembers the invitation link that comes with it.
     *
     * @param string    $name  Display name of the person (for the later steps).
     * @param TableNode $table Attributes of the person.
     */
    #[When('/^ich "([^"]*)" mit folgenden Daten erfasse und den Einladungslink merke:$/')]
    public function iCreateThePersonAndRememberTheInvitation(string $name, TableNode $table): void
    {
        $this->iCreateThePerson($table);
        $this->rememberInvitation($name);
    }

    /**
     * Sends the invitation of a person by e-mail with the link that the client holds.
     *
     * @param string $name Display name of the person.
     * @param string $old  Non-empty to use an earlier, replaced link.
     */
    #[When('/^ich die Einladung von "([^"]*)" per E-Mail sende(?P<old> mit dem früheren Link)?$/')]
    public function iSendTheInvitationByMail(string $name, string $old = ''): void
    {
        $token = $old === '' ? $this->tokenOfInvitation($name) : ($this->replacedTokens[$name][0] ?? throw new RuntimeException('Kein früherer Link'));
        $this->response = $this->kernel->handle(Request::create(
            'POST',
            '/persons/' . $this->idOf($name) . '/invitation/send',
            ['link' => 'https://clubadmin.example/?invitation=' . $token]
        ));
    }

    /**
     * Checks that the capturing created an invitation that is valid for 48 hours.
     */
    #[Then('/^wird ein Einladungslink erzeugt, der 48 Stunden gültig ist$/')]
    public function anInvitationLinkIsCreated(): void
    {
        $invitation = $this->responseData()['invitation'] ?? null;
        if (!is_array($invitation) || !str_contains((string) ($invitation['link'] ?? ''), '?invitation=')) {
            throw new RuntimeException('Es wurde kein Einladungslink erzeugt');
        }
        $until = new DateTimeImmutable((string) ($invitation['validUntil'] ?? ''));
        $hours = ($until->getTimestamp() - time()) / 3600;
        if ($hours < 47.9 || $hours > 48.1) {
            throw new RuntimeException(sprintf('Der Link ist %.2f Stunden gültig, erwartet waren 48', $hours));
        }
    }

    /**
     * Checks that the response carries the invitation link in clear text.
     */
    #[Then('/^sehe ich den Einladungslink mit dem Ablaufzeitpunkt$/')]
    public function iSeeTheInvitationLink(): void
    {
        $invitation = $this->responseData()['invitation'] ?? [];
        if (($invitation['link'] ?? '') === '' || ($invitation['validUntil'] ?? '') === '') {
            throw new RuntimeException('Der Einladungslink oder sein Ablaufzeitpunkt fehlt');
        }
    }

    /**
     * Opens the invitation link of a person (as somebody who is not logged in).
     *
     * @param string $name Display name of the invited person.
     */
    #[When('/^ich den Einladungslink von "([^"]*)" öffne$/')]
    public function iOpenTheInvitationLink(string $name): void
    {
        $this->response = $this->asVisitor('/auth/invitation/check', ['token' => $this->tokenOfInvitation($name)]);
    }

    /**
     * Opens a link that is given as plain text, e.g. a made-up one.
     *
     * @param string $token The token.
     */
    #[When('/^ich den Einladungslink "([^"]*)" öffne$/')]
    public function iOpenALinkWithTheToken(string $token): void
    {
        $this->response = $this->asVisitor('/auth/invitation/check', ['token' => $token]);
    }

    /**
     * Checks that the last response has no invitation.
     */
    #[Then('/^enthält die Antwort keine Einladung$/')]
    public function theResponseHasNoInvitation(): void
    {
        if (array_key_exists('invitation', $this->responseData())) {
            throw new RuntimeException('Die Antwort enthält eine Einladung');
        }
    }

    /**
     * Counts the open invitations of a person.
     *
     * @param string $name  Display name of the person.
     * @param int    $count Expected number.
     */
    #[Then('/^hat "([^"]*)" genau (\d+) offenen Einladungslink$/')]
    public function thePersonHasOpenInvitations(string $name, int $count): void
    {
        $actual = $this->tokenDao->countOpen($this->idOf($name));
        if ($actual !== $count) {
            throw new RuntimeException("«{$name}» hat {$actual} offene Einladungslinks, erwartet waren {$count}");
        }
    }

    /**
     * Sets the password over the invitation link; on success the visitor is logged in.
     *
     * @param string      $name     Display name of the invited person.
     * @param string      $password The password.
     * @param string|null $repeat   The repetition; defaults to the password.
     * @param string|null $email    E-mail address for a person that has none.
     */
    #[When('/^ich über den Einladungslink von "(?P<name>[^"]*)" das Passwort "(?P<password>[^"]*)"(?: mit der Wiederholung "(?P<repeat>[^"]*)")?(?: und der E-Mail-Adresse "(?P<email>[^"]*)")? anlege$/')]
    public function iSetThePasswordWithTheInvitation(
        string $name,
        string $password,
        ?string $repeat = null,
        ?string $email = null,
    ): void {
        $body = [
            'token'          => $this->tokenOfInvitation($name),
            'password'       => $password,
            'passwordRepeat' => ($repeat === null || $repeat === '') ? $password : $repeat,
        ];
        if ($email !== null && $email !== '') {
            $body['email'] = $email;
        }
        $kernel         = $this->buildKernel($this->userDao, new Session($this->userDao));
        $this->response = $kernel->handle(Request::create('POST', '/auth/invitation/complete', $body));
        if ($this->response->getStatus() === 200) {
            $this->kernel = $kernel;
        }
    }

    /**
     * Makes an invitation older, e.g. so that it has expired.
     *
     * @param string $name  Display name of the invited person.
     * @param int    $hours Age in hours.
     */
    #[Given('/^der Einladungslink von "([^"]*)" ist (\d+) Stunden alt$/')]
    public function theInvitationIsHoursOld(string $name, int $hours): void
    {
        $this->tokenDao->age($this->idOf($name), $hours);
    }

    /**
     * Checks the state of an invitation link.
     *
     * @param string $name   Display name of the invited person.
     * @param string $state  «gültig», «abgelaufen», «verwendet» or «ungültig».
     */
    #[Then('/^ist der Einladungslink von "([^"]*)" (gültig|abgelaufen|verwendet|ungültig)$/')]
    public function theInvitationHasState(string $name, string $state): void
    {
        $this->assertTokenState($this->tokenOfInvitation($name), $state, "Einladungslink von «{$name}»");
    }

    /**
     * Checks that an earlier link of a person no longer works.
     *
     * @param string $name Display name of the invited person.
     */
    #[Then('/^ist der frühere Einladungslink von "([^"]*)" ungültig$/')]
    public function theEarlierInvitationIsInvalid(string $name): void
    {
        $earlier = $this->replacedTokens[$name] ?? [];
        if ($earlier === []) {
            throw new RuntimeException("Für «{$name}» gibt es keinen früheren Einladungslink");
        }
        foreach ($earlier as $token) {
            $this->assertTokenState($token, 'ungültig', "Früherer Einladungslink von «{$name}»");
        }
    }

    /**
     * Compares the state of a token with the expectation.
     *
     * @param string $token    The token.
     * @param string $expected «gültig», «abgelaufen», «verwendet» or «ungültig».
     * @param string $label    Description for the message.
     */
    private function assertTokenState(string $token, string $expected, string $label): void
    {
        $status = (string) ($this->asVisitor('/auth/invitation/check', ['token' => $token])->getData()['status'] ?? '');
        $map    = ['gültig' => 'valid', 'abgelaufen' => 'expired', 'verwendet' => 'used', 'ungültig' => 'invalid'];
        if ($status !== $map[$expected]) {
            throw new RuntimeException("{$label}: erwartet «{$expected}», erhalten «{$status}»");
        }
    }

    /**
     * Checks what the check of an invitation link reports.
     *
     * @param string $state «gültig», «abgelaufen», «verwendet» or «ungültig».
     */
    #[Then('/^meldet die Prüfung des Links, dass er (gültig|abgelaufen|verwendet|ungültig) ist$/')]
    public function theCheckReports(string $state): void
    {
        $map    = ['gültig' => 'valid', 'abgelaufen' => 'expired', 'verwendet' => 'used', 'ungültig' => 'invalid'];
        $status = (string) ($this->responseData()['status'] ?? '');
        if ($status !== $map[$state]) {
            throw new RuntimeException("Der Link ist «{$status}», erwartet war «{$map[$state]}»");
        }
    }

    /**
     * Asks for a new invitation link of a person.
     *
     * @param string $name Display name of the person.
     */
    #[When('/^ich für "([^"]*)" einen neuen Einladungslink erzeuge$/')]
    public function iCreateANewInvitationLink(string $name): void
    {
        $this->response = $this->kernel->handle(Request::create('POST', '/persons/' . $this->idOf($name) . '/invitation'));
        $this->rememberInvitation($name);
    }

    /**
     * Reads the status of the invitation of a person.
     *
     * @param string $name Display name of the person.
     */
    #[When('/^ich den Status der Einladung von "([^"]*)" abrufe$/')]
    public function iReadTheInvitationStatus(string $name): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/persons/' . $this->idOf($name) . '/invitation'));
    }

    /**
     * Checks that a request was refused with a status.
     *
     * @param int $status Expected HTTP status.
     */
    #[Then('/^erhalte ich keinen Zugriff \((\d{3}) [A-Za-z ]+\)$/')]
    public function iGetNoAccess(int $status): void
    {
        if ($this->response()->getStatus() !== $status) {
            throw new RuntimeException(sprintf('Erwartet war %d, erhalten %d', $status, $this->response()->getStatus()));
        }
    }

    /**
     * Checks that the link of an invitation shows up nowhere but right after it was created.
     *
     * @param string $name Display name of the person.
     */
    #[Then('/^erscheint der Einladungslink von "([^"]*)" nicht in der Personenliste, nicht bei der Person und nicht im Status$/')]
    public function theInvitationLinkIsNotShownAgain(string $name): void
    {
        $token = $this->tokenOfInvitation($name);
        $id    = $this->idOf($name);
        foreach (['/persons', '/persons/' . $id, '/persons/' . $id . '/invitation'] as $path) {
            $json = json_encode($this->kernel->handle(Request::create('GET', $path))->getData(), JSON_UNESCAPED_UNICODE);
            if (str_contains((string) $json, $token)) {
                throw new RuntimeException("Der Einladungslink steht in der Antwort von {$path}");
            }
        }
    }

    /**
     * Checks the status of the invitation of the last response.
     *
     * @param string $state «gültig», «abgelaufen», «verwendet» or «keine».
     */
    #[Then('/^ist die Einladung (gültig|abgelaufen|verwendet|nicht vorhanden)$/')]
    public function theInvitationStatusIs(string $state): void
    {
        $map    = ['gültig' => 'valid', 'abgelaufen' => 'expired', 'verwendet' => 'used', 'nicht vorhanden' => 'none'];
        $status = (string) ($this->responseData()['invitation']['status'] ?? '');
        if ($status !== $map[$state]) {
            throw new RuntimeException("Status der Einladung: erwartet «{$map[$state]}», erhalten «{$status}»");
        }
    }

    /**
     * Logs a person in who has a password but no role (basic access). An existing person is reused.
     *
     * @param string      $name  Display name of the person.
     * @param string|null $email E-mail address of a new person (default: derived from the name).
     */
    #[Given('/^ich bin als "(?P<name>[^"]*)"(?: mit der E-Mail-Adresse "(?P<email>[^"]*)")? ohne Rolle angemeldet$/')]
    public function iAmLoggedInWithoutARole(string $name, ?string $email = null): void
    {
        $this->loginWithoutARole($name, $email, true);
    }

    /**
     * Logs in a person without a role whose profile lacks the mandatory data (birth date and phone number).
     *
     * @param string $name Display name of the person; a new person gets neither birth date nor phone number.
     */
    #[Given('/^ich bin als "(?P<name>[^"]*)" ohne Rolle und mit unvollständigem Profil angemeldet$/')]
    public function iAmLoggedInWithoutARoleAndWithAnIncompleteProfile(string $name): void
    {
        $this->loginWithoutARole($name, null, false);
    }

    /**
     * Logs in a person without a role; a new person is created when the name is unknown.
     *
     * @param string      $name     Display name of the person.
     * @param string|null $email    E-mail address of a new person (default: derived from the name).
     * @param bool        $complete True to complete the mandatory profile data (birth date, phone number) that is missing.
     */
    private function loginWithoutARole(string $name, ?string $email, bool $complete): void
    {
        try {
            $person = $this->personDao->find($this->idOf($name));
        } catch (RuntimeException) {
            $parts  = explode(' ', $name, 2);
            $person = \Clubhuesli\Model\NaturalPerson::fromArray([
                'firstName' => $parts[0],
                'lastName'  => $parts[1] ?? 'Muster',
                'email'     => $email !== null && $email !== ''
                    ? $email
                    : mb_strtolower($parts[0] . '.' . ($parts[1] ?? 'muster')) . '@example.org',
            ]);
            $this->personDao->save($person);
        }
        if ($complete && $person instanceof \Clubhuesli\Model\NaturalPerson
            && ($person->getBirthDate() === null || $person->getPhone() === null)) {
            if ($person->getBirthDate() === null) {
                $person->setBirthDate('1990-01-01');
            }
            if ($person->getPhone() === null) {
                $person->setPhone('079 123 45 67');
            }
            $this->personDao->save($person);
        }

        $userDao = $this->newUserDao();
        $user    = $userDao->addForPerson($person, 'geheimes-pw-1234');
        $session = new Session($userDao);
        $session->login($user);

        $this->userDao = $userDao;
        $this->kernel  = $this->buildKernel($userDao, $session);
    }

    /**
     * Stores a minor team member whose guardians are stored as well (without the E-Mail-Adresse for a guardian listed with «ohne Adresse»).
     *
     * @param string $child     Display name of the minor.
     * @param string $guardians Display names of the guardians, separated by « und ».
     */
    #[Given('/^die minderjährige Person "([^"]*)" hat die erziehungsberechtigten Personen "([^"]*)"$/')]
    public function theMinorHasGuardians(string $child, string $guardians): void
    {
        $linked = [];
        foreach (explode(' und ', $guardians) as $name) {
            $parts    = explode(' ', $name, 2);
            $guardian = \Clubhuesli\Model\NaturalPerson::fromArray([
                'firstName' => $parts[0], 'lastName' => $parts[1] ?? 'Muster',
                'email'     => mb_strtolower($parts[0] . '.' . ($parts[1] ?? 'muster')) . '@example.org',
                'birthDate' => (new DateTimeImmutable('today'))->modify('-45 years')->format('Y-m-d'),
            ]);
            $this->personDao->save($guardian);
            $linked[(string) $guardian->getId()] = $guardian;
        }
        $parts = explode(' ', $child, 2);
        $minor = \Clubhuesli\Model\TeamMember::fromArray([
            'firstName' => $parts[0], 'lastName' => $parts[1] ?? 'Muster',
            'email'     => mb_strtolower($parts[0] . '.' . ($parts[1] ?? 'muster')) . '@example.org',
            'birthDate' => (new DateTimeImmutable('today'))->modify('-12 years')->format('Y-m-d'),
            'teamMember' => true,
        ]);
        $minor->setGuardians($linked);
        $this->personDao->save($minor);
    }

    /**
     * Logs in a person that has no password (an admin with a passkey): the login by passkey was some minutes ago.
     *
     * @param string      $name    Display name of the person.
     * @param string|null $minutes Minutes since the login (default: just now).
     */
    #[Given('/^ich bin als "(?P<name>[^"]*)" ohne Passwort mit Passkey angemeldet(?: vor (?P<minutes>\d+) Minuten)?$/')]
    public function iAmLoggedInWithPasskeyOnly(string $name, ?string $minutes = null): void
    {
        $parts  = explode(' ', $name, 2);
        $person = \Clubhuesli\Model\NaturalPerson::fromArray([
            'firstName' => $parts[0],
            'lastName'  => $parts[1] ?? 'Muster',
            'email'     => mb_strtolower($parts[0] . '.' . ($parts[1] ?? 'muster')) . '@example.org',
            'birthDate' => '1990-01-01',
        ]);
        $this->personDao->save($person);

        $userDao = $this->newUserDao();
        $user    = $userDao->addForPerson($person, '', Role::ADMIN);
        $session = new Session($userDao);
        $session->login($user, Session::METHOD_PASSKEY, time() - ((int) $minutes) * 60);

        $this->userDao = $userDao;
        $this->kernel  = $this->buildKernel($userDao, $session);
    }

    /**
     * Logs in a coach of a team: a new person is assigned to the team as COACH in the current
     * season (by the account that is logged in so far), then the person logs in with the role Coach.
     *
     * @param string      $group Name of the team the person coaches.
     * @param string|null $name  Display name of the coach (default: Carla Coach).
     */
    #[Given('/^ich bin als Coach(?: "(?P<name>[^"]*)")? des Teams "(?P<group>[^"]*)" angemeldet$/')]
    public function iAmLoggedInAsCoachOfTeam(string $group, ?string $name = null): void
    {
        $this->logInAsTeamMember($group, 'COACH', $name !== null && $name !== '' ? $name : 'Carla Coach', Role::COACH);
    }

    /**
     * Logs in a player of a team (an account without role).
     *
     * @param string $group Name of the team.
     */
    #[Given('/^ich bin als Spielerin des Teams "([^"]*)" angemeldet$/')]
    public function iAmLoggedInAsPlayerOfTeam(string $group): void
    {
        $this->logInAsTeamMember($group, 'PLAYER', 'Paula Spieler', null);
    }

    /**
     * Creates a person, assigns it to a team in the current season and logs it in.
     *
     * @param string    $group Name of the team.
     * @param string    $role  PLAYER or COACH.
     * @param string    $name  Display name «First Last».
     * @param Role|null $login Role of the account; null for an account without role.
     */
    private function logInAsTeamMember(string $group, string $role, string $name, ?Role $login): void
    {
        [$first, $last] = explode(' ', $name, 2) + [1 => 'Muster'];
        $this->response = $this->kernel->handle(Request::create('POST', '/persons', [
            'personType' => 'NATURAL',
            'teamMember' => true,
            'firstName'  => $first,
            'lastName'   => $last,
            'email'      => mb_strtolower($first . '.' . $last) . '@example.org',
            'birthDate'  => (new \DateTimeImmutable('-30 years'))->format('Y-m-d'),
        ]));
        $this->thePersonIsSaved();
        $person = $this->personDao->find($this->idOf($name));
        $this->iAssignThePerson($name, $group, 'Aktuell', $role);
        $this->theRecordIsSaved();

        $userDao = $this->newUserDao();
        $user    = $userDao->addForPerson($person, 'geheimes-pw-1234', $login === null ? [] : $login);
        $session = new Session($userDao);
        $session->login($user);

        $this->userDao = $userDao;
        $this->kernel  = $this->buildKernel($userDao, $session);
    }

    /**
     * Opens the list of the teams.
     */
    #[When('/^ich die Teamlisten aufrufe$/')]
    public function iOpenTheTeamLists(): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/groups', [], ['groupType' => 'TEAM']));
    }

    /**
     * Checks which team lists are offered.
     *
     * @param string $names Comma separated team names.
     */
    #[Then('/^sehe ich nur die Teamliste "([^"]*)"$/')]
    public function iSeeOnlyTheTeamList(string $names): void
    {
        $actual = array_column($this->responseData()['groups'] ?? [], 'name');
        $wanted = array_map('trim', explode(',', $names));
        sort($actual);
        sort($wanted);
        if ($wanted !== $actual) {
            throw new RuntimeException(sprintf('Erwartet «%s», erhalten «%s»', implode(', ', $wanted), implode(', ', $actual)));
        }
    }

    /**
     * Tries to open the member list of a team in the current season.
     *
     * @param string $group Name of the team.
     */
    #[When('/^ich versuche, die Teamliste "([^"]*)" zu öffnen$/')]
    public function iTryToOpenTheTeamList(string $group): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/groups/' . $this->groupId($group) . '/members'));
    }

    /**
     * Changes own personal data.
     *
     * @param TableNode $table Fields to change (firstName, lastName, phone, address, ...).
     */
    #[When('/^ich meine Personalien wie folgt ändere:$/')]
    public function iChangeMyPersonalData(TableNode $table): void
    {
        $this->response = $this->kernel->handle(Request::create(
            'PUT',
            '/me/profile',
            $this->payload($table) + ['currentPassword' => 'geheimes-pw-1234']
        ));
    }

    /**
     * Changes own personal data without any confirmation.
     *
     * @param TableNode $table Fields to change.
     */
    #[When('/^ich meine Personalien ohne Bestätigung wie folgt ändere:$/')]
    public function iChangeMyPersonalDataWithoutConfirmation(TableNode $table): void
    {
        $this->response = $this->kernel->handle(Request::create('PUT', '/me/profile', $this->payload($table)));
    }

    /**
     * Changes own personal data and confirms with a given password.
     *
     * @param string    $password Password sent as confirmation.
     * @param TableNode $table    Fields to change.
     */
    #[When('/^ich meine Personalien mit dem Passwort "([^"]*)" wie folgt ändere:$/')]
    public function iChangeMyPersonalDataWithPassword(string $password, TableNode $table): void
    {
        $this->response = $this->kernel->handle(Request::create(
            'PUT',
            '/me/profile',
            $this->payload($table) + ['currentPassword' => $password]
        ));
    }

    /**
     * Sets a password for an account that has none (confirmed by a fresh login by passkey).
     *
     * @param string $new New password.
     */
    #[When('/^ich ohne bisheriges Passwort das Passwort "([^"]*)" setze$/')]
    public function iSetAPasswordWithoutACurrentOne(string $new): void
    {
        $this->response = $this->kernel->handle(Request::create(
            'PUT',
            '/me/password',
            ['newPassword' => $new, 'newPasswordRepeat' => $new]
        ));
    }

    /**
     * Checks a value of the data the person sees but cannot change (birth date, person number, J+S number, photo consent).
     *
     * @param string $field Field.
     * @param string $value Expected value.
     */
    #[Then('/^zeigt das Profil bei den weiteren Angaben das Feld "([^"]*)" als "([^"]*)"$/')]
    public function theProfileShowsDetail(string $field, string $value): void
    {
        $details = $this->kernel->handle(Request::create('GET', '/me/profile'))->getData()['profile']['details'] ?? [];
        $actual  = $details[$field] ?? '';
        $actual  = is_bool($actual) ? ($actual ? 'ja' : 'nein') : (string) $actual;
        if ($actual !== $value) {
            throw new RuntimeException("Weitere Angaben, {$field}: erwartet «{$value}», erhalten «{$actual}»");
        }
    }

    /**
     * Checks that the profile does not show a field at all (AHV number, note).
     *
     * @param string $field Field.
     */
    #[Then('/^zeigt das Profil das Feld "([^"]*)" nicht$/')]
    public function theProfileHidesField(string $field): void
    {
        $json = json_encode($this->kernel->handle(Request::create('GET', '/me/profile'))->getData(), JSON_UNESCAPED_UNICODE);
        if (str_contains((string) $json, '"' . $field . '"')) {
            throw new RuntimeException("Das Profil enthält das Feld «{$field}»");
        }
    }

    /**
     * Checks that the profile does not deliver a value anywhere.
     *
     * @param string $value The value.
     */
    #[Then('/^enthält das Profil den Wert "([^"]*)" nicht$/')]
    public function theProfileDoesNotContain(string $value): void
    {
        $json = json_encode($this->kernel->handle(Request::create('GET', '/me/profile'))->getData(), JSON_UNESCAPED_UNICODE);
        if (str_contains((string) $json, $value)) {
            throw new RuntimeException("Das Profil enthält «{$value}»");
        }
    }

    /**
     * Checks a value of the personal data in the profile.
     *
     * @param string $field Field (firstName, lastName, phone, ...).
     * @param string $value Expected value.
     */
    #[Then('/^zeigt das Profil bei den Personalien das Feld "([^"]*)" als "([^"]*)"$/')]
    public function theProfileShowsPersonalData(string $field, string $value): void
    {
        $profile = $this->kernel->handle(Request::create('GET', '/me/profile'))->getData()['profile'] ?? [];
        $actual  = $field === 'firstName' || $field === 'lastName'
            ? (string) ($profile[$field] ?? '')
            : (string) ($profile['personal'][$field] ?? '');
        if ($actual !== $value) {
            throw new RuntimeException("Profil, {$field}: erwartet «{$value}», erhalten «{$actual}»");
        }
    }

    /**
     * Checks that the office sees the changed personal data (it is the same record).
     *
     * @param string $name  Display name of the person as the office sees it.
     * @param string $field Field.
     * @param string $value Expected value.
     */
    #[Then('/^hat der Personen-Datensatz von "([^"]*)" bei "([^"]*)" den Wert "([^"]*)"$/')]
    public function thePersonRecordHasTheValue(string $name, string $field, string $value): void
    {
        $person = $this->personDao->find($this->idOf($name));
        $actual = (string) ($person?->toArray()[$field] ?? '');
        if ($actual !== $value) {
            throw new RuntimeException("Datensatz von «{$name}», {$field}: erwartet «{$value}», erhalten «{$actual}»");
        }
    }

    /**
     * Reads the own memberships of the current season.
     */
    #[When('/^ich meine Gruppenzuordnungen abrufe$/')]
    public function iReadMyMemberships(): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/me/memberships'));
    }

    /**
     * Checks the own memberships.
     *
     * @param TableNode $table Expected rows (groupName, role).
     */
    #[Then('/^zeigen meine Gruppenzuordnungen:$/')]
    public function myMembershipsShow(TableNode $table): void
    {
        $actual = array_map(
            static fn (array $row): string => $row['groupName'] . ' / ' . $row['role'],
            $this->responseData()['memberships'] ?? []
        );
        $expected = array_map(static fn (array $row): string => $row['groupName'] . ' / ' . $row['role'], $table->getHash());
        sort($actual);
        sort($expected);
        if ($actual !== $expected) {
            throw new RuntimeException('Zuordnungen: erwartet «' . implode(', ', $expected) . '», erhalten «' . implode(', ', $actual) . '»');
        }
    }

    /**
     * Tries to change a group assignment, which only the office may do.
     */
    #[When('/^ich versuche, eine Gruppenzuordnung zu ändern$/')]
    public function iTryToChangeAMembership(): void
    {
        $this->response = $this->kernel->handle(Request::create('PUT', '/memberships/1', ['role' => 'COACH']));
    }

    /**
     * Tries to use a function for other persons: the list of all persons.
     */
    #[When('/^ich versuche, die Personenliste abzurufen$/')]
    public function iTryToReadThePersonList(): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/persons'));
    }

    /**
     * Tries to delete a person as the logged-in account.
     *
     * @param string $name Display name of the person.
     */
    #[When('/^ich versuche, die Person "([^"]*)" zu löschen$/')]
    public function iTryToDeleteThePerson(string $name): void
    {
        $this->response = $this->kernel->handle(Request::create('DELETE', '/persons/' . $this->idOf($name)));
    }

    /**
     * Opens a person as the logged-in account.
     *
     * @param string $name Display name of the person.
     */
    #[When('/^ich versuche, die Person "([^"]*)" zu öffnen$/')]
    public function iTryToOpenThePerson(string $name): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/persons/' . $this->idOf($name)));
    }

    /**
     * Logs in and reports the account (without role).
     */
    #[Then('/^hat das Konto keine Rolle$/')]
    public function theAccountHasNoRole(): void
    {
        if (($this->responseData()['user']['roles'] ?? null) !== []) {
            throw new RuntimeException('Das Konto hat eine Rolle');
        }
    }

    /**
     * Checks the next login step reported by the last response.
     *
     * @param string $role German label of the expected role (empty list means none).
     */
    #[Then('/^kann die Rolle "(Admin|Geschäftsstelle|Coach|Helferkoordinatorin|Finanzen)" vergeben werden$/')]
    public function theRoleCanBeAssigned(string $role): void
    {
        $values = array_column($this->responseData()['availableRoles'] ?? [], 'value');
        if (!in_array(self::roleOf($role)->value, $values, true)) {
            throw new RuntimeException("Die Rolle «{$role}» ist nicht verfügbar");
        }
    }

    // ---------------------------------------------------------------------
    // Sprint 3: trainings and matches of a team
    // ---------------------------------------------------------------------

    /**
     * Resolves a relative day such as «in 7 Tagen», «vor 2 Tagen», «heute», «gestern» or «morgen»,
     * optionally followed by a time («in 6 Tagen 18:00»). Anything else is returned as it is.
     *
     * @param string $token The text of the feature file.
     *
     * @return string The day `YYYY-MM-DD`, with ` HH:MM` when a time was given.
     */
    private function eventDay(string $token): string
    {
        $token = trim($token);
        $time  = '';
        if (preg_match('/^(.*?)\s+(\d{2}:\d{2})$/', $token, $m) === 1 && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $token)) {
            [$token, $time] = [$m[1], ' ' . $m[2]];
        }
        $day = match (true) {
            $token === 'heute'   => new \DateTimeImmutable('today'),
            $token === 'gestern' => new \DateTimeImmutable('yesterday'),
            $token === 'morgen'  => new \DateTimeImmutable('tomorrow'),
            preg_match('/^in (\d+) Tagen$/', $token, $m) === 1  => (new \DateTimeImmutable('today'))->modify('+' . $m[1] . ' days'),
            preg_match('/^vor (\d+) Tagen$/', $token, $m) === 1 => (new \DateTimeImmutable('today'))->modify('-' . $m[1] . ' days'),
            default => null,
        };

        return ($day === null ? $token : $day->format('Y-m-d')) . $time;
    }

    /**
     * Turns the table of an event into the payload of the API.
     *
     * @param TableNode $table Attributes (`date`, `deadline` and `repeatUntil` may be relative days).
     *
     * @return array<string, mixed> The payload.
     */
    private function eventPayload(TableNode $table): array
    {
        $payload = [];
        foreach ($table->getRowsHash() as $field => $value) {
            $payload[$field] = in_array($field, ['date', 'deadline', 'repeatUntil'], true) ? $this->eventDay($value) : $value;
            if ($field === 'home') {
                $payload[$field] = $value === 'ja';
            }
        }

        return $payload;
    }

    /**
     * Creates an event through the API.
     *
     * @param string    $team  Name of the team.
     * @param string    $kind  «Training» or «Match».
     * @param TableNode $table Attributes of the event.
     */
    #[When('/^ich im Team "([^"]*)" ein(?:en)? (Training|Match|Anlass) erstelle mit:$/')]
    public function iCreateAnEvent(string $team, string $kind, TableNode $table): void
    {
        $this->response = $this->kernel->handle(Request::create(
            'POST',
            '/teams/' . $this->groupId($team) . '/events',
            ['kind' => strtolower($kind)] + $this->eventPayload($table)
        ));
    }

    /**
     * Stores an event directly (test data, no permission check).
     *
     * @param string $team  Name of the team.
     * @param string $kind  «Training» or «Match».
     * @param string $title Title of the event.
     * @param string $day   Relative day, e.g. «in 7 Tagen» or «vor 3 Tagen».
     */
    #[Given('/^im Team "(?P<team>[^"]*)" gibt es ein (?P<kind>Training|Match) "(?P<title>[^"]*)" (?P<day>in \d+ Tagen|vor \d+ Tagen|heute)(?: mit Anmeldeschluss (?P<deadline>.+))?$/')]
    public function anEventExists(string $team, string $kind, string $title, string $day, ?string $deadline = null): void
    {
        $event = new \Clubhuesli\Model\TeamEvent();
        $event->setTeamId($this->groupId($team));
        $event->setKind(\Clubhuesli\Model\EventKind::from(strtolower($kind)));
        $event->fillFromArray([
            'title' => $title, 'date' => $this->eventDay($day), 'startTime' => '18:00', 'endTime' => '19:30',
            'location' => 'Sportplatz Nord', 'opponent' => $kind === 'Match' ? 'FC Gegner' : null, 'home' => $kind === 'Match' ? true : null,
        ]);
        $event->setDeadline($deadline !== null && $deadline !== '' ? $this->eventDay($deadline) : $event->defaultDeadline());
        $this->eventDao->save($event);
    }

    /**
     * Looks up the id of an event by its title (and optionally its day).
     *
     * @param string      $title Title of the event.
     * @param string|null $day   Relative day when the title is not unique (series).
     *
     * @return string The id.
     */
    private function eventIdOf(string $title, ?string $day = null): string
    {
        foreach ($this->groupDao->findAll() as $group) {
            foreach ($this->eventDao->findByTeam((string) $group->getId()) as $event) {
                if ($event->getTitle() === $title && ($day === null || $event->getDate() === $this->eventDay($day))) {
                    return (string) $event->getId();
                }
            }
        }

        throw new RuntimeException("Der Termin «{$title}» ist nicht erfasst");
    }

    /**
     * Changes an event.
     *
     * @param string      $title Title of the event.
     * @param TableNode   $table Fields to change.
     * @param string|null $day   Day of the event, when the title is not unique.
     */
    #[When('/^ich den Termin "(?P<title>[^"]*)"(?: vom (?P<day>[^:]*?))? mit folgenden Daten ändere:$/')]
    public function iChangeTheEvent(string $title, TableNode $table, ?string $day = null): void
    {
        $this->response = $this->kernel->handle(Request::create(
            'PATCH',
            '/events/' . $this->eventIdOf($title, $day !== '' ? $day : null),
            $this->eventPayload($table)
        ));
    }

    /**
     * Cancels an event.
     *
     * @param string      $title Title of the event.
     * @param string|null $day   Day of the event, when the title is not unique.
     */
    #[When('/^ich den Termin "(?P<title>[^"]*)"(?: vom (?P<day>[^"]*?))? absage$/')]
    public function iCancelTheEvent(string $title, ?string $day = null): void
    {
        $this->response = $this->kernel->handle(Request::create(
            'POST',
            '/events/' . $this->eventIdOf($title, $day !== '' ? $day : null) . '/cancel'
        ));
    }

    /**
     * Deletes an event.
     *
     * @param string      $title Title of the event.
     * @param string|null $day   Day of the event, when the title is not unique.
     */
    #[When('/^ich den Termin "(?P<title>[^"]*)"(?: vom (?P<day>[^"]*?))? lösche$/')]
    public function iDeleteTheEvent(string $title, ?string $day = null): void
    {
        $this->response = $this->kernel->handle(Request::create(
            'DELETE',
            '/events/' . $this->eventIdOf($title, $day !== '' ? $day : null)
        ));
    }

    /**
     * Changes an event and all following events of its series.
     *
     * @param string      $title Title of the event.
     * @param TableNode   $table Fields to change.
     * @param string|null $day   Day of the first event to change, when the title is not unique.
     */
    #[When('/^ich den Termin "(?P<title>[^"]*)"(?: vom (?P<day>[^:]*?))? mit folgenden Daten ändere \(diesen und alle folgenden\):$/')]
    public function iChangeTheEventAndTheFollowing(string $title, TableNode $table, ?string $day = null): void
    {
        $this->response = $this->kernel->handle(Request::create(
            'PATCH',
            '/events/' . $this->eventIdOf($title, $day !== '' ? $day : null),
            $this->eventPayload($table),
            ['scope' => 'folgende']
        ));
    }

    /**
     * Cancels an event and all following events of its series.
     *
     * @param string      $title Title of the event.
     * @param string|null $day   Day of the first event to cancel, when the title is not unique.
     */
    #[When('/^ich den Termin "(?P<title>[^"]*)"(?: vom (?P<day>[^"]*?))? absage \(diesen und alle folgenden\)$/')]
    public function iCancelTheEventAndTheFollowing(string $title, ?string $day = null): void
    {
        $this->response = $this->kernel->handle(Request::create(
            'POST',
            '/events/' . $this->eventIdOf($title, $day !== '' ? $day : null) . '/cancel',
            [],
            ['scope' => 'folgende']
        ));
    }

    /**
     * Deletes an event and all following events of its series.
     *
     * @param string      $title Title of the event.
     * @param string|null $day   Day of the first event to delete, when the title is not unique.
     */
    #[When('/^ich den Termin "(?P<title>[^"]*)"(?: vom (?P<day>[^"]*?))? lösche \(diesen und alle folgenden\)$/')]
    public function iDeleteTheEventAndTheFollowing(string $title, ?string $day = null): void
    {
        $this->response = $this->kernel->handle(Request::create(
            'DELETE',
            '/events/' . $this->eventIdOf($title, $day !== '' ? $day : null),
            [],
            ['scope' => 'folgende']
        ));
    }

    /**
     * Opens the calendar of a team.
     *
     * @param string $team Name of the team.
     */
    #[When('/^ich den Kalender des Teams "([^"]*)" öffne$/')]
    public function iOpenTheCalendar(string $team): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/teams/' . $this->groupId($team) . '/events'));
    }

    /**
     * Loads the calendar of a team as the logged-in person sees it.
     *
     * @param string $team Name of the team.
     *
     * @return array<int, array<string, mixed>> The events.
     */
    private function calendar(string $team): array
    {
        $response = $this->kernel->handle(Request::create('GET', '/teams/' . $this->groupId($team) . '/events'));
        if ($response->getStatus() !== 200) {
            throw new RuntimeException('Der Kalender konnte nicht geladen werden: ' . $response->getStatus());
        }

        return $response->getData()['events'] ?? [];
    }

    /**
     * Checks the calendar of a team row by row (chronological order); only the given columns are compared.
     *
     * @param string    $team     Name of the team.
     * @param TableNode $expected Expected rows (title, art, date, startTime, endTime, location, status, opponent, home, deadline).
     */
    #[Then('/^zeigt der Kalender des Teams "([^"]*)":$/')]
    public function theCalendarShows(string $team, TableNode $expected): void
    {
        $events = $this->calendar($team);
        $rows   = $expected->getHash();
        if (count($events) !== count($rows)) {
            throw new RuntimeException(sprintf(
                'Der Kalender enthält %d Termine (%s), erwartet %d',
                count($events),
                implode(', ', array_map(static fn (array $e): string => $e['date'] . ' ' . $e['title'], $events)),
                count($rows)
            ));
        }
        foreach ($rows as $index => $row) {
            foreach ($row as $column => $value) {
                $actual = $events[$index][$column] ?? null;
                $actual = is_bool($actual) ? ($actual ? 'ja' : 'nein') : (string) $actual;
                if (in_array($column, ['date', 'deadline'], true)) {
                    $value = $this->eventDay($value);
                }
                if ($actual !== $value) {
                    throw new RuntimeException(sprintf('Zeile %d, Spalte «%s»: erwartet «%s», erhalten «%s»', $index + 1, $column, $value, $actual));
                }
            }
        }
    }

    /**
     * Creates an event for a group through the API (admin and Geschäftsstelle).
     *
     * @param string    $group Name of the group.
     * @param TableNode $table Attributes of the event.
     */
    #[When('/^ich in der Gruppe "([^"]*)" einen Termin erstelle mit:$/')]
    public function iCreateAGroupEvent(string $group, TableNode $table): void
    {
        $this->response = $this->kernel->handle(Request::create(
            'POST',
            '/groups/' . $this->groupId($group) . '/events',
            $this->eventPayload($table)
        ));
    }

    /**
     * Stores an event of a group directly (test data, no permission check).
     *
     * @param string $group Name of the group.
     * @param string $title Title of the event.
     * @param string $day   Relative day.
     */
    #[Given('/^in der Gruppe "(?P<group>[^"]*)" gibt es einen Termin "(?P<title>[^"]*)" (?P<day>in \d+ Tagen|vor \d+ Tagen|heute)$/')]
    public function aGroupEventExists(string $group, string $title, string $day): void
    {
        $event = new \Clubhuesli\Model\TeamEvent();
        $event->setTeamId($this->groupId($group));
        $event->setKind(\Clubhuesli\Model\EventKind::EVENT);
        $event->fillFromArray([
            'title' => $title, 'date' => $this->eventDay($day), 'startTime' => '19:00', 'endTime' => '21:00',
            'location' => 'Vereinslokal',
        ]);
        $event->setDeadline($event->defaultDeadline());
        $this->eventDao->save($event);
    }

    /**
     * Checks the events of a group as admin or Geschäftsstelle read them.
     *
     * @param string    $group    Name of the group.
     * @param TableNode $expected Expected rows (title, art, date, status, ...).
     */
    #[Then('/^zeigt der Kalender der Gruppe "([^"]*)":$/')]
    public function theGroupCalendarShows(string $group, TableNode $expected): void
    {
        $response = $this->kernel->handle(Request::create('GET', '/groups/' . $this->groupId($group) . '/events'));
        if ($response->getStatus() !== 200) {
            throw new RuntimeException('Der Kalender konnte nicht geladen werden: ' . $response->getStatus());
        }
        $events = $response->getData()['events'] ?? [];
        $rows   = $expected->getHash();
        if (count($events) !== count($rows)) {
            throw new RuntimeException(sprintf(
                'Der Kalender enthält %d Termine (%s), erwartet %d',
                count($events),
                implode(', ', array_map(static fn (array $e): string => $e['date'] . ' ' . $e['title'], $events)),
                count($rows)
            ));
        }
        foreach ($rows as $index => $row) {
            foreach ($row as $column => $value) {
                $actual = (string) ($events[$index][$column] ?? '');
                if ($column === 'date') {
                    $value = $this->eventDay($value);
                }
                if ($actual !== $value) {
                    throw new RuntimeException(sprintf('Zeile %d, Spalte «%s»: erwartet «%s», erhalten «%s»', $index + 1, $column, $value, $actual));
                }
            }
        }
    }

    /**
     * Tries to read the events of a group.
     *
     * @param string $group Name of the group.
     */
    #[When('/^ich versuche, die Termine der Gruppe "([^"]*)" zu öffnen$/')]
    public function iTryToOpenTheGroupEvents(string $group): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/groups/' . $this->groupId($group) . '/events'));
    }

    /**
     * Checks that the calendar of a team is empty.
     *
     * @param string $team Name of the team.
     */
    #[Then('/^zeigt der Kalender des Teams "([^"]*)" keine Termine$/')]
    public function theCalendarIsEmpty(string $team): void
    {
        $titles = array_column($this->calendar($team), 'title');
        if ($titles !== []) {
            throw new RuntimeException('Der Kalender ist nicht leer: ' . implode(', ', $titles));
        }
    }

    // ---------------------------------------------------------------------
    // Sprint 3: registration and cancellation
    // ---------------------------------------------------------------------

    /**
     * Stores a team member (person and assignment to the team in the current season).
     *
     * @param string $name  Display name «First Last».
     * @param string $role  PLAYER or COACH.
     * @param string $group Name of the team.
     */
    private function storeTeamMember(string $name, string $role, string $group, int $age = 20): void
    {
        [$first, $last] = explode(' ', $name, 2) + [1 => 'Muster'];
        $this->response = $this->kernel->handle(Request::create('POST', '/persons', [
            'personType' => 'NATURAL',
            'teamMember' => true,
            'firstName'  => $first,
            'lastName'   => $last,
            'email'      => mb_strtolower($first . '.' . $last) . '@example.org',
            'birthDate'  => (new \DateTimeImmutable("-{$age} years"))->format('Y-m-d'),
        ]));
        $this->thePersonIsSaved();
        $this->iAssignThePerson($name, $group, 'Aktuell', $role);
        $this->theRecordIsSaved();
    }

    /**
     * Links two guardians to a team member.
     *
     * @param string $first  Display name of a guardian.
     * @param string $second Display name of the other guardian.
     * @param string $child  Display name of the child.
     */
    #[Given('/^ich "([^"]*)" und "([^"]*)" als erziehungsberechtigt mit "([^"]*)" verknüpfe$/')]
    public function iLinkTwoGuardians(string $first, string $second, string $child): void
    {
        $this->response = $this->kernel->handle(Request::create(
            'PUT',
            '/persons/' . $this->idOf($child) . '/guardians',
            ['guardianIds' => [$this->idOf($first), $this->idOf($second)]]
        ));
        $this->theRecordIsSaved();
    }

    /**
     * Loads the children the logged-in person may answer for.
     */
    #[When('/^ich meine Kinder abrufe$/')]
    public function iLoadMyChildren(): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/me/children'));
    }

    /**
     * Checks the children of the last response.
     *
     * @param string $names Comma separated display names.
     */
    #[Then('/^kann ich zwischen den Terminen von "([^"]*)" umschalten$/')]
    public function iCanSwitchBetween(string $names): void
    {
        $children = array_column($this->responseData()['children'] ?? [], 'displayName');
        sort($children);
        $actual = implode(', ', $children);
        if ($actual !== $names) {
            throw new RuntimeException("Kinder: erwartet «{$names}», erhalten «{$actual}»");
        }
    }

    /**
     * Opens the calendar of a child.
     *
     * @param string $child Display name of the child.
     */
    #[When('/^ich die Termine von "([^"]*)" öffne$/')]
    public function iOpenTheEventsOf(string $child): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/me/events', [], ['childId' => $this->idOf($child)]));
    }

    /**
     * Registers a child for an event.
     *
     * @param string $child Display name of the child.
     * @param string $title Title of the event.
     */
    #[When('/^ich "([^"]*)" für den Termin "([^"]*)" anmelde$/')]
    public function iRegisterTheChild(string $child, string $title): void
    {
        $this->response = $this->kernel->handle(Request::create(
            'PUT',
            '/events/' . $this->eventIdOf($title) . '/participation',
            ['status' => 'attending', 'childId' => $this->idOf($child)]
        ));
    }

    /**
     * Cancels a child for an event.
     *
     * @param string $child  Display name of the child.
     * @param string $title  Title of the event.
     * @param string $reason Reason.
     */
    #[When('/^ich "([^"]*)" für den Termin "([^"]*)" mit dem Grund "([^"]*)" abmelde$/')]
    public function iCancelTheChild(string $child, string $title, string $reason): void
    {
        $this->response = $this->kernel->handle(Request::create(
            'PUT',
            '/events/' . $this->eventIdOf($title) . '/participation',
            ['status' => 'absent', 'reason' => $reason, 'childId' => $this->idOf($child)]
        ));
    }

    /**
     * Cancels a child for a period.
     *
     * @param string $child  Display name of the child.
     * @param string $from   First day.
     * @param string $to     Last day.
     * @param string $reason Reason.
     */
    #[When('/^ich "(?P<child>[^"]*)" von (?P<from>.+?) bis (?P<to>.+?) mit dem Grund "(?P<reason>[^"]*)" abmelde$/')]
    public function iCancelTheChildForAPeriod(string $child, string $from, string $to, string $reason): void
    {
        $this->response = $this->kernel->handle(Request::create('POST', '/me/absences', [
            'from' => $this->eventDay($from), 'to' => $this->eventDay($to), 'reason' => $reason, 'childId' => $this->idOf($child),
        ]));
    }

    /**
     * Cancels a player of a team for a period, as its coach.
     *
     * @param string $player Name of the player.
     * @param string $team   Name of the team.
     * @param string $from   First day.
     * @param string $to     Last day.
     * @param string $reason Reason.
     */
    #[When('/^ich "(?P<player>[^"]*)" im Team "(?P<team>[^"]*)" von (?P<from>.+?) bis (?P<to>.+?) mit dem Grund "(?P<reason>[^"]*)" abmelde$/')]
    public function iCancelThePlayerOfTheTeam(string $player, string $team, string $from, string $to, string $reason): void
    {
        $this->response = $this->kernel->handle(Request::create('POST', '/groups/' . $this->groupId($team) . '/absences', [
            'personId' => $this->idOf($player), 'from' => $this->eventDay($from), 'to' => $this->eventDay($to), 'reason' => $reason,
        ]));
    }

    /**
     * Checks the absences the coach sees for a team.
     *
     * @param string    $team  Name of the team.
     * @param TableNode $table Columns `name` and `reason`.
     */
    #[Then('/^sehe ich im Team "(?P<team>[^"]*)" diese Abwesenheiten:$/')]
    public function iSeeTheAbsences(string $team, TableNode $table): void
    {
        $response = $this->kernel->handle(Request::create('GET', '/groups/' . $this->groupId($team) . '/absences'));
        $expected = array_map(fn (array $row): array => [$this->idOf($row['name']), $row['reason']], $table->getHash());
        $actual   = array_map(
            static fn (array $absence): array => [$absence['personId'], $absence['reason']],
            $response->getData()['absences'] ?? []
        );
        if ($response->getStatus() !== 200 || $actual != $expected) {
            throw new RuntimeException("Status {$response->getStatus()}, Abwesenheiten: " . json_encode($response->getData()));
        }
    }

    /**
     * Deletes the first absence of a player of a team, as its coach.
     *
     * @param string $player Name of the player.
     * @param string $team   Name of the team.
     */
    #[When('/^ich die Abwesenheit von "(?P<player>[^"]*)" im Team "(?P<team>[^"]*)" lösche$/')]
    public function iDeleteTheAbsence(string $player, string $team): void
    {
        $path = '/groups/' . $this->groupId($team) . '/absences';
        foreach ($this->kernel->handle(Request::create('GET', $path))->getData()['absences'] as $absence) {
            if ($absence['personId'] === $this->idOf($player)) {
                $this->response = $this->kernel->handle(Request::create('DELETE', $path . '/' . $absence['id']));

                return;
            }
        }
        throw new RuntimeException("Keine Abwesenheit von {$player}");
    }

    /**
     * Deletes the first own absence, or the one of a child.
     *
     * @param string $child Name of the child, or empty.
     */
    #[When('/^ich meine Abwesenheit lösche$/')]
    #[When('/^ich die Abwesenheit meines Kindes "(?P<child>[^"]*)" lösche$/')]
    public function iDeleteMyAbsence(string $child = ''): void
    {
        $query    = $child === '' ? '' : '?childId=' . $this->idOf($child);
        $absences = $this->kernel->handle(Request::create('GET', '/me/absences' . $query))->getData()['absences'] ?? [];
        if ($absences === []) {
            throw new RuntimeException('Keine Abwesenheit vorhanden');
        }
        $this->response = $this->kernel->handle(Request::create('DELETE', '/me/absences/' . $absences[0]['id'] . $query));
    }

    /**
     * Tries to read the absences of a team.
     *
     * @param string $team Name of the team.
     */
    #[When('/^ich versuche, die Abwesenheiten im Team "(?P<team>[^"]*)" zu öffnen$/')]
    public function iTryToOpenTheAbsences(string $team): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/groups/' . $this->groupId($team) . '/absences'));
    }

    /**
     * Loads the own helper assignments of the calendar.
     */
    #[When('/^ich meine Helfereinsätze im Kalender öffne$/')]
    public function iOpenMyCalendarAssignments(): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/me/helper-assignments'));
    }

    /**
     * Loads the helper assignments of a child.
     *
     * @param string $child Display name of the child.
     */
    #[When('/^ich die Helfereinsätze von "([^"]*)" im Kalender öffne$/')]
    public function iOpenTheCalendarAssignmentsOf(string $child): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/me/helper-assignments', [], ['childId' => $this->idOf($child)]));
    }

    /**
     * Checks the events of the helper assignments of the last response.
     *
     * @param string $events Comma separated labels of the events.
     */
    #[Then('/^zeigt der Kalender die Einsätze "([^"]*)"$/')]
    public function theCalendarShowsAssignments(string $events): void
    {
        $actual = implode(', ', array_column($this->responseData()['assignments'] ?? [], 'eventLabel'));
        if ($actual !== $events) {
            throw new RuntimeException("Einsätze: erwartet «{$events}», erhalten «{$actual}»");
        }
    }

    /**
     * Stores a person who belongs to no team (e.g. a board member).
     *
     * @param string $name Display name «First Last».
     */
    #[Given('/^"([^"]*)" ist als Person ohne Team erfasst$/')]
    public function thePersonWithoutTeamIsStored(string $name): void
    {
        [$first, $last] = explode(' ', $name, 2) + [1 => 'Muster'];
        $this->response = $this->kernel->handle(Request::create('POST', '/persons', [
            'personType' => 'NATURAL',
            'firstName'  => $first,
            'lastName'   => $last,
            'email'      => mb_strtolower($first . '.' . $last) . '@example.org',
            'birthDate'  => (new \DateTimeImmutable('-40 years'))->format('Y-m-d'),
        ]));
        $this->thePersonIsSaved();
    }

    /**
     * Stores a player of a team.
     *
     * @param string $name  Display name.
     * @param string $group Name of the team.
     */
    #[Given('/^"([^"]*)" ist Spielerin im Team "([^"]*)"$/')]
    public function thePlayerIsInTheTeam(string $name, string $group): void
    {
        $this->storeTeamMember($name, 'PLAYER', $group);
    }

    /**
     * Stores a minor player of a team (14 years old).
     *
     * @param string $name  Display name.
     * @param string $group Name of the team.
     */
    #[Given('/^"([^"]*)" ist minderjährige Spielerin im Team "([^"]*)"$/')]
    public function theMinorPlayerIsInTheTeam(string $name, string $group): void
    {
        $this->storeTeamMember($name, 'PLAYER', $group, 14);
    }

    /**
     * Stores a coach of a team.
     *
     * @param string $name  Display name.
     * @param string $group Name of the team.
     */
    #[Given('/^"([^"]*)" ist Coach im Team "([^"]*)"$/')]
    public function theCoachIsInTheTeam(string $name, string $group): void
    {
        $this->storeTeamMember($name, 'COACH', $group);
    }

    /**
     * Logs in a coach who is already stored.
     *
     * @param string $name Display name.
     */
    #[Given('/^ich bin als "([^"]*)" mit der Rolle Coach angemeldet$/')]
    public function iAmLoggedInAsStoredCoach(string $name): void
    {
        $person  = $this->personDao->find($this->idOf($name));
        $userDao = $this->newUserDao();
        $user    = $userDao->addForPerson($person, 'geheimes-pw-1234', Role::COACH);
        $session = new Session($userDao);
        $session->login($user);

        $this->userDao = $userDao;
        $this->kernel  = $this->buildKernel($userDao, $session);
    }

    /**
     * Logs in a sports manager that belongs to no team.
     */
    #[Given('/^ich bin als Sportchefin ohne Team angemeldet$/')]
    public function iAmLoggedInAsSportsManager(): void
    {
        $this->response = $this->kernel->handle(Request::create('POST', '/persons', [
            'personType' => 'NATURAL', 'teamMember' => false, 'firstName' => 'Sara', 'lastName' => 'Sport',
            'email'      => 'sara.sport@example.org',
        ]));
        $this->thePersonIsSaved();
        $userDao = $this->newUserDao();
        $user    = $userDao->addForPerson($this->personDao->find($this->idOf('Sara Sport')), 'geheimes-pw-1234', Role::SPORTS_MANAGER);
        $session = new Session($userDao);
        $session->login($user);

        $this->userDao = $userDao;
        $this->kernel  = $this->buildKernel($userDao, $session);
    }

    /**
     * Registers for an event.
     *
     * @param string      $title Title of the event.
     * @param string|null $day   Day of the event, when the title is not unique.
     */
    #[When('/^ich mich für den Termin "(?P<title>[^"]*)"(?: vom (?P<day>[^"]*?))? anmelde$/')]
    public function iRegisterForTheEvent(string $title, ?string $day = null): void
    {
        $this->response = $this->kernel->handle(Request::create(
            'PUT',
            '/events/' . $this->eventIdOf($title, $day !== '' ? $day : null) . '/participation',
            ['status' => 'attending']
        ));
    }

    /**
     * Cancels for an event.
     *
     * @param string      $title   Title of the event.
     * @param string|null $reason  Reason (sick, injured, school_work, vacation, other).
     * @param string|null $comment Optional comment.
     */
    #[When('/^ich mich für den Termin "(?P<title>[^"]*)" mit dem Grund "(?P<reason>[^"]*)"(?: und dem Kommentar "(?P<comment>[^"]*)")? abmelde$/')]
    public function iCancelForTheEvent(string $title, string $reason, ?string $comment = null): void
    {
        $body = ['status' => 'absent', 'reason' => $reason];
        if ($comment !== null && $comment !== '') {
            $body['comment'] = $comment;
        }
        $this->response = $this->kernel->handle(Request::create('PUT', '/events/' . $this->eventIdOf($title) . '/participation', $body));
    }

    /**
     * Cancels for an event without a reason.
     *
     * @param string $title Title of the event.
     */
    #[When('/^ich mich für den Termin "([^"]*)" ohne Grund abmelde$/')]
    public function iCancelWithoutReason(string $title): void
    {
        $this->response = $this->kernel->handle(Request::create(
            'PUT',
            '/events/' . $this->eventIdOf($title) . '/participation',
            ['status' => 'absent']
        ));
    }

    /**
     * Cancels for a period.
     *
     * @param string $from   First day.
     * @param string $to     Last day.
     * @param string $reason Reason.
     */
    #[When('/^ich mich vom (?P<from>.+?) bis (?P<to>.+?) mit dem Grund "(?P<reason>[^"]*)" abmelde$/')]
    public function iCancelForAPeriod(string $from, string $to, string $reason): void
    {
        $this->response = $this->kernel->handle(Request::create('POST', '/me/absences', [
            'from' => $this->eventDay($from), 'to' => $this->eventDay($to), 'reason' => $reason,
        ]));
    }

    /**
     * Opens the own calendar of coming events.
     */
    #[When('/^ich meine Termine öffne$/')]
    public function iOpenMyEvents(): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/me/events'));
    }

    /**
     * Checks the separate numbers of players and coaches of an event.
     */
    #[Then('/^zählt der Termin "([^"]*)" (\d+) Spielerinnen und (\d+) von (\d+) Coaches als angemeldet$/')]
    public function theEventCounts(string $title, string $players, string $coaches, string $total): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/me/events/' . $this->eventIdOf($title)));
        $event          = $this->responseData()['event'];
        $actual         = [$event['registeredCount'], $event['coachRegisteredCount'], $event['coachCount']];
        if ($actual !== [(int) $players, (int) $coaches, (int) $total]) {
            throw new RuntimeException('Gezählt (Spielerinnen, Coaches angemeldet, Coaches): ' . implode(', ', $actual));
        }
    }

    /**
     * Checks that the participation lists coaches and players separately.
     */
    #[Then('/^listet die Teilnahme die Coaches "([^"]*)" und die Spielerinnen "([^"]*)"$/')]
    public function theParticipationLists(string $coaches, string $players): void
    {
        $data   = $this->responseData();
        $actual = [implode(', ', array_column($data['coaches'], 'displayName')), implode(', ', array_column($data['players'], 'displayName'))];
        if ($actual !== [$coaches, $players]) {
            throw new RuntimeException('Teilnahme: ' . implode(' | ', $actual));
        }
    }

    /**
     * Opens one event of the own calendar (the link in the calendar subscription).
     *
     * @param string $title Title of the event.
     */
    #[When('/^ich den Termin "([^"]*)" einzeln öffne$/')]
    public function iOpenOneEvent(string $title): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/me/events/' . $this->eventIdOf($title)));
    }

    /**
     * Checks the title and the own status of the single event of the last response.
     *
     * @param string $title    Expected title.
     * @param string $myStatus Expected own status.
     */
    #[Then('/^zeigt der einzelne Termin "([^"]*)" mit meinem Status "([^"]*)"$/')]
    public function theSingleEventShows(string $title, string $myStatus): void
    {
        $event = $this->responseData()['event'] ?? [];
        if (($event['title'] ?? null) !== $title || ($event['myStatus'] ?? null) !== $myStatus) {
            throw new RuntimeException(sprintf(
                'Einzelner Termin: erwartet «%s» (%s), erhalten «%s» (%s)',
                $title,
                $myStatus,
                (string) ($event['title'] ?? ''),
                (string) ($event['myStatus'] ?? '')
            ));
        }
    }

    /**
     * Checks the own calendar row by row; only the given columns are compared.
     *
     * @param TableNode $expected Expected rows (title, myStatus, registeredCount, canRespond, canRegister, reason, shortNotice).
     */
    #[Then('/^zeigt mein Terminkalender:$/')]
    public function myCalendarShows(TableNode $expected): void
    {
        $events = $this->responseData()['events'] ?? [];
        $rows   = $expected->getHash();
        if (count($events) !== count($rows)) {
            throw new RuntimeException(sprintf(
                'Der Terminkalender enthält %d Termine (%s), erwartet %d',
                count($events),
                implode(', ', array_map(static fn (array $e): string => (string) $e['title'], $events)),
                count($rows)
            ));
        }
        foreach ($rows as $index => $row) {
            foreach ($row as $column => $value) {
                $actual = match ($column) {
                    'reason'      => $events[$index]['myAnswer']['reason'] ?? '',
                    'comment'     => $events[$index]['myAnswer']['comment'] ?? '',
                    'shortNotice' => $events[$index]['myAnswer']['shortNotice'] ?? false,
                    default       => $events[$index][$column] ?? null,
                };
                $actual = is_bool($actual) ? ($actual ? 'ja' : 'nein') : (string) $actual;
                if ($column === 'date') {
                    $value = $this->eventDay($value);
                }
                if ($actual !== $value) {
                    throw new RuntimeException(sprintf('Zeile %d, Spalte «%s»: erwartet «%s», erhalten «%s»', $index + 1, $column, $value, $actual));
                }
            }
        }
    }

    /**
     * Checks that the own calendar is empty.
     */
    #[Then('/^zeigt mein Terminkalender keine Termine$/')]
    public function myCalendarIsEmpty(): void
    {
        $titles = array_column($this->responseData()['events'] ?? [], 'title');
        if ($titles !== []) {
            throw new RuntimeException('Der Terminkalender ist nicht leer: ' . implode(', ', $titles));
        }
    }

    /**
     * Checks the answers of the team to an event as the coach sees them.
     *
     * @param string    $title    Title of the event.
     * @param TableNode $expected Expected rows (name, status, reason, comment, shortNotice), sorted by name.
     */
    #[Then('/^zeigt die Teilnahme zum Termin "([^"]*)":$/')]
    public function theParticipationShows(string $title, TableNode $expected): void
    {
        $response = $this->kernel->handle(Request::create('GET', '/events/' . $this->eventIdOf($title) . '/participations'));
        if ($response->getStatus() !== 200) {
            throw new RuntimeException('Die Teilnahmen konnten nicht geladen werden: ' . $response->getStatus());
        }
        $players = $response->getData()['players'] ?? [];
        $rows    = $expected->getHash();
        if (count($players) !== count($rows)) {
            throw new RuntimeException(sprintf(
                'Die Liste enthält %d Spielerinnen (%s), erwartet %d',
                count($players),
                implode(', ', array_column($players, 'displayName')),
                count($rows)
            ));
        }
        foreach ($rows as $index => $row) {
            foreach ($row as $column => $value) {
                $actual = match ($column) {
                    'name' => $players[$index]['displayName'],
                    default => $players[$index][$column] ?? '',
                };
                $actual = is_bool($actual) ? ($actual ? 'ja' : 'nein') : (string) $actual;
                if ($actual !== $value) {
                    throw new RuntimeException(sprintf('Zeile %d, Spalte «%s»: erwartet «%s», erhalten «%s»', $index + 1, $column, $value, $actual));
                }
            }
        }
    }

    /**
     * Tries to open the answers of a team to an event.
     *
     * @param string $title Title of the event.
     */
    #[When('/^ich versuche, die Teilnahme zum Termin "([^"]*)" zu öffnen$/')]
    public function iTryToOpenTheParticipation(string $title): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/events/' . $this->eventIdOf($title) . '/participations'));
    }
}
