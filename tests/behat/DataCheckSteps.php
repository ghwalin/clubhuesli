<?php

declare(strict_types=1);

namespace Clubhuesli\Behat;

use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Clubhuesli\Dao\DataCheckDao;
use Clubhuesli\Http\Request;
use Clubhuesli\Service\DataCheckService;
use DateTimeImmutable;
use RuntimeException;

/**
 * Steps of the story «Jährlicher Datencheck». Past moments are played by running the service at that moment. They are
 * fixed days of past years, because the check counts per calendar year: «vor x Tagen» would cross the turn of the year
 * on some days and not on others.
 */
trait DataCheckSteps
{
    /** @var DataCheckDao Data checks of the scenario. */
    private DataCheckDao $dataCheckDao;

    /**
     * Starts the data check on a day of a past year.
     */
    #[Given('/^der Datencheck wurde am (\d+\.\d+\.) (im Vorjahr|im vorletzten Jahr) gestartet$/')]
    public function theDataCheckWasStarted(string $day, string $year): void
    {
        $this->dataCheckService()->start($this->pastDay($day, $year));
    }

    /**
     * Runs the daily job, now or as of a day of a past year.
     */
    #[When('/^der Cron-Job (?:am (\d+\.\d+\.) (im Vorjahr|im vorletzten Jahr) )?läuft$/')]
    public function theDataCheckJobRuns(string $day = '', string $year = ''): void
    {
        $this->dataCheckService()->run($day === '' ? null : $this->pastDay($day, $year));
    }

    /**
     * All waiting mails fail for good; then they are cleaned up, after the daily job has seen them.
     */
    #[When('/^alle Mails scheitern, der Cron-Job läuft und sie gelöscht werden$/')]
    public function allMailsFailAndArePurged(): void
    {
        foreach ($this->mailQueueDao->nextPackage(1000) as $mail) {
            $this->mailQueueDao->markFailed($mail['id'], 'Postfach unbekannt', 1);
        }
        $this->dataCheckService()->run();
        $this->mailQueueDao->purgeFailed(0);
    }

    /**
     * Starts the data check through the page of the office.
     */
    #[When('/^ich den Datencheck starte$/')]
    public function iStartTheDataCheck(): void
    {
        $this->response = $this->kernel->handle(Request::create('POST', '/data-checks/start'));
    }

