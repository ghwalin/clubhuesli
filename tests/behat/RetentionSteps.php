<?php

declare(strict_types=1);

namespace Clubhuesli\Behat;

use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Clubhuesli\Dao\HelperEventDao;
use Clubhuesli\Dao\PasskeyDao;
use Clubhuesli\Service\HelperRetentionService;
use Clubhuesli\Tests\Fake\InMemoryRegistrationDao;
use RuntimeException;

/**
 * Steps of the consent and the retention of the data of self-registered helpers (story «Helfer_selbst_registrieren»,
 * scenarios 13 and 14). Used by the feature context.
 */
trait RetentionSteps
{
    /**
     * Finds the registration that created a person.
     *
     * @param string $name Full name as registered.
     *
     * @return array<string, mixed> The registration.
     */
    private function registrationOf(string $name): array
    {
        foreach ($this->registrationDao->findSelfRegistered() as $registration) {
            if (trim($registration['firstName'] . ' ' . $registration['lastName']) === $name) {
                return $registration;
            }
        }

        throw new RuntimeException("Es gibt keine Registrierung von «{$name}»");
    }

    /**
     * Checks that the consent was stored with a version and a time.
     *
     * @param string $name    Full name.
     * @param string $version Expected version of the text.
     */
    #[Then('/^ist die Zustimmung von "([^"]+)" mit der Version "([^"]+)" und dem Zeitpunkt gespeichert$/')]
    public function theConsentIsStored(string $name, string $version): void
    {
        $registration = $this->registrationOf($name);
        if ($registration['consentVersion'] !== $version || $registration['consentAt'] === null) {
            throw new RuntimeException('Zustimmung nicht gespeichert: ' . json_encode([$registration['consentVersion'], $registration['consentAt']?->format('c')]));
        }
    }

    /**
     * Moves the last activity of a helper back in time.
     *
     * @param string $name Full name.
     * @param int    $days Days.
     */
    #[Given('/^die letzte Aktivität von "([^"]+)" liegt (\d+) Tage zurück$/')]
    public function theLastActivityIsDaysAgo(string $name, int $days): void
    {
        $registration = $this->registrationOf($name);
        $this->retentionPersonId = (string) $registration['personId'];
        if ($this->registrationDao instanceof InMemoryRegistrationDao) {
            $this->registrationDao->ageActivity($this->retentionPersonId, $days);

            return;
        }
        $interval = 'INTERVAL ' . $days . ' DAY';
        self::testDatabase()->prepare(
            "UPDATE registration SET used_at = used_at - {$interval}, last_activity_at = last_activity_at - {$interval},"
            . " warned_at = warned_at - {$interval} WHERE person_id = UNHEX(:id)"
        )->execute(['id' => str_replace('-', '', $this->retentionPersonId)]);
    }

    /**
     * Runs the retention of the helper data, as the cron job does.
     */
    #[When('/^die Aufbewahrung der Helferdaten geprüft wird$/')]
    public function theRetentionIsChecked(): void
    {
        (new HelperRetentionService(
            $this->registrationDao,
            $this->personDao,
            $this->userDao,
            $this->passkeyDao instanceof PasskeyDao ? $this->passkeyDao : new PasskeyDao(),
            $this->membershipDao,
            $this->helperEventDao instanceof HelperEventDao ? $this->helperEventDao : new HelperEventDao(),
            $this->mailQueueDao,
            24
        ))->run();
    }

    /**
     * Checks that a mail with a subject waits in the queue.
     *
     * @param string $subject Subject.
     * @param string $to      Recipient.
     */
    #[Then('/^liegt die Mail "([^"]+)" an "([^"]+)" in der Warteschlange$/')]
    public function aRetentionMailIsQueued(string $subject, string $to): void
    {
        foreach ($this->queuedMailsTo($to) as $mail) {
            if ($mail['subject'] === $subject) {
                return;
            }
        }

        throw new RuntimeException("Keine Mail «{$subject}» an {$to} in der Warteschlange");
    }

    /**
     * Checks that no mail with a subject waits in the queue.
     *
     * @param string $subject Subject.
     * @param string $to      Recipient.
     */
    #[Then('/^liegt keine Mail "([^"]+)" an "([^"]+)" in der Warteschlange$/')]
    public function noRetentionMailIsQueued(string $subject, string $to): void
    {
        foreach ($this->queuedMailsTo($to) as $mail) {
            if ($mail['subject'] === $subject) {
                throw new RuntimeException("Unerwartet: Mail «{$subject}» an {$to}");
            }
        }
    }

    /**
     * Checks that the personal data of a helper was deleted and the access is closed.
     *
     * @param string $name Full name as registered.
     */
    #[Then('/^sind die Daten der Helferin "([^"]+)" anonymisiert$/')]
    public function theHelperIsAnonymized(string $name): void
    {
        $person = $this->personDao->find($this->retentionPersonId);
        if ($person === null || $person->getDisplayName() !== 'Gelöscht Helfer' || $person->getEmail() !== null || $person->getPhone() !== null) {
            throw new RuntimeException('Die Person ist nicht anonymisiert: ' . json_encode($person?->getDisplayName()));
        }
        $user = $this->userDao->findPerson($this->retentionPersonId);
        if ($user !== null && ($user->getPasswordHash() !== null || $user->isActive())) {
            throw new RuntimeException('Das Konto ist nicht geschlossen');
        }
        foreach ($this->registrationDao->findSelfRegistered() as $registration) {
            if ((string) $registration['personId'] === $this->retentionPersonId) {
                throw new RuntimeException('Die Registrierung ist nicht anonymisiert');
            }
        }
    }

    /**
     * Checks that a helper still has the data.
     *
     * @param string $name Full name as registered.
     */
    #[Then('/^ist die Helferin "([^"]+)" nicht anonymisiert$/')]
    public function theHelperIsNotAnonymized(string $name): void
    {
        $person = $this->personDao->find($this->retentionPersonId);
        if ($person === null || $person->getDisplayName() !== $name) {
            throw new RuntimeException('Die Person wurde verändert: ' . json_encode($person?->getDisplayName()));
        }
    }
}
