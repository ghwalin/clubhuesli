<?php

declare(strict_types=1);

namespace Clubhuesli\Behat;

use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Clubhuesli\Dao\HelperAssignmentTypeDao;
use Clubhuesli\Http\Request;
use Clubhuesli\Tests\Fake\InMemoryHelperAssignmentTypeDao;
use Clubhuesli\Uuid;
use PDO;
use RuntimeException;

/**
 * Steps of the helper assignments (sprint 4). Used by {@see FeatureContext}, which provides the kernel, the response
 * and the other data access objects.
 */
trait HelperSteps
{
    /** @var HelperAssignmentTypeDao Assignment types (Einsatzarten) of the scenario. */
    private HelperAssignmentTypeDao $helperTypeDao;

    /** @var PDO|null Connection of the MySQL backend, null for the in-memory backend. */
    private ?PDO $helperPdo = null;

    /**
     * Creates the data access of the helper assignments for the backend of the scenario.
     *
     * @param PDO|null $pdo Connection of the MySQL backend, null for in-memory data.
     */
    private function resetHelperData(?PDO $pdo): void
    {
        $this->helperPdo     = $pdo;
        $this->helperTypeDao = $pdo !== null ? new HelperAssignmentTypeDao($pdo) : new InMemoryHelperAssignmentTypeDao();
    }

    // ---------------------------------------------------------------------
    // Assignment types (Einsatzarten)
    // ---------------------------------------------------------------------

    /**
     * Creates an assignment type and expects it to be stored.
     *
     * @param TableNode $table Attributes (label, startOffsetMinutes, durationHours, description, infoUrl,
     *                         minimumAge, groups = names separated by commas, status).
     */
    #[Given('/^die Einsatzart ist erfasst:$/')]
    public function theAssignmentTypeIsStored(TableNode $table): void
    {
        $this->iCreateTheAssignmentType($table);
        $this->theRecordIsSaved();
    }

    /**
     * Stores an assignment type with the usual values (start 60 minutes before, 3.5 hours).
     *
     * @param string $label Label of the type.
     */
    #[Given('/^die Einsatzart "([^"]*)" ist erfasst$/')]
    public function theNamedAssignmentTypeIsStored(string $label): void
    {
        $this->response = $this->kernel->handle(Request::create('POST', '/helper/assignment-types', [
            'label' => $label, 'startOffsetMinutes' => -60, 'durationHours' => 3.5,
        ]));
        $this->theRecordIsSaved();
    }

    /**
     * Creates an assignment type through the API.
     *
     * @param TableNode $table Attributes of the type.
     */
    #[When('/^ich die Einsatzart erfasse:$/')]
    public function iCreateTheAssignmentType(TableNode $table): void
    {
        $this->response = $this->kernel->handle(
            Request::create('POST', '/helper/assignment-types', $this->assignmentTypePayload($table->getRowsHash()))
        );
    }

    /**
     * Creates an assignment type whose description is too long.
     *
     * @param int $length Number of characters of the description.
     */
    #[When('/^ich die Einsatzart mit einer Beschreibung von (\d+) Zeichen erfasse$/')]
    public function iCreateTheAssignmentTypeWithALongDescription(int $length): void
    {
        $this->response = $this->kernel->handle(Request::create('POST', '/helper/assignment-types', [
            'label' => 'Lange Beschreibung', 'startOffsetMinutes' => 0, 'durationHours' => 1, 'description' => str_repeat('x', $length),
        ]));
    }

    /**
     * Changes attributes of a stored assignment type; the other attributes stay as they are.
     *
     * @param string    $label Label of the stored type.
     * @param TableNode $table The attributes to change.
     */
    #[When('/^ich die Einsatzart "([^"]*)" ändere:$/')]
    public function iChangeTheAssignmentType(string $label, TableNode $table): void
    {
        $current = $this->assignmentTypeByLabel($label);
        $body    = array_intersect_key($current, array_flip([
            'label', 'startOffsetMinutes', 'durationHours', 'description', 'infoUrl', 'minimumAge', 'groupIds', 'status',
        ]));
        $this->response = $this->kernel->handle(Request::create(
            'PUT',
            '/helper/assignment-types/' . $current['id'],
            $this->assignmentTypePayload($table->getRowsHash()) + $body
        ));
    }

