<?php

declare(strict_types=1);

namespace Clubhuesli\Behat;

use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Clubhuesli\Dao\HelperAssignmentTypeDao;
use Clubhuesli\Dao\HelperEventTypeDao;
use Clubhuesli\Http\Request;
use Clubhuesli\Tests\Fake\InMemoryHelperAssignmentTypeDao;
use Clubhuesli\Tests\Fake\InMemoryHelperEventTypeDao;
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

    /** @var HelperEventTypeDao Event types (Anlassarten) of the scenario. */
    private HelperEventTypeDao $helperEventTypeDao;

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
        $this->helperEventTypeDao = $pdo !== null
            ? new HelperEventTypeDao($pdo)
            : new InMemoryHelperEventTypeDao($this->helperTypeDao instanceof InMemoryHelperAssignmentTypeDao ? $this->helperTypeDao : null);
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

    // ---------------------------------------------------------------------
    // Event types (Anlassarten)
    // ---------------------------------------------------------------------

    /**
     * Creates an event type with positions through the API.
     *
     * @param string    $label Label of the event type.
     * @param TableNode $table Positions with the columns Einsatzart and Anzahl.
     */
    #[When('/^ich die Anlassart "([^"]*)" mit diesen Einsätzen erfasse:$/')]
    public function iCreateTheEventType(string $label, TableNode $table): void
    {
        $this->response = $this->kernel->handle(Request::create('POST', '/helper/event-types', [
            'label' => $label, 'positions' => $this->eventTypePositions($table),
        ]));
    }

    /**
     * Creates an event type and expects it to be stored.
     *
     * @param string    $label Label of the event type.
     * @param TableNode $table Positions with the columns Einsatzart and Anzahl.
     */
    #[Given('/^die Anlassart "([^"]*)" ist erfasst mit diesen Einsätzen:$/')]
    public function theEventTypeIsStored(string $label, TableNode $table): void
    {
        $this->iCreateTheEventType($label, $table);
        $this->theRecordIsSaved();
    }

    /**
     * Creates an event type without positions (the API must refuse it).
     *
     * @param string $label Label of the event type.
     */
    #[When('/^ich die Anlassart "([^"]*)" ohne Einsätze erfasse$/')]
    public function iCreateTheEventTypeWithoutPositions(string $label): void
    {
        $this->response = $this->kernel->handle(Request::create('POST', '/helper/event-types', ['label' => $label, 'positions' => []]));
    }

    /**
     * Replaces all positions of a stored event type.
     *
     * @param string    $label Label of the event type.
     * @param TableNode $table Positions with the columns Einsatzart and Anzahl.
     */
    #[When('/^ich die Einsätze der Anlassart "([^"]*)" ersetze durch:$/')]
    public function iReplaceThePositions(string $label, TableNode $table): void
    {
        $this->updateEventType($label, ['positions' => $this->eventTypePositions($table)]);
    }

    /**
     * Sets the quantity of one assignment type in a stored event type.
     *
     * @param string $assignment Label of the assignment type.
     * @param string $label      Label of the event type.
     * @param string $quantity   The new quantity.
     */
    #[When('/^ich in der Anlassart "([^"]*)" die Anzahl "([^"]*)" auf (-?\d+) setze$/')]
    public function iSetTheQuantity(string $label, string $assignment, string $quantity): void
    {
        $positions = $this->currentPositions($label);
        $id        = $this->assignmentTypeId($assignment);
        foreach ($positions as $index => $position) {
            if ($position['assignmentTypeId'] === $id) {
                $positions[$index]['quantity'] = (int) $quantity;
            }
        }
        $this->updateEventType($label, ['positions' => $positions]);
    }

    /**
     * Removes an assignment type from a stored event type.
     *
     * @param string $label      Label of the event type.
     * @param string $assignment Label of the assignment type.
     */
    #[When('/^ich in der Anlassart "([^"]*)" den Einsatz "([^"]*)" entferne$/')]
    public function iRemoveThePosition(string $label, string $assignment): void
    {
        $id = $this->assignmentTypeId($assignment);
        $this->updateEventType($label, ['positions' => array_values(array_filter(
            $this->currentPositions($label),
            static fn (array $position): bool => $position['assignmentTypeId'] !== $id
        ))]);
    }

    /**
     * Adds an assignment type to a stored event type.
     *
     * @param string $label      Label of the event type.
     * @param string $assignment Label of the assignment type.
     * @param int    $quantity   Quantity.
     */
    #[When('/^ich der Anlassart "([^"]*)" die Einsatzart "([^"]*)" mit Anzahl (-?\d+) zuordne$/')]
    public function iAddAPosition(string $label, string $assignment, int $quantity): void
    {
        $positions   = $this->currentPositions($label);
        $positions[] = ['assignmentTypeId' => $this->assignmentTypeId($assignment), 'quantity' => $quantity];
        $this->updateEventType($label, ['positions' => $positions]);
    }

    /**
     * Renames a stored event type.
     *
     * @param string $label    Label of the event type.
     * @param string $newLabel New label.
     */
    #[When('/^ich die Anlassart "([^"]*)" umbenenne in "([^"]*)"$/')]
    public function iRenameTheEventType(string $label, string $newLabel): void
    {
        $this->updateEventType($label, ['label' => $newLabel]);
    }

    /**
     * Sets a stored event type to inactive or active.
     *
     * @param string $label Label of the event type.
     * @param string $state «deaktiviere» or «aktiviere».
     */
    #[When('/^ich die Anlassart "([^"]*)" (deaktiviere|aktiviere)$/')]
    public function iSwitchTheEventType(string $label, string $state): void
    {
        $this->updateEventType($label, ['status' => $state === 'deaktiviere' ? 'inaktiv' : 'aktiv']);
    }

    /**
     * Deletes an event type.
     *
     * @param string $label Label of the event type.
     */
    #[When('/^ich die Anlassart "([^"]*)" lösche$/')]
    public function iDeleteTheEventType(string $label): void
    {
        $this->response = $this->kernel->handle(Request::create('DELETE', '/helper/event-types/' . $this->eventTypeId($label)));
    }

    /**
     * Duplicates an event type.
     *
     * @param string $label Label of the event type.
     */
    #[When('/^ich die Anlassart "([^"]*)" dupliziere$/')]
    public function iDuplicateTheEventType(string $label): void
    {
        $this->response = $this->kernel->handle(Request::create('POST', '/helper/event-types/' . $this->eventTypeId($label) . '/duplicate'));
    }

    /**
     * Opens the list of the event types.
     *
     * @param string $only «nur aktiven » for the active ones only.
     */
    #[When('/^ich die (nur aktiven )?Anlassarten abrufe$/')]
    public function iListTheEventTypes(string $only = ''): void
    {
        $this->response = $this->kernel->handle(Request::create(
            'GET',
            '/helper/event-types',
            [],
            $only === '' ? [] : ['status' => 'aktiv']
        ));
    }

    /**
     * Marks an event type as used by a captured event (the events come with a later story).
     *
     * @param string $label Label of the event type.
     */
    #[Given('/^die Anlassart "([^"]*)" wird in einem Anlass verwendet$/')]
    public function theEventTypeIsInUse(string $label): void
    {
        $id = $this->eventTypeId($label);
        if ($this->helperEventTypeDao instanceof InMemoryHelperEventTypeDao) {
            $this->helperEventTypeDao->markInUse($id);

            return;
        }
        $this->helperPdo?->prepare(
            'INSERT INTO helper_event (id, label, event_type_id, event_date, start_time, end_time)'
            . " VALUES (UNHEX(:id), 'Anlass', UNHEX(:type), '2027-01-30', '18:00', '22:00')"
        )->execute(['id' => Uuid::toHex(Uuid::generate()), 'type' => Uuid::toHex($id)]);
    }

    /**
     * Checks that a stored event type has a position.
     *
     * @param string $label      Label of the event type.
     * @param string $assignment Label of the assignment type.
     * @param int    $quantity   Expected quantity.
     */
    #[Then('/^enthält die Anlassart "([^"]*)" den Einsatz "([^"]*)" mit Anzahl (\d+)$/')]
    public function theEventTypeContains(string $label, string $assignment, int $quantity): void
    {
        $id = $this->assignmentTypeId($assignment);
        foreach ($this->currentPositions($label) as $position) {
            if ($position['assignmentTypeId'] === $id) {
                if ($position['quantity'] !== $quantity) {
                    throw new RuntimeException("Anlassart «{$label}», «{$assignment}»: erwartet Anzahl {$quantity}, erhalten {$position['quantity']}");
                }

                return;
            }
        }
        throw new RuntimeException("Die Anlassart «{$label}» enthält «{$assignment}» nicht");
    }

    /**
     * Checks that a stored event type does not have a position.
     *
     * @param string $label      Label of the event type.
     * @param string $assignment Label of the assignment type.
     */
    #[Then('/^enthält die Anlassart "([^"]*)" den Einsatz "([^"]*)" nicht$/')]
    public function theEventTypeDoesNotContain(string $label, string $assignment): void
    {
        $id = $this->assignmentTypeId($assignment);
        foreach ($this->currentPositions($label) as $position) {
            if ($position['assignmentTypeId'] === $id) {
                throw new RuntimeException("Die Anlassart «{$label}» enthält «{$assignment}»");
            }
        }
    }

    /**
     * Checks the status of a stored event type.
     *
     * @param string $label  Label of the event type.
     * @param string $status Expected status.
     */
    #[Then('/^hat die Anlassart "([^"]*)" den Status "([^"]*)"$/')]
    public function theEventTypeHasStatus(string $label, string $status): void
    {
        $type = $this->helperEventTypeDao->findByLabel($label);
        if ($type === null || $type->getStatus()->value !== $status) {
            throw new RuntimeException("Anlassart «{$label}»: erwarteter Status «{$status}»");
        }
    }

    /**
     * Checks whether an event type exists.
     *
     * @param string $label Label of the event type.
     * @param string $not   «nicht» when it must not exist.
     */
    #[Then('/^existiert die Anlassart "([^"]*)" (nicht)$/')]
    #[Then('/^existiert die Anlassart "([^"]*)"()$/')]
    public function theEventTypeExists(string $label, string $not = ''): void
    {
        $exists = $this->helperEventTypeDao->findByLabel($label) !== null;
        if ($exists === ($not !== '')) {
            throw new RuntimeException("Die Anlassart «{$label}» " . ($exists ? 'existiert' : 'existiert nicht'));
        }
    }

    /**
     * Checks the last list of event types: label, total number of assignments and status per row.
     *
     * @param TableNode $table Columns Bezeichnung, Einsätze, Status.
     */
    #[Then('/^zeigt die Liste der Anlassarten:$/')]
    public function theEventTypeListShows(TableNode $table): void
    {
        $actual = $this->responseData()['eventTypes'] ?? [];
        $rows   = $table->getHash();
        if (count($actual) !== count($rows)) {
            throw new RuntimeException(sprintf('Die Liste hat %d statt %d Anlassarten', count($actual), count($rows)));
        }
        foreach ($rows as $index => $row) {
            $values = [
                'Bezeichnung' => $actual[$index]['label'],
                'Einsätze'    => (string) $actual[$index]['totalQuantity'],
                'Status'      => $actual[$index]['status'],
            ];
            foreach ($row as $column => $expected) {
                if ($values[$column] !== $expected) {
                    throw new RuntimeException("Zeile " . ($index + 1) . ", {$column}: erwartet «{$expected}», erhalten «{$values[$column]}»");
                }
            }
        }
    }

    /**
     * Checks the label of the event type in the last response.
     *
     * @param string $label Expected label.
     */
    #[Then('/^heisst die neue Anlassart "([^"]*)"$/')]
    public function theNewEventTypeIsCalled(string $label): void
    {
        $actual = $this->responseData()['eventType']['label'] ?? null;
        if ($actual !== $label) {
            throw new RuntimeException("Erwartet «{$label}», erhalten «{$actual}»");
        }
    }

    /**
     * Returns the id of a stored assignment type, whoever is logged in.
     *
     * @param string $label Label of the assignment type.
     *
     * @return string The id.
     *
     * @throws RuntimeException When the assignment type does not exist.
     */
    private function assignmentTypeId(string $label): string
    {
        $type = $this->helperTypeDao->findByLabel($label);
        if ($type === null) {
            throw new RuntimeException("Einsatzart «{$label}» ist nicht erfasst");
        }

        return (string) $type->getId();
    }

    /**
     * Returns the id of a stored event type.
     *
     * @param string $label Label of the event type.
     *
     * @return string The id.
     *
     * @throws RuntimeException When the event type does not exist.
     */
    private function eventTypeId(string $label): string
    {
        $type = $this->helperEventTypeDao->findByLabel($label);
        if ($type === null) {
            throw new RuntimeException("Anlassart «{$label}» ist nicht erfasst");
        }

        return (string) $type->getId();
    }

    /**
     * Returns the positions of a stored event type.
     *
     * @param string $label Label of the event type.
     *
     * @return array<int, array{assignmentTypeId: string, quantity: int}> The positions.
     */
    private function currentPositions(string $label): array
    {
        return $this->helperEventTypeDao->find($this->eventTypeId($label))?->getPositions() ?? [];
    }

    /**
     * Changes attributes of a stored event type; the other attributes stay as they are.
     *
     * @param string               $label   Label of the event type.
     * @param array<string, mixed> $changes The attributes to change (label, status, positions).
     */
    private function updateEventType(string $label, array $changes): void
    {
        $type = $this->helperEventTypeDao->find($this->eventTypeId($label));
        $body = [
            'label' => $type?->getLabel(), 'status' => $type?->getStatus()->value, 'positions' => $type?->getPositions(),
        ];
        $this->response = $this->kernel->handle(Request::create(
            'PUT',
            '/helper/event-types/' . $this->eventTypeId($label),
            $changes + $body
        ));
    }

    /**
     * Turns a step table into the positions of the API.
     *
     * @param TableNode $table Columns Einsatzart and Anzahl; the label «?unbekannt» stands for a missing assignment type.
     *
     * @return array<int, array{assignmentTypeId: string, quantity: string}> The positions.
     */
    private function eventTypePositions(TableNode $table): array
    {
        $positions = [];
        foreach ($table->getHash() as $row) {
            $positions[] = [
                'assignmentTypeId' => $row['Einsatzart'] === '?unbekannt' ? Uuid::generate() : $this->assignmentTypeId($row['Einsatzart']),
                'quantity'         => $row['Anzahl'],
            ];
        }

        return $positions;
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
