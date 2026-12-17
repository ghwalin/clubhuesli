<?php

declare(strict_types=1);

namespace Clubhuesli\Behat;

use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Clubhuesli\Http\Request;
use Clubhuesli\Tests\Fake\InMemoryAuditLogDao;
use RuntimeException;

/**
 * Steps of the audit log (sign-ins and role changes, story «Benutzer_authentifizieren», scenario 14).
 */
trait AuditSteps
{
    /**
     * Reads the audit log.
     */
    #[When('/^ich das Protokoll abrufe$/')]
    public function iReadTheAuditLog(): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/auth/log'));
    }

    /**
     * Reads the audit log with a filter.
     *
     * @param string $filter Query, e.g. `result=wrong`.
     */
    #[When('/^ich das Protokoll mit dem Filter "([^"]*)" abrufe$/')]
    public function iReadTheAuditLogFiltered(string $filter): void
    {
        parse_str($filter, $query);
        $this->response = $this->kernel->handle(Request::create('GET', '/auth/log', [], $query));
    }

    /**
     * Finds an entry of the log of the last response.
     *
     * @param array<string, string> $expected Values by key (`kind`, `result`, `method`, `detail`, `personName`, `actorName`, `email`).
     *
     * @return bool True when an entry has all the values.
     */
    private function auditLogHas(array $expected): bool
    {
        foreach ($this->responseData()['entries'] ?? [] as $entry) {
            $matches = true;
            foreach ($expected as $key => $value) {
                $matches = $matches && ($entry[$key] ?? null) === $value;
            }
            if ($matches) {
                return true;
            }
        }

        return false;
    }

    /**
     * Checks that the log has a sign-in.
     *
     * @param string $method Method (`password`, `passkey`, `microsoft`).
     * @param string $result Result (`ok`, `wrong`, `locked`, `rejected`).
     * @param string $name   Name of the person, or empty for an unknown account.
     */
    #[Then('/^enthält das Protokoll eine Anmeldung mit "([^"]*)" mit dem Ergebnis "([^"]*)"(?: für "([^"]*)")?$/')]
    public function theAuditLogHasALogin(string $method, string $result, string $name = ''): void
    {
        $expected = ['kind' => 'login', 'method' => $method, 'result' => $result] + ($name === '' ? [] : ['personName' => $name]);
        if (!$this->auditLogHas($expected)) {
            throw new RuntimeException('Das Protokoll enthält die Anmeldung nicht: ' . json_encode($expected) . ' in ' . json_encode($this->responseData()));
        }
    }

    /**
     * Checks that the log has a role change.
     *
     * @param string $kind  `role_assigned` or `role_removed`.
     * @param string $name  Person that got or lost the role.
     * @param string $role  The role.
     */
    #[Then('/^enthält das Protokoll "(role_assigned|role_removed)" für "([^"]*)" mit der Rolle "([^"]*)"$/')]
    public function theAuditLogHasARoleChange(string $kind, string $name, string $role): void
    {
        $entries = array_filter(
            $this->responseData()['entries'] ?? [],
            static fn (array $entry): bool => $entry['kind'] === $kind && $entry['personName'] === $name && $entry['detail'] === $role && $entry['actorId'] !== null
        );
        if ($entries === []) {
            throw new RuntimeException("Das Protokoll enthält die Rollenänderung nicht ({$kind}, {$name}, {$role}): " . json_encode($this->responseData()));
        }
    }

    /**
     * Checks that a text does not occur in the log (e.g. a password).
     *
     * @param string $text The text.
     */
    #[Then('/^enthält das Protokoll "([^"]*)" nicht$/')]
    public function theAuditLogDoesNotContain(string $text): void
    {
        if (str_contains((string) json_encode($this->responseData(), JSON_UNESCAPED_UNICODE), $text)) {
            throw new RuntimeException("Das Protokoll enthält «{$text}»");
        }
    }

    /**
     * Checks the number of entries.
     *
     * @param int $count Expected number.
     */
    #[Then('/^enthält das Protokoll (\d+) (?:Einträge|Eintrag)$/')]
    public function theAuditLogHasEntries(int $count): void
    {
        $actual = count($this->responseData()['entries'] ?? []);
        if ($actual !== $count) {
            throw new RuntimeException("Das Protokoll enthält {$actual} Einträge, erwartet {$count}");
        }
    }

    /**
     * Makes every entry of the log older (for the test of the retention).
     *
     * @param int $days Days.
     */
    #[Given('/^alle Protokolleinträge sind (\d+) Tage alt$/')]
    public function allAuditEntriesAreDaysOld(int $days): void
    {
        if ($this->auditLogDao instanceof InMemoryAuditLogDao) {
            foreach ($this->auditLogDao->find(limit: 500) as $entry) {
                $this->auditLogDao->ageEntry($entry['id'], $days);
            }

            return;
        }
        self::testDatabase()->exec('UPDATE audit_log SET logged_at = UTC_TIMESTAMP() - INTERVAL ' . $days . ' DAY');
    }

    /**
     * Runs the cleanup of the cron job.
     */
    #[When('/^die alten Protokolleinträge gelöscht werden$/')]
    public function oldAuditEntriesAreDeleted(): void
    {
        $this->auditLogDao->deleteOlderThan();
    }
}
