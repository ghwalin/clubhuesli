<?php

declare(strict_types=1);

namespace Clubhuesli\Behat;

use Behat\Step\Then;
use Behat\Step\When;
use Clubhuesli\Http\Request;
use RuntimeException;

/**
 * Steps of the change of season. Used by {@see FeatureContext}.
 */
trait SeasonChangeSteps
{
    /** @var array<string, mixed> The list the scenario saw last. */
    private array $changeList = [];

    #[When('/^ich den Saisonwechsel öffne$/')]
    public function iOpenTheSeasonChange(): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/season-change'));
        if ($this->response->getStatus() < 400) {
            $this->changeList = $this->responseData();
        }
    }

    /** Decides the row «Name/Gruppe/Rolle» of the list the scenario saw last. */
    #[When('/^ich beim Saisonwechsel "([^"]*)" (übernehme|austrage)$/')]
    public function iDecide(string $row, string $action): void
    {
        $this->decide($row, $action === 'übernehme' ? 'take-over' : 'exit');
    }

    #[When('/^ich beim Saisonwechsel "([^"]*)" nach "([^"]*)" als (PLAYER|COACH) wechsle$/')]
    public function iSwitch(string $row, string $group, string $role): void
    {
        $this->decide($row, 'switch', ['groupId' => $this->groupId($group), 'role' => $role]);
    }

    /** Sets the state directly: the application only deactivates a group whose memberships have ended. */
    #[When('/^die Gruppe "([^"]*)" inzwischen inaktiv ist$/')]
    public function theGroupBecameInactive(string $name): void
    {
        $group = $this->groupDao->find($this->groupId($name));
        $group->setStatus(\Clubhuesli\Model\GroupStatus::INACTIVE);
        $this->groupDao->save($group);
    }

    private function decide(string $row, string $action, array $body = []): void
    {
        $ids = [];
        foreach ($this->changeList['rows'] ?? [] as $entry) {
            $ids["{$entry['name']}/{$entry['groupName']}/{$entry['role']}"] = $entry['membershipId'];
        }
        if (!isset($ids[$row])) {
            throw new RuntimeException("«{$row}» steht nicht in der Liste");
        }
        $this->response = $this->kernel->handle(Request::create(
            'POST',
            "/season-change/{$ids[$row]}/{$action}",
            $body + ['toSeasonId' => $this->changeList['toId']]
        ));
    }

    #[Then('/^stehen beim Saisonwechsel "([^"]*)"$/')]
    public function theListShows(string $expected): void
    {
        $this->iOpenTheSeasonChange();
        $actual = array_map(static fn (array $row): string => "{$row['name']}/{$row['groupName']}/{$row['role']}", $this->changeList['rows']);
        $wanted = $expected === '' ? [] : array_map('trim', explode(',', $expected));
        sort($actual);
        sort($wanted);
        if ($actual !== $wanted) {
            throw new RuntimeException(sprintf('Erwartet «%s», erhalten «%s»', implode(', ', $wanted), implode(', ', $actual)));
        }
    }

    /** Checks exit date and shirt number of a stored membership. */
    #[Then('/^hat "([^"]*)" in "([^"]*)" der Saison "([^"]*)" (den Austritt|die Rückennummer) "([^"]*)"$/')]
    public function theMembershipHas(string $name, string $group, string $season, string $what, string $value): void
    {
        foreach ($this->membershipDao->findByPerson($this->idOf($name)) as $membership) {
            if ($membership->getGroupId() === $this->groupId($group) && $membership->getSeasonId() === $this->seasonId($season)) {
                $actual = (string) ($what === 'den Austritt' ? $membership->getExitDate()?->format('Y-m-d') : $membership->getShirtNumber());
                $wanted = $value === 'Saisonende' ? $this->seasonDao->find($this->seasonId($season))?->getEndDate()?->format('Y-m-d') : $value;
                if ($actual !== $wanted) {
                    throw new RuntimeException("Erwartet «{$wanted}», erhalten «{$actual}»");
                }

                return;
            }
        }
        throw new RuntimeException("Keine Zuordnung von «{$name}» in «{$group}» ({$season})");
    }
}
