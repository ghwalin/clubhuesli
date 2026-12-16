<?php

declare(strict_types=1);

namespace Clubhuesli\Behat;

use Behat\Step\Then;
use Behat\Step\When;
use Clubhuesli\Http\Request;
use RuntimeException;

/**
 * Steps of «Zugang vergessen» and of the mails about changed ways to log in. Used by the feature context together with
 * {@see RegistrationSteps} (the visitor kernel).
 */
trait RecoverySteps
{
    /** @var string|null Token of the last link to reset the password. */
    private ?string $recoveryToken = null;

    /**
     * Returns the mails to an address, the oldest first.
     *
     * @param string $address Recipient.
     *
     * @return array<int, array{id: int, to: string, subject: string, body: string}> The mails that wait in the queue.
     */
    private function queuedMailsTo(string $address): array
    {
        return array_values(array_filter($this->mailQueueDao->nextPackage(1000), static fn (array $mail): bool => $mail['to'] === $address));
    }

    /**
     * Asks for the link of «Zugang vergessen».
     *
     * @param string $email E-mail address.
     */
    #[When('/^ich für "([^"]*)" «Zugang vergessen» wähle$/')]
    public function iAskForARecoveryLink(string $email): void
    {
        $this->response = $this->visitor()->handle(Request::create('POST', '/auth/recovery', ['email' => $email]));
    }

    /**
     * Asks for the link several times in a row.
     *
     * @param int    $count Number of requests.
     * @param string $email E-mail address.
     */
    #[When('/^ich (\d+)-mal «Zugang vergessen» für "([^"]*)" wähle$/')]
    public function iAskForARecoveryLinkSeveralTimes(int $count, string $email): void
    {
        for ($i = 0; $i < $count; $i++) {
            $this->iAskForARecoveryLink($email);
        }
    }

    /**
     * Checks that the answer is the same as for an address without account.
     */
    #[Then('/^ist die Antwort dieselbe wie für eine unbekannte Adresse bei «Zugang vergessen»$/')]
    public function theRecoveryAnswerIsTheSame(): void
    {
        $actual = $this->response();
        $probe  = $this->visitor()->handle(Request::create('POST', '/auth/recovery', ['email' => 'unbekannt@example.org']));
        if ($probe->getStatus() !== $actual->getStatus() || $probe->getData() !== $actual->getData()) {
            throw new RuntimeException('Die Antwort verrät, ob ein Konto existiert');
        }
    }

    /**
     * Checks the mails with a link to reset the password.
     *
     * @param int    $count   Expected number of mails.
     * @param string $address Recipient.
     */
    #[Then('/^liegen (\d+) Mails? mit einem Link zum Zurücksetzen an "([^"]+)" in der Warteschlange$/')]
    public function recoveryMailsAreQueued(int $count, string $address): void
    {
        $mails = array_filter($this->queuedMailsTo($address), static fn (array $mail): bool => str_contains($mail['body'], '?zugang='));
        if (count($mails) !== $count) {
            throw new RuntimeException("Mails mit Link an {$address}: erwartet {$count}, erhalten " . count($mails));
        }
        $last = end($mails);
        if ($last !== false && preg_match('/\?zugang=([A-Za-z0-9_-]+)/', $last['body'], $match) === 1) {
            $this->recoveryToken = $match[1];
        }
    }

    /**
     * Opens the link to reset the password and sets a password.
     *
     * @param string $password The password (also as repetition).
     */
    #[When('/^ich den Link zum Zurücksetzen öffne und das Passwort "([^"]*)" festlege$/')]
    public function iResetThePassword(string $password): void
    {
        $this->response = $this->visitor()->handle(Request::create('POST', '/auth/recovery/complete', [
            'token'          => $this->recoveryToken ?? '',
            'password'       => $password,
            'passwordRepeat' => $password,
        ]));
    }

    /**
     * Lets the link of a person expire.
     *
     * @param string $name Full name.
     */
    #[When('/^der Link zum Zurücksetzen von "([^"]+)" abgelaufen ist$/')]
    public function theRecoveryLinkExpired(string $name): void
    {
        $this->tokenDao->age($this->idOf($name), 1);
    }

    /**
     * Checks the state of the link.
     *
     * @param string $status Expected state: valid, expired, used or invalid.
     */
    #[Then('/^hat der Link zum Zurücksetzen den Zustand "(valid|expired|used|invalid)"$/')]
    public function theRecoveryLinkHasTheState(string $status): void
    {
        $response = $this->visitor()->handle(Request::create('POST', '/auth/recovery/check', ['token' => $this->recoveryToken ?? 'unbekannt']));
        $actual   = (string) ($response->getData()['status'] ?? '');
        if ($actual !== $status) {
            throw new RuntimeException("Zustand des Links: erwartet «{$status}», erhalten «{$actual}»");
        }
    }

    /**
     * Checks that a mail with a subject waits for an address.
     *
     * @param string $subject Subject of the mail.
     * @param string $address Recipient.
     */
    #[Then('/^liegt eine Mail «([^»]+)» an "([^"]+)" in der Warteschlange$/')]
    public function aMailWithTheSubjectIsQueued(string $subject, string $address): void
    {
        foreach ($this->queuedMailsTo($address) as $mail) {
            if ($mail['subject'] === 'Clubhüsli: ' . $subject) {
                foreach (['geheimes-pw-1234', 'neues-pw-1234', 'neues-passwort-1234'] as $secret) {
                    if (str_contains($mail['body'], $secret)) {
                        throw new RuntimeException('Die Mail enthält ein Passwort');
                    }
                }

                return;
            }
        }
        throw new RuntimeException("Keine Mail «{$subject}» an {$address}");
    }

    /**
     * Checks that no mail with a subject waits for an address.
     *
     * @param string $subject Subject of the mail.
     * @param string $address Recipient.
     */
    #[Then('/^liegt keine Mail «([^»]+)» an "([^"]+)" in der Warteschlange$/')]
    public function noMailWithTheSubjectIsQueued(string $subject, string $address): void
    {
        foreach ($this->queuedMailsTo($address) as $mail) {
            if ($mail['subject'] === 'Clubhüsli: ' . $subject) {
                throw new RuntimeException("Unerwartet eine Mail «{$subject}» an {$address}");
            }
        }
    }
}