    /**
     * Sets the status of an assignment type to inactive or active.
     *
     * @param string $label Label of the type.
     * @param string $state «deaktiviere» or «aktiviere».
     */
    #[When('/^ich die Einsatzart "([^"]*)" (deaktiviere|aktiviere)$/')]
    public function iSwitchTheAssignmentType(string $label, string $state): void
    {
        $this->iChangeTheAssignmentType($label, new TableNode([['status', $state === 'deaktiviere' ? 'inaktiv' : 'aktiv']]));
    }

    /**
     * Deletes an assignment type.
     *
     * @param string $label Label of the type.
     */
    #[When('/^ich die Einsatzart "([^"]*)" lösche$/')]
    public function iDeleteTheAssignmentType(string $label): void
    {
        $current        = $this->assignmentTypeByLabel($label);
        $this->response = $this->kernel->handle(Request::create('DELETE', '/helper/assignment-types/' . $current['id']));
    }

    /**
     * Opens the list of the assignment types.
     *
     * @param string $only «nur aktiven» for the active ones only.
     */
    #[When('/^ich die (nur aktiven )?Einsatzarten abrufe$/')]
    public function iListTheAssignmentTypes(string $only = ''): void
    {
        $this->response = $this->kernel->handle(Request::create(
            'GET',
            '/helper/assignment-types',
            [],
            $only === '' ? [] : ['status' => 'aktiv']
        ));
    }

    /**
     * Marks an assignment type as used by an event type (the tables of the event types come with the next stories).
     *
     * @param string $label Label of the type.
     */
    #[Given('/^die Einsatzart "([^"]*)" wird in einer Anlassart verwendet$/')]
    public function theAssignmentTypeIsInUse(string $label): void
    {
        $id = $this->assignmentTypeByLabel($label)['id'];
        if ($this->helperTypeDao instanceof InMemoryHelperAssignmentTypeDao) {
            $this->helperTypeDao->markInUse($id);

            return;
        }
        $typeId = Uuid::generate();
        $this->helperPdo?->prepare('INSERT INTO helper_event_type (id, label) VALUES (UNHEX(:id), :label)')
            ->execute(['id' => Uuid::toHex($typeId), 'label' => 'Anlassart ' . $label]);
        $this->helperPdo?->prepare(
            'INSERT INTO helper_event_type_position (event_type_id, assignment_type_id, quantity) VALUES (UNHEX(:type), UNHEX(:assignment), 1)'
        )->execute(['type' => Uuid::toHex($typeId), 'assignment' => Uuid::toHex($id)]);
    }

    /**
     * Checks an attribute of a stored assignment type.
     *
     * @param string $label     Label of the type.
     * @param string $attribute German name of the attribute.
     * @param string $expected  Expected value.
     */
    #[Then('/^hat die Einsatzart "([^"]*)" (den Startoffset|die Dauer|das Mindestalter|die Beschreibung|die Info-URL|den Status) "([^"]*)"$/')]
    public function theAssignmentTypeHas(string $label, string $attribute, string $expected): void
    {
        $type = $this->assignmentTypeByLabel($label);
        $key  = match ($attribute) {
            'den Startoffset' => 'startOffsetMinutes',
            'die Dauer'       => 'durationHours',
            'das Mindestalter' => 'minimumAge',
            'die Beschreibung' => 'description',
            'die Info-URL'    => 'infoUrl',
            default           => 'status',
        };
        $actual = $type[$key] ?? '';
        $actual = is_float($actual) ? rtrim(rtrim(number_format($actual, 1, '.', ''), '0'), '.') : (string) $actual;
        $expected = $expected === '' ? '' : (is_numeric($expected) && str_contains($expected, '.') ? rtrim(rtrim($expected, '0'), '.') : $expected);
        if ($actual !== $expected) {
            throw new RuntimeException("Einsatzart «{$label}», {$attribute}: erwartet «{$expected}», erhalten «{$actual}»");
        }
    }