    /**
     * Checks the persons of the page with their state.
     */
    #[Then('/^zeigt der Datencheck "([^"]*)"$/')]
    public function theDataCheckShows(string $expected): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/data-checks'));
        $this->assertDataCheckStates($this->responseData()['persons'], $expected);
    }

    /**
     * Checks the persons with their state as the page showed them on a day of a past year.
     */
    #[Then('/^zeigte der Datencheck am (\d+\.\d+\.) (im Vorjahr|im vorletzten Jahr) "([^"]*)"$/')]
    public function theDataCheckShowed(string $day, string $year, string $expected): void
    {
        $this->assertDataCheckStates($this->dataCheckService()->overview($this->pastDay($day, $year)), $expected);
    }

    /**
     * Answers with the link of the newest mail to an address.
     */
    #[When('/^"([^"]*)" (bestätigt die Daten|wünscht die Löschung|meldet Änderungen)$/')]
    public function thePersonAnswersTheCheck(string $address, string $what): void
    {
        $answer = str_starts_with($what, 'wünscht') ? 'delete' : (str_starts_with($what, 'meldet') ? 'change' : 'confirmed');
        $this->response = $this->kernel->handle(Request::create('POST', '/data-check/answer', [
            'token' => $this->dataCheckTokenFor($address), 'answer' => $answer,
        ]));
    }

    /**
     * Opens the link of the newest mail to an address.
     */
    #[When('/^"([^"]*)" den Link öffnet$/')]
    public function thePersonOpensTheDataLink(string $address): void
    {
        $this->response = $this->kernel->handle(Request::create('POST', '/data-check/view', ['token' => $this->dataCheckTokenFor($address)]));
    }

    /**
     * Confirms or rejects an anonymization, or writes again.
     */
    #[When('/^ich für "([^"]*)" (die Anonymisierung bestätige|die Anonymisierung ablehne|erneut anschreibe)$/')]
    public function iDecideAboutTheData(string $name, string $what): void
    {
        $action = str_ends_with($what, 'bestätige') ? 'anonymize' : (str_ends_with($what, 'ablehne') ? 'reject' : 'send');
        $this->response = $this->kernel->handle(Request::create('POST', '/data-checks/' . $this->idOf($name) . '/' . $action));
    }

    /**
     * Checks whether a mail with the subject waits for an address.
     */
    #[Then('/^(?:wartet|warten) (\d+) Mails? mit dem Betreff "([^"]*)" an "([^"]*)"$/')]
    public function dataCheckMailsAreQueued(string $count, string $subject, string $address): void
    {
        $actual = count(array_filter(
            $this->mailQueueDao->nextPackage(1000),
            static fn (array $mail): bool => $mail['to'] === $address && $mail['subject'] === 'Clubhüsli: ' . $subject
        ));
        if ($actual !== (int) $count) {
            throw new RuntimeException("{$actual} Mails mit «{$subject}» an {$address}");
        }
    }

    /**
     * Checks that the data of the person is gone (or still there).
     */
    #[Then('/^(sind|bleiben) die Daten von "([^"]*)" (anonymisiert|erhalten)$/')]
    public function thePersonalDataIs(string $verb, string $name, string $state): void
    {
        $found = array_filter($this->personDao->findAll(), static fn ($person): bool => $person->getDisplayName() === $name);
        if (($state === 'erhalten') !== ($found !== [])) {
            throw new RuntimeException("Die Daten von {$name} sind " . ($found === [] ? 'gelöscht' : 'noch da'));
        }
    }

    /**
     * @param array<int, array<string, mixed>> $persons  Persons of the overview.
     * @param string                           $expected «Name: state», separated by semicolons.
     */
    private function assertDataCheckStates(array $persons, string $expected): void
    {
        $actual = implode('; ', array_map(static fn (array $row): string => "{$row['name']}: {$row['state']}", $persons));
        if ($actual !== $expected) {
            throw new RuntimeException("Datencheck: «{$actual}»");
        }
    }

    /**
     * @param string $day  Day and month `d.m.`.
     * @param string $year «im Vorjahr» or «im vorletzten Jahr».
     */
    private function pastDay(string $day, string $year): DateTimeImmutable
    {
        $number = (int) date('Y') - ($year === 'im Vorjahr' ? 1 : 2);

        return new DateTimeImmutable(rtrim($day, '.') . ".{$number} 12:00");
    }

    private function dataCheckTokenFor(string $address): string
    {
        foreach (array_reverse($this->mailQueueDao->nextPackage(1000)) as $mail) {
            if ($mail['to'] === $address && preg_match('/\?datacheck=([0-9a-f]{64})/', $mail['body'], $match) === 1) {
                return $match[1];
            }
        }

        throw new RuntimeException("Keine Mail mit Link an {$address}");
    }

    private function dataCheckService(): DataCheckService
    {
        $reader = new \Clubhuesli\Service\MembershipReader($this->groupDao, $this->seasonDao, $this->membershipDao, $this->personDao);

        return new DataCheckService(
            $this->dataCheckDao,
            $this->personDao,
            $reader,
            $this->membershipDao,
            new \Clubhuesli\Service\GuardianshipService($this->personDao),
            $this->userDao,
            $this->helperEventDao,
            $this->cashDao,
            $this->registrationDao,
            $this->auditLogDao,
            $this->invalidEmailDao,
            $this->mailQueueDao,
            new \Clubhuesli\Service\PersonAnonymizer($this->personDao, $this->userDao, $this->passkeyDao)
        );
    }
}