    /**
     * Checks that a stored assignment type requires a membership in one of the groups.
     *
     * @param string $label  Label of the type.
     * @param string $groups Names of the groups separated by commas; empty means no group.
     */
    #[Then('/^verlangt die Einsatzart "([^"]*)" eine der Gruppen "([^"]*)"$/')]
    public function theAssignmentTypeRequires(string $label, string $groups): void
    {
        $actual   = array_column($this->assignmentTypeByLabel($label)['groups'], 'name');
        $expected = array_values(array_filter(array_map('trim', explode(',', $groups))));
        sort($actual);
        sort($expected);
        if ($actual !== $expected) {
            throw new RuntimeException(sprintf(
                'Gruppen der Einsatzart «%s»: erwartet «%s», erhalten «%s»',
                $label,
                implode(', ', $expected),
                implode(', ', $actual)
            ));
        }
    }

    /**
     * Checks that an assignment type exists or not.
     *
     * @param string $label Label of the type.
     * @param string $not   «nicht» when it must not exist.
     */
    #[Then('/^existiert die Einsatzart "([^"]*)" (nicht )?mehr$/')]
    #[Then('/^existiert die Einsatzart "([^"]*)" (nicht)$/')]
    public function theAssignmentTypeExists(string $label, string $not = ''): void
    {
        $exists = $this->helperTypeDao->findByLabel($label) !== null;
        if ($exists === ($not !== '')) {
            throw new RuntimeException("Die Einsatzart «{$label}» " . ($exists ? 'existiert' : 'existiert nicht'));
        }
    }

    /**
     * Checks that the last list contains the given assignment types, in that order.
     *
     * @param string $labels Labels separated by commas.
     */
    #[Then('/^zeigt die Liste die Einsatzarten "([^"]*)"$/')]
    public function theListShowsTheAssignmentTypes(string $labels): void
    {
        $actual   = array_column($this->responseData()['assignmentTypes'] ?? [], 'label');
        $expected = array_values(array_filter(array_map('trim', explode(',', $labels))));
        if ($actual !== $expected) {
            throw new RuntimeException('Liste: erwartet «' . implode(', ', $expected) . '», erhalten «' . implode(', ', $actual) . '»');
        }
    }

    /**
     * Checks the fields reported as invalid by the last response.
     *
     * @param string $fields Field names separated by commas.
     */
    #[Then('/^werden die Felder "([^"]*)" markiert$/')]
    public function theFieldsAreMarked(string $fields): void
    {
        $actual   = array_column($this->responseData()['errors'] ?? [], 'field');
        $expected = array_map('trim', explode(',', $fields));
        sort($actual);
        sort($expected);
        if ($actual !== $expected) {
            throw new RuntimeException('Markierte Felder: erwartet «' . implode(', ', $expected) . '», erhalten «' . implode(', ', $actual) . '»');
        }
    }

    /**
     * Returns a stored assignment type as the API reports it.
     *
     * @param string $label Label of the type.
     *
     * @return array<string, mixed> The payload of the type.
     *
     * @throws RuntimeException When the type does not exist.
     */
    private function assignmentTypeByLabel(string $label): array
    {
        $type = $this->helperTypeDao->findByLabel($label);
        if ($type === null) {
            throw new RuntimeException("Einsatzart «{$label}» ist nicht erfasst");
        }
        $admin = new \Clubhuesli\Http\Session($this->userDao);
        $admin->login($this->userDao->getUser());
        $kernel = $this->buildKernel($this->userDao, $admin);
        $list   = $kernel->handle(Request::create('GET', '/helper/assignment-types'))->getData();
        foreach ($list['assignmentTypes'] ?? [] as $row) {
            if ($row['label'] === $label) {
                return $row;
            }
        }
        throw new RuntimeException("Einsatzart «{$label}» ist nicht lesbar");
    }

    /**
     * Turns the rows of a step table into the payload of an assignment type.
     *
     * @param array<string, string> $rows Table rows; `groups` lists group names separated by commas.
     *
     * @return array<string, mixed> The payload.
     */
    private function assignmentTypePayload(array $rows): array
    {
        $payload = [];
        foreach ($rows as $key => $value) {
            if ($key === 'groups') {
                $payload['groupIds'] = array_map(
                    fn (string $name): string => $name === '?unbekannt' ? Uuid::generate() : $this->groupId($name),
                    array_values(array_filter(array_map('trim', explode(',', $value))))
                );
                continue;
            }
            $payload[$key] = $value;
        }

        return $payload;
    }
}
