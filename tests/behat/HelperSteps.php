<?php

declare(strict_types=1);

namespace Clubhuesli\Behat;

use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Clubhuesli\Dao\HelperAssignmentTypeDao;
use Clubhuesli\Dao\HelperEventDao;
use Clubhuesli\Dao\HelperEventTypeDao;
use Clubhuesli\Http\Request;
use Clubhuesli\Tests\Fake\InMemoryHelperAssignmentTypeDao;
use Clubhuesli\Tests\Fake\InMemoryHelperEventDao;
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

    /** @var HelperEventDao Helper events (Anlässe) of the scenario. */
    private HelperEventDao $helperEventDao;

    /** @var \Clubhuesli\Dao\HelperQuotaDao Mandatory assignments of the scenario. */
    private \Clubhuesli\Dao\HelperQuotaDao $helperQuotaDao;

    /** @var \Clubhuesli\Dao\HelperCalloutDao Callouts of the scenario. */
    private \Clubhuesli\Dao\HelperCalloutDao $helperCalloutDao;

    /** @var \Clubhuesli\Dao\MailQueueDao Queue of the mails of the callouts. */
    private \Clubhuesli\Dao\MailQueueDao $mailQueueDao;

    /** @var array<string, int> Result of the last run of the mail queue. */
    private array $lastQueueRun = ['sent' => 0, 'failed' => 0];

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
        $this->mailQueueDao = $pdo !== null ? new \Clubhuesli\Dao\MailQueueDao($pdo) : new \Clubhuesli\Tests\Fake\InMemoryMailQueueDao();
        $this->groupMailDao = $pdo !== null ? new \Clubhuesli\Dao\GroupMailDao($pdo) : new \Clubhuesli\Tests\Fake\InMemoryGroupMailDao();
        $this->deliveredMails = null;
        $this->helperQuotaDao = $pdo !== null ? new \Clubhuesli\Dao\HelperQuotaDao($pdo) : new \Clubhuesli\Tests\Fake\InMemoryHelperQuotaDao();
        $this->helperCalloutDao = $pdo !== null ? new \Clubhuesli\Dao\HelperCalloutDao($pdo) : new \Clubhuesli\Tests\Fake\InMemoryHelperCalloutDao();
        $this->helperTypeDao = $pdo !== null ? new HelperAssignmentTypeDao($pdo) : new InMemoryHelperAssignmentTypeDao();
        if ($pdo !== null) {
            $this->helperEventDao     = new HelperEventDao($pdo);
            $this->helperEventTypeDao = new HelperEventTypeDao($pdo);
        } else {
            $this->helperEventDao     = new InMemoryHelperEventDao();
            $this->helperEventTypeDao = new InMemoryHelperEventTypeDao(
                $this->helperTypeDao instanceof InMemoryHelperAssignmentTypeDao ? $this->helperTypeDao : null,
                $this->helperEventDao
            );
        }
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
        $this->iChangeTheAssignmentType($label, new TableNode([['status', $state === 'deaktiviere' ? 'inactive' : 'active']]));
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
            $only === '' ? [] : ['status' => 'active']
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
        $this->updateEventType($label, ['status' => $state === 'deaktiviere' ? 'inactive' : 'active']);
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
            $only === '' ? [] : ['status' => 'active']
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

    // ---------------------------------------------------------------------
    // Events (Anlässe), shifts and assignments
    // ---------------------------------------------------------------------

    /**
     * Creates an event through the API.
     *
     * @param TableNode $table Attributes (label, eventType = label of the event type, date, startTime, endTime, shiftCount,
     *                         shifts = «09:00-12:00, 12:00-15:00», location, remark).
     */
    #[When('/^ich den Anlass erfasse:$/')]
    public function iCreateTheHelperEvent(TableNode $table): void
    {
        $this->response = $this->kernel->handle(Request::create('POST', '/helper/events', $this->helperEventPayload($table->getRowsHash())));
    }

    /**
     * Creates an event and expects it to be stored.
     *
     * @param TableNode $table Attributes of the event.
     */
    #[Given('/^der Anlass ist erfasst:$/')]
    public function theHelperEventIsStored(TableNode $table): void
    {
        $this->iCreateTheHelperEvent($table);
        $this->theRecordIsSaved();
    }

    /**
     * Changes attributes of a stored event; the other attributes stay as they are.
     *
     * @param string    $label Label of the event.
     * @param TableNode $table The attributes to change.
     */
    #[When('/^ich den Anlass "([^"]*)" ändere:$/')]
    public function iChangeTheHelperEvent(string $label, TableNode $table): void
    {
        $event = $this->helperEventByLabel($label);
        $this->response = $this->kernel->handle(Request::create(
            'PUT',
            '/helper/events/' . $event->getId(),
            $this->helperEventPayload($table->getRowsHash()) + [
                'label' => $event->getLabel(), 'date' => $event->getDate(),
                'startTime' => $event->getStartTime(), 'endTime' => $event->getEndTime(),
            ]
        ));
    }

    /**
     * Sets the shifts of an event, which changes their number.
     *
     * @param string $label   Label of the event.
     * @param string $shifts  Times «09:00-12:00, 12:00-15:00».
     * @param string $confirm Non-empty when the loss of registrations is confirmed.
     */
    #[When('/^ich die Schichten des Anlasses "([^"]*)" setze auf "([^"]*)"( und bestätige(?: ohne Mail)?)?$/')]
    public function iSetTheShifts(string $label, string $shifts, string $confirm = ''): void
    {
        $event = $this->helperEventByLabel($label);
        $this->response = $this->kernel->handle(Request::create('PUT', '/helper/events/' . $event->getId(), [
            'label' => $event->getLabel(), 'date' => $event->getDate(),
            'startTime' => $event->getStartTime(), 'endTime' => $event->getEndTime(),
            'shifts' => $this->shiftList($shifts), 'confirm' => $confirm !== '', 'notify' => !str_contains($confirm, 'ohne Mail'),
        ]));
    }

    /**
     * Registers a helper in a shift of an event, as the registration of a later story will.
     *
     * @param string $name   Name of the helper.
     * @param int    $number Number of the shift.
     * @param string $label  Label of the event.
     */
    #[Given('/^"([^"]*)" ist in Schicht (\d+) des Anlasses "([^"]*)" für einen Einsatz(?: mit Gutschrift "([^"]*)")? angemeldet$/')]
    public function aHelperIsRegistered(string $name, int $number, string $label, ?string $credit = null): void
    {
        [$first, $last] = explode(' ', $name, 2) + [1 => 'Muster'];
        $person = new \Clubhuesli\Model\NaturalPerson();
        $person->setFirstName($first);
        $person->setLastName($last);
        $person->setEmail(mb_strtolower($first . '.' . $last) . '@example.org');
        $personId = $this->personDao->save($person);
        $event = $this->helperEventByLabel($label);
        $this->helperRegister($event, $number, (string) $personId, $credit === null ? null : $this->idOf($credit));
    }

    /**
     * Opens an event with its shifts.
     *
     * @param string $label Label of the event.
     */
    #[When('/^ich den Anlass "([^"]*)" abrufe$/')]
    public function iOpenTheHelperEvent(string $label): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/helper/events/' . $this->helperEventByLabel($label)->getId()));
    }

    /**
     * Lists the events.
     */
    #[When('/^ich die Anlässe abrufe$/')]
    public function iListTheHelperEvents(): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/helper/events'));
    }

    /**
     * Adds an assignment of an assignment type to a shift.
     *
     * @param string $assignment Label of the assignment type.
     * @param int    $number     Number of the shift.
     * @param string $label      Label of the event.
     */
    #[When('/^ich dem Anlass "([^"]*)" in Schicht (\d+) einen Einsatz "([^"]*)" hinzufüge$/')]
    public function iAddAnAssignment(string $label, int $number, string $assignment): void
    {
        $event = $this->helperEventByLabel($label);
        $this->response = $this->kernel->handle(Request::create('POST', '/helper/events/' . $event->getId() . '/assignments', [
            'assignmentTypeId' => $this->assignmentTypeId($assignment), 'shiftNumber' => $number,
        ]));
    }

    /**
     * Removes the first assignment with a label from an event.
     *
     * @param string $assignment Label of the assignment.
     * @param string $label      Label of the event.
     * @param string $confirm    Non-empty when the removal is confirmed.
     */
    #[When('/^ich im Anlass "([^"]*)" einen Einsatz "([^"]*)" entferne( und bestätige)?$/')]
    public function iRemoveAnAssignment(string $label, string $assignment, string $confirm = ''): void
    {
        $found = $this->findAssignment($this->helperEventByLabel($label), $assignment);
        $this->response = $this->kernel->handle(Request::create(
            'DELETE',
            '/helper/assignments/' . $found->getId(),
            [],
            $confirm === '' ? [] : ['confirm' => '1']
        ));
    }

    /**
     * Overrides the times of the first assignment with a label.
     *
     * @param string $assignment Label of the assignment.
     * @param string $label      Label of the event.
     * @param string $start      Start `YYYY-MM-DD HH:MM`.
     * @param string $end        End `YYYY-MM-DD HH:MM`.
     */
    #[When('/^ich im Anlass "([^"]*)" beim Einsatz "([^"]*)" die Zeit auf "([^"]*)" bis "([^"]*)" setze$/')]
    public function iOverrideTheTimes(string $label, string $assignment, string $start, string $end): void
    {
        $found = $this->findAssignment($this->helperEventByLabel($label), $assignment);
        $this->response = $this->kernel->handle(Request::create('PUT', '/helper/assignments/' . $found->getId(), [
            'startAt' => $start, 'endAt' => $end,
        ]));
    }

    /**
     * Cancels an event or takes the cancellation back.
     *
     * @param string $label  Label of the event.
     * @param string $action «absage», «ohne Mail absage» or «reaktiviere».
     */
    #[When('/^ich den Anlass "([^"]*)" (absage|reaktiviere|ohne Mail absage)$/')]
    public function iCancelTheHelperEvent(string $label, string $action): void
    {
        $this->response = $this->kernel->handle(Request::create(
            'POST',
            '/helper/events/' . $this->helperEventByLabel($label)->getId() . '/' . ($action === 'reaktiviere' ? 'reactivate' : 'cancel'),
            $action === 'ohne Mail absage' ? ['notify' => false] : []
        ));
    }

    /**
     * Deletes an event.
     *
     * @param string $label Label of the event.
     */
    #[When('/^ich den Anlass "([^"]*)" lösche$/')]
    public function iDeleteTheHelperEvent(string $label): void
    {
        $this->response = $this->kernel->handle(Request::create('DELETE', '/helper/events/' . $this->helperEventByLabel($label)->getId()));
    }

    /**
     * Changes a stored event type after events were captured with it.
     *
     * @param string $label    Label of the event type.
     * @param string $assignment Label of the assignment type whose quantity changes.
     * @param int    $quantity The new quantity.
     */
    #[When('/^ich nachträglich in der Anlassart "([^"]*)" die Anzahl "([^"]*)" auf (\d+) erhöhe$/')]
    public function iRaiseTheQuantityLater(string $label, string $assignment, int $quantity): void
    {
        $this->iSetTheQuantity($label, $assignment, (string) $quantity);
        $this->theRecordIsSaved();
    }

    /**
     * Changes the duration of a stored assignment type.
     *
     * @param string $label Label of the assignment type.
     * @param string $hours New duration in hours.
     */
    #[When('/^ich nachträglich die Dauer der Einsatzart "([^"]*)" auf "([^"]*)" Stunden ändere$/')]
    public function iChangeTheDurationLater(string $label, string $hours): void
    {
        $this->iChangeTheAssignmentType($label, new TableNode([['durationHours', $hours]]));
        $this->theRecordIsSaved();
    }

    /**
     * Checks the number of assignments of an event.
     *
     * @param string $label Label of the event.
     * @param int    $count Expected number.
     */
    #[Then('/^hat der Anlass "([^"]*)" (\d+) Einsätze$/')]
    public function theHelperEventHasAssignments(string $label, int $count): void
    {
        $actual = count($this->allAssignments($this->helperEventByLabel($label)));
        if ($actual !== $count) {
            throw new RuntimeException("Anlass «{$label}»: erwartet {$count} Einsätze, erhalten {$actual}");
        }
    }

    /**
     * Checks the number of shifts of an event.
     *
     * @param string $label Label of the event.
     * @param int    $count Expected number.
     */
    #[Then('/^hat der Anlass "([^"]*)" (\d+) Schichten?$/')]
    public function theHelperEventHasShifts(string $label, int $count): void
    {
        $actual = count($this->helperEventByLabel($label)->getShifts());
        if ($actual !== $count) {
            throw new RuntimeException("Anlass «{$label}»: erwartet {$count} Schichten, erhalten {$actual}");
        }
    }

    /**
     * Checks the number of assignments of one shift.
     *
     * @param int    $number Number of the shift.
     * @param string $label  Label of the event.
     * @param int    $count  Expected number.
     */
    #[Then('/^hat Schicht (\d+) des Anlasses "([^"]*)" (\d+) Einsätze$/')]
    public function theShiftHasAssignments(int $number, string $label, int $count): void
    {
        foreach ($this->helperEventByLabel($label)->getShifts() as $shift) {
            if ($shift->getNumber() === $number) {
                if (count($shift->getAssignments()) !== $count) {
                    throw new RuntimeException("Schicht {$number}: erwartet {$count} Einsätze, erhalten " . count($shift->getAssignments()));
                }

                return;
            }
        }
        throw new RuntimeException("Schicht {$number} existiert nicht");
    }

    /**
     * Checks the times of a shift.
     *
     * @param int    $number Number of the shift.
     * @param string $label  Label of the event.
     * @param string $times  Expected times «09:00-12:00».
     */
    #[Then('/^hat Schicht (\d+) des Anlasses "([^"]*)" die Zeiten "([^"]*)"$/')]
    public function theShiftHasTimes(int $number, string $label, string $times): void
    {
        foreach ($this->helperEventByLabel($label)->getShifts() as $shift) {
            if ($shift->getNumber() === $number) {
                $actual = $shift->getStartTime() . '-' . $shift->getEndTime();
                if ($actual !== $times) {
                    throw new RuntimeException("Schicht {$number}: erwartet {$times}, erhalten {$actual}");
                }

                return;
            }
        }
        throw new RuntimeException("Schicht {$number} existiert nicht");
    }

    /**
     * Checks the times of the first assignment with a label in an event.
     *
     * @param string $assignment Label of the assignment.
     * @param string $label      Label of the event.
     * @param string $times      Expected times «2027-03-14 17:00-2027-03-14 21:30».
     */
    #[Then('/^hat im Anlass "([^"]*)" der Einsatz "([^"]*)" die Zeit "([^"]*)" bis "([^"]*)"$/')]
    public function theAssignmentHasTimes(string $label, string $assignment, string $start, string $end): void
    {
        $found = $this->findAssignment($this->helperEventByLabel($label), $assignment);
        if ($found->getStartAt() !== $start || $found->getEndAt() !== $end) {
            throw new RuntimeException("Einsatz «{$assignment}»: erwartet {$start} bis {$end}, erhalten {$found->getStartAt()} bis {$found->getEndAt()}");
        }
    }

    /**
     * Checks the status and the saison of an event.
     *
     * @param string $label     Label of the event.
     * @param string $attribute «den Status» or «die Saison».
     * @param string $expected  Expected value; for the season its name, empty for none.
     */
    #[Then('/^hat der Anlass "([^"]*)" (den Status|die Saison) "([^"]*)"$/')]
    public function theHelperEventHas(string $label, string $attribute, string $expected): void
    {
        $event = $this->helperEventByLabel($label);
        $actual = $attribute === 'den Status'
            ? $event->getStatus()->value
            : ($event->getSeasonId() === null ? '' : (string) $this->seasonDao->find($event->getSeasonId())?->getName());
        if ($actual !== $expected) {
            throw new RuntimeException("Anlass «{$label}», {$attribute}: erwartet «{$expected}», erhalten «{$actual}»");
        }
    }

    /**
     * Checks that the last response carries a warning.
     *
     * @param string $text Text of the warning (part of it).
     */
    #[Then('/^erhalte ich die Warnung "([^"]*)"$/')]
    public function iGetTheWarning(string $text): void
    {
        foreach ($this->responseData()['warnings'] ?? [] as $warning) {
            if (str_contains((string) $warning, $text)) {
                return;
            }
        }
        throw new RuntimeException("Keine Warnung mit «{$text}»: " . json_encode($this->responseData()['warnings'] ?? [], JSON_UNESCAPED_UNICODE));
    }

    /**
     * Checks that the last response carries no warning.
     */
    #[Then('/^erhalte ich keine Warnung$/')]
    public function iGetNoWarning(): void
    {
        if (($this->responseData()['warnings'] ?? []) !== []) {
            throw new RuntimeException('Unerwartete Warnung: ' . json_encode($this->responseData()['warnings'], JSON_UNESCAPED_UNICODE));
        }
    }

    /**
     * Checks that an event exists or not.
     *
     * @param string $label Label of the event.
     * @param string $not   «nicht» when it must not exist.
     */
    #[Then('/^existiert der Anlass "([^"]*)" (nicht)$/')]
    public function theHelperEventExists(string $label, string $not = ''): void
    {
        $exists = $this->findHelperEvent($label) !== null;
        if ($exists === ($not !== '')) {
            throw new RuntimeException("Der Anlass «{$label}» " . ($exists ? 'existiert' : 'existiert nicht'));
        }
    }

    /**
     * Checks the list of events of the last response.
     *
     * @param string $labels Labels separated by commas, in order.
     */
    #[Then('/^zeigt die Liste die Anlässe "([^"]*)"$/')]
    public function theListShowsTheHelperEvents(string $labels): void
    {
        $actual   = array_column($this->responseData()['events'] ?? [], 'label');
        $expected = array_values(array_filter(array_map('trim', explode(',', $labels))));
        if ($actual !== $expected) {
            throw new RuntimeException('Liste: erwartet «' . implode(', ', $expected) . '», erhalten «' . implode(', ', $actual) . '»');
        }
    }

    /**
     * Finds an event by label.
     *
     * @param string $label Label of the event.
     *
     * @return \Clubhuesli\Model\HelperEvent|null The event.
     */
    private function findHelperEvent(string $label): ?\Clubhuesli\Model\HelperEvent
    {
        foreach ($this->helperEventDao->findAll() as $event) {
            if ($event->getLabel() === $label) {
                return $event;
            }
        }

        return null;
    }

    /**
     * Returns a stored event or fails.
     *
     * @param string $label Label of the event.
     *
     * @return \Clubhuesli\Model\HelperEvent The event.
     */
    private function helperEventByLabel(string $label): \Clubhuesli\Model\HelperEvent
    {
        return $this->findHelperEvent($label) ?? throw new RuntimeException("Anlass «{$label}» ist nicht erfasst");
    }

    /**
     * Lists all assignments of an event.
     *
     * @param \Clubhuesli\Model\HelperEvent $event The event.
     *
     * @return array<int, \Clubhuesli\Model\HelperAssignment> The assignments of all shifts.
     */
    private function allAssignments(\Clubhuesli\Model\HelperEvent $event): array
    {
        $all = [];
        foreach ($event->getShifts() as $shift) {
            array_push($all, ...$shift->getAssignments());
        }

        return $all;
    }

    /**
     * Finds the first assignment with a label.
     *
     * @param \Clubhuesli\Model\HelperEvent $event The event.
     * @param string                        $label Label of the assignment.
     *
     * @return \Clubhuesli\Model\HelperAssignment The assignment.
     */
    private function findAssignment(\Clubhuesli\Model\HelperEvent $event, string $label): \Clubhuesli\Model\HelperAssignment
    {
        foreach ($this->allAssignments($event) as $assignment) {
            if ($assignment->getLabel() === $label) {
                return $assignment;
            }
        }
        throw new RuntimeException("Der Anlass hat keinen Einsatz «{$label}»");
    }

    /**
     * Registers a person in the first assignment of a shift (without the rules of the registration).
     *
     * @param \Clubhuesli\Model\HelperEvent $event    The event.
     * @param int                           $number   Number of the shift.
     * @param string                        $personId Id of the person.
     * @param string|null                   $creditedId Id of the player who gets the credit.
     */
    private function helperRegister(\Clubhuesli\Model\HelperEvent $event, int $number, string $personId, ?string $creditedId = null): void
    {
        $values = null;
        foreach ($event->getShifts() as $shift) {
            if ($shift->getNumber() === $number && $shift->getAssignments() !== []) {
                $assignments = $shift->getAssignments();
                $values      = $assignments[0]->toStorage();
                $values['helperId'] = $personId;
                $values['creditedPersonId'] = $creditedId;
                $values['status']   = 'signed_up';
                $assignments[0]     = \Clubhuesli\Model\HelperAssignment::fromStorage($values);
                $shift->setAssignments($assignments);
            }
        }
        if ($values === null) {
            throw new RuntimeException("Schicht {$number} hat keinen Einsatz");
        }
        $this->helperEventDao->save($event);
    }

    /**
     * Turns «09:00-12:00, 12:00-15:00» into the shifts of the API.
     *
     * @param string $shifts The times.
     *
     * @return array<int, array{startTime: string, endTime: string}> The shifts.
     */
    private function shiftList(string $shifts): array
    {
        $list = [];
        foreach (array_filter(array_map('trim', explode(',', $shifts))) as $times) {
            $parts  = explode('-', $times) + [1 => ''];
            $list[] = ['startTime' => $parts[0], 'endTime' => $parts[1]];
        }

        return $list;
    }

    /**
     * Turns the rows of a step table into the payload of an event.
     *
     * @param array<string, string> $rows Table rows.
     *
     * @return array<string, mixed> The payload.
     */
    private function helperEventPayload(array $rows): array
    {
        $payload = [];
        foreach ($rows as $key => $value) {
            if ($key === 'eventType') {
                $payload['eventTypeId'] = $this->eventTypeId($value);
            } elseif ($key === 'shifts') {
                $payload['shifts'] = $this->shiftList($value);
            } elseif ($key === 'games') {
                $payload['gameIds'] = $value === '' ? [] : array_map(fn (string $title): string => $this->eventIdOf(trim($title)), explode(',', $value));
            } elseif ($key === 'shiftCount') {
                $payload['shiftCount'] = ctype_digit($value) ? (int) $value : $value;
            } elseif ($key === 'date' && preg_match('/^(in|vor) (\d+) Tagen$/', $value, $matches) === 1) {
                $payload['date'] = (new \DateTimeImmutable('today'))->modify(($matches[1] === 'in' ? '+' : '-') . $matches[2] . ' days')->format('Y-m-d');
            } else {
                $payload[$key] = $value;
            }
        }

        return $payload;
    }

    // ---------------------------------------------------------------------
    // Registration for assignments
    // ---------------------------------------------------------------------

    /**
     * Stores a person with a birth date relative to today (an adult by default in other steps).
     *
     * @param string $name  Display name «First Last».
     * @param int    $years Age in years.
     */
    #[Given('/^die Person "([^"]*)" ist erfasst und (\d+) Jahre alt$/')]
    public function thePersonIsStoredWithAge(string $name, int $years): void
    {
        $this->storeHelperPerson($name, (new \DateTimeImmutable('today'))->modify("-{$years} years -30 days")->format('Y-m-d'));
    }

    /**
     * Stores a person without a birth date.
     *
     * @param string $name Display name «First Last».
     */
    #[Given('/^die Person "([^"]*)" ist ohne Geburtsdatum erfasst$/')]
    public function thePersonIsStoredWithoutBirthDate(string $name): void
    {
        $this->storeHelperPerson($name, null);
    }

    /**
     * Registers for the first open assignment with a label.
     *
     * @param string         $assignment Label of the assignment.
     * @param string         $label      Label of the event.
     * @param TableNode|null $table      Optional values: credit (name), substituteName, substitutePhone, ageConfirmed,
     *                                   substituteConfirmed, confirmOverlap, remark, helper (name, managers only).
     */
    #[When('/^ich mich für den Einsatz "([^"]*)" im Anlass "([^"]*)" anmelde$/')]
    #[When('/^ich mich für den Einsatz "([^"]*)" im Anlass "([^"]*)" anmelde:$/')]
    public function iSignUp(string $assignment, string $label, ?TableNode $table = null): void
    {
        $found = $this->findOpenAssignment($this->helperEventByLabel($label), $assignment);
        $this->response = $this->kernel->handle(Request::create(
            'POST',
            '/helper/assignments/' . $found->getId() . '/signup',
            $this->signupPayload($table?->getRowsHash() ?? [])
        ));
    }

    /**
     * Tries to register for an assignment that somebody else took in the meantime.
     *
     * @param string $assignment Label of the assignment.
     * @param string $label      Label of the event.
     * @param string $name       Name of the person who is faster.
     */
    #[When('/^ich mich für den Einsatz "([^"]*)" im Anlass "([^"]*)" anmelde, während "([^"]*)" ihn übernimmt$/')]
    public function iSignUpTooLate(string $assignment, string $label, string $name): void
    {
        $found = $this->findOpenAssignment($this->helperEventByLabel($label), $assignment);
        $this->thePersonIsRegistered($name, $assignment, $label);
        $this->response = $this->kernel->handle(Request::create('POST', '/helper/assignments/' . $found->getId() . '/signup', []));
    }

    /**
     * Asks what a registration needs.
     *
     * @param string $assignment Label of the assignment.
     * @param string $label      Label of the event.
     */
    #[When('/^ich die Voraussetzungen für den Einsatz "([^"]*)" im Anlass "([^"]*)" prüfe$/')]
    public function iCheckTheSignup(string $assignment, string $label): void
    {
        $found = $this->findOpenAssignment($this->helperEventByLabel($label), $assignment);
        $this->response = $this->kernel->handle(Request::create('GET', '/helper/assignments/' . $found->getId() . '/signup-check'));
    }

    /**
     * Withdraws the registration of a person (or the own one).
     *
     * @param string $assignment Label of the assignment.
     * @param string $label      Label of the event.
     */
    #[When('/^ich mich vom Einsatz "([^"]*)" im Anlass "([^"]*)" abmelde$/')]
    public function iWithdraw(string $assignment, string $label): void
    {
        $found = $this->findRegisteredAssignment($this->helperEventByLabel($label), $assignment);
        $this->response = $this->kernel->handle(Request::create('DELETE', '/helper/assignments/' . $found->getId() . '/signup'));
    }

    /**
     * Changes the credit or the remark of a registration.
     *
     * @param string    $assignment Label of the assignment.
     * @param string    $label      Label of the event.
     * @param TableNode $table      Values: credit (name or empty), remark.
     */
    #[When('/^ich beim Einsatz "([^"]*)" im Anlass "([^"]*)" die Anmeldung ändere:$/')]
    public function iChangeTheSignup(string $assignment, string $label, TableNode $table): void
    {
        $found = $this->findRegisteredAssignment($this->helperEventByLabel($label), $assignment);
        $this->response = $this->kernel->handle(Request::create(
            'PUT',
            '/helper/assignments/' . $found->getId() . '/signup',
            $this->signupPayload($table->getRowsHash())
        ));
    }

    /**
     * Opens the overview of the open assignments.
     */
    #[When('/^ich die verfügbaren Einsätze abrufe$/')]
    public function iListAvailable(): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/helper/available'));
    }

    /**
     * Opens the list of the events with filters.
     *
     * @param string $query Query string, e.g. «includeConflicts=1&onlyOpen=1».
     */
    #[When('/^ich die Anlässe mit dem Filter "([^"]*)" abrufe$/')]
    public function iListFiltered(string $query): void
    {
        parse_str($query, $params);
        $this->response = $this->kernel->handle(Request::create('GET', '/helper/available', [], $params));
    }

    /**
     * Opens the statistics of an event.
     *
     * @param string $label Label of the event.
     */
    #[When('/^ich die Statistik des Anlasses "([^"]*)" abrufe$/')]
    public function iOpenTheStatistics(string $label): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/helper/events/' . $this->helperEventByLabel($label)->getId() . '/statistics'));
    }

    /**
     * Opens the statistics of all events.
     *
     * @param string $query Query string, may be empty.
     */
    #[When('/^ich die Statistik aller Anlässe(?: mit dem Filter "([^"]*)")? abrufe$/')]
    public function iOpenTheOverview(string $query = ''): void
    {
        parse_str($query, $params);
        $this->response = $this->kernel->handle(Request::create('GET', '/helper/statistics', [], $params));
    }

    /**
     * Opens the print view of an event.
     *
     * @param string $label Label of the event.
     */
    #[When('/^ich die Druckansicht des Anlasses "([^"]*)" abrufe$/')]
    public function iOpenThePrintView(string $label): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/helper/events/' . $this->helperEventByLabel($label)->getId() . '/print'));
    }

    /**
     * Stores that a person cancelled for a training or match.
     *
     * @param string $name  Name of the player.
     * @param string $title Title of the training or match.
     */
    #[Given('/^"([^"]*)" hat für den Termin "([^"]*)" abgesagt$/')]
    public function thePlayerCancelled(string $name, string $title): void
    {
        $this->participationDao->save(new \Clubhuesli\Model\Participation(
            $this->eventIdOf($title),
            $this->idOf($name),
            \Clubhuesli\Model\Participation::CANCELLED,
            \Clubhuesli\Model\AbsenceReason::SICK,
            null,
            false,
            new \DateTimeImmutable(),
            null
        ));
    }

    /**
     * Stores an assignment as done (test data, no rules).
     *
     * @param string      $name       Name of the helper.
     * @param string      $assignment Label of the assignment.
     * @param string      $label      Label of the event.
     * @param string|null $credit     Name of the credited person.
     * @param string|null $status     Status, default «geleistet».
     */
    #[Given('/^"([^"]*)" hat den Einsatz "([^"]*)" im Anlass "([^"]*)"(?: mit Gutschrift "([^"]*)")? (geleistet|nicht erschienen)$/')]
    public function thePersonDidTheAssignment(string $name, string $assignment, string $label, ?string $credit, string $status): void
    {
        $this->thePersonIsRegistered($name, $assignment, $label, $credit);
        $event = $this->helperEventByLabel($label);
        $this->findRegisteredAssignment($event, $assignment, $this->idOf($name))
            ->setStatus($status === 'geleistet' ? \Clubhuesli\Model\HelperAssignmentStatus::DONE : \Clubhuesli\Model\HelperAssignmentStatus::NO_SHOW);
        $this->helperEventDao->save($event);
    }

    /**
     * Sets the number of mandatory assignments of a team.
     *
     * @param string $team   Name of the team.
     * @param string $season Name of the season.
     * @param string $count  The number (text, to test invalid values).
     */
    #[When('/^ich für das Team "([^"]*)" in der Saison "([^"]*)" "([^"]*)" Pflichteinsätze erfasse$/')]
    public function iSetTheQuota(string $team, string $season, string $count): void
    {
        $this->response = $this->kernel->handle(Request::create(
            'PUT',
            '/helper/quotas/' . $this->seasonId($season) . '/' . $this->groupId($team),
            ['requiredAssignments' => ctype_digit($count) ? (int) $count : $count]
        ));
    }

    /**
     * Opens the numbers of the teams.
     *
     * @param string $season Name of the season.
     */
    #[When('/^ich die Pflichteinsätze der Saison "([^"]*)" abrufe$/')]
    public function iListTheQuotas(string $season): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/helper/quotas', [], ['seasonId' => (string) $this->seasonId($season)]));
    }

    /**
     * Overrides the number of a player.
     *
     * @param string      $name   Name of the player.
     * @param string      $season Name of the season.
     * @param int         $count  The number.
     * @param string|null $reason Reason.
     */
    #[When('/^ich für "([^"]*)" in der Saison "([^"]*)" (\d+) Pflicht(?:einsätze|einsatz)(?: mit dem Grund "([^"]*)")? überschreibe$/')]
    public function iOverrideTheQuota(string $name, string $season, int $count, ?string $reason = null): void
    {
        $this->response = $this->kernel->handle(Request::create(
            'PUT',
            '/helper/quotas/' . $this->seasonId($season) . '/players/' . $this->idOf($name),
            ['requiredAssignments' => $count, 'reason' => $reason]
        ));
    }

    /**
     * Removes the override of a player.
     *
     * @param string $name   Name of the player.
     * @param string $season Name of the season.
     */
    #[When('/^ich die Überschreibung für "([^"]*)" in der Saison "([^"]*)" entferne$/')]
    public function iRemoveTheOverride(string $name, string $season): void
    {
        $this->response = $this->kernel->handle(Request::create('DELETE', '/helper/quotas/' . $this->seasonId($season) . '/players/' . $this->idOf($name)));
    }

    /**
     * Opens the stand of the players.
     *
     * @param string $season Name of the season.
     */
    #[When('/^ich den Stand der Saison "([^"]*)" öffne$/')]
    public function iOpenTheStand(string $season): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/helper/quotas/' . $this->seasonId($season) . '/status'));
    }

    /**
     * Opens the own stand.
     */
    #[When('/^ich meinen Stand öffne$/')]
    public function iOpenMyStand(): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/helper/my-status'));
    }

    /**
     * Sets the status of an assignment.
     *
     * @param string $assignment Label of the assignment.
     * @param string $label      Label of the event.
     * @param string $status     The status.
     */
    #[When('/^ich den Einsatz "([^"]*)" im Anlass "([^"]*)" auf "([^"]*)" setze$/')]
    public function iSetTheAssignmentStatus(string $assignment, string $label, string $status): void
    {
        $found = $this->findRegisteredAssignment($this->helperEventByLabel($label), $assignment);
        $this->response = $this->kernel->handle(Request::create('PUT', '/helper/assignments/' . $found->getId() . '/status', ['status' => $status === 'nicht erschienen' ? 'no_show' : $status]));
    }

    /**
     * Checks the stand of a player.
     *
     * @param string $name   Name of the player.
     * @param string $values «Pflicht 3 / geleistet 1 / geplant 1 / offen 2».
     */
    #[Then('/^zeigt der Stand bei "([^"]*)" "(Pflicht \d+ \/ geleistet \d+ \/ geplant \d+ \/ offen \d+)"$/')]
    public function theStandShows(string $name, string $values): void
    {
        foreach ($this->responseData()['players'] ?? [] as $row) {
            if ($row['name'] === $name) {
                $actual = "Pflicht {$row['required']} / geleistet {$row['done']} / geplant {$row['planned']} / offen {$row['open']}";
                if ($actual !== $values) {
                    throw new RuntimeException("Stand von {$name}: erwartet «{$values}», erhalten «{$actual}»");
                }

                return;
            }
        }
        throw new RuntimeException("Der Stand nennt {$name} nicht");
    }

    /**
     * Checks that the stand does not list a person.
     *
     * @param string $name Name of the person.
     */
    #[Then('/^zeigt der Stand "([^"]*)" nicht$/')]
    public function theStandDoesNotShow(string $name): void
    {
        if (in_array($name, array_column($this->responseData()['players'] ?? [], 'name'), true)) {
            throw new RuntimeException("Der Stand nennt {$name}");
        }
    }

    /**
     * Checks the number of assignments without credit.
     *
     * @param int $count The number.
     */
    #[Then('/^zeigt der Stand (\d+) Eins(?:ätze|atz) ohne Gutschrift$/')]
    public function theStandShowsWithoutCredit(int $count): void
    {
        if (($this->responseData()['withoutCredit'] ?? null) !== $count) {
            throw new RuntimeException('Einsätze ohne Gutschrift: erwartet ' . $count . ', erhalten ' . json_encode($this->responseData()['withoutCredit'] ?? null));
        }
    }

    /**
     * Checks the reason of an override in the stand.
     *
     * @param string $name   Name of the player.
     * @param string $reason The reason.
     */
    #[Then('/^zeigt der Stand bei "([^"]*)" den Grund "([^"]*)"$/')]
    public function theStandShowsTheReason(string $name, string $reason): void
    {
        foreach ($this->responseData()['players'] ?? [] as $row) {
            if ($row['name'] === $name && $row['reason'] === $reason && $row['overridden'] === true) {
                return;
            }
        }
        throw new RuntimeException("Der Stand zeigt bei {$name} den Grund «{$reason}» nicht");
    }

    /**
     * Checks the number of a team.
     *
     * @param string $team  Name of the team.
     * @param string $count The number, empty for none.
     */
    #[Then('/^gilt für das Team "([^"]*)" die Anzahl "([^"]*)"$/')]
    public function theTeamHasTheQuota(string $team, string $count): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/helper/quotas'));
        foreach ($this->responseData()['teams'] ?? [] as $row) {
            if ($row['name'] === $team) {
                if ((string) ($row['required'] ?? '') !== $count) {
                    throw new RuntimeException("Team {$team}: erwartet «{$count}», erhalten «" . ($row['required'] ?? '') . '»');
                }

                return;
            }
        }
        throw new RuntimeException("Das Team {$team} wird nicht angeboten");
    }

    /**
     * Checks that the quota list offers a team.
     *
     * @param string $team Name of the team.
     */
    #[Then('/^bietet die Liste das Team "([^"]*)" nicht an$/')]
    public function theListDoesNotOfferTheTeam(string $team): void
    {
        if (in_array($team, array_column($this->responseData()['teams'] ?? [], 'name'), true)) {
            throw new RuntimeException("Die Liste bietet das Team {$team} an");
        }
    }

    /**
     * Turns the options of a callout into the API payload.
     *
     * @param array<string, string> $rows Table rows: includeSatisfiedPlayers, includeCoaches, includeOtherHelpers, includeConflicts, overrideInterval, confirmNoOpen (ja), exclude (names), message.
     *
     * @return array<string, mixed> The payload.
     */
    private function calloutPayload(array $rows): array
    {
        $payload = [];
        foreach ($rows as $key => $value) {
            if (in_array($key, ['includeSatisfiedPlayers', 'includeCoaches', 'includeOtherHelpers', 'includeConflicts', 'overrideInterval', 'confirmNoOpen'], true)) {
                $payload[$key] = $value === 'ja';
            } elseif ($key === 'exclude') {
                $payload[$key] = array_map(fn (string $name): string => $this->idOf(trim($name)), explode(',', $value));
            } else {
                $payload[$key] = $value;
            }
        }

        return $payload;
    }

    /**
     * Opens the preview of a callout.
     *
     * @param string         $label Label of the event.
     * @param TableNode|null $table Options.
     */
    #[When('/^ich die Vorschau der Ausschreibung für den Anlass "([^"]*)" öffne(:)?$/')]
    public function iPreviewTheCallout(string $label, ?string $colon = null, ?TableNode $table = null): void
    {
        $payload = $this->calloutPayload($table?->getRowsHash() ?? []);
        $query   = [];
        foreach ($payload as $key => $value) {
            if ($value === true) {
                $query[$key] = '1';
            } elseif ($key === 'exclude') {
                $query[$key] = implode(',', $value);
            } elseif ($key === 'message') {
                $query[$key] = (string) $value;
            }
        }
        $this->response = $this->kernel->handle(Request::create('GET', '/helper/events/' . $this->helperEventByLabel($label)->getId() . '/callouts/preview', [], $query));
    }

    /**
     * Records a callout.
     *
     * @param string         $label Label of the event.
     * @param TableNode|null $table Options.
     */
    #[When('/^ich die Ausschreibung für den Anlass "([^"]*)" versende(:)?$/')]
    public function iSendTheCallout(string $label, ?string $colon = null, ?TableNode $table = null): void
    {
        $this->response = $this->kernel->handle(Request::create(
            'POST',
            '/helper/events/' . $this->helperEventByLabel($label)->getId() . '/callouts',
            $this->calloutPayload($table?->getRowsHash() ?? [])
        ));
    }

    /**
     * Runs the cron job that sends the next package of the queued mails.
     *
     * @param int|null $size Package size; default is the configured size.
     */
    #[When('/^die E-Mail-Warteschlange abgearbeitet wird(?: mit Paketgrösse (\d+))?$/')]
    public function theMailQueueIsRun(?int $size = null): void
    {
        $this->lastQueueRun = (new \Clubhuesli\Service\MailQueueSender($this->mailQueueDao, $this->mails))->run($size ?? 30);
    }

    /**
     * Checks the result of the last run of the mail queue.
     *
     * @param int $sent   Mails sent.
     * @param int $failed Mails that failed.
     */
    #[When('/^die E-Mail-Warteschlange (\d+) Mal abgearbeitet wird$/')]
    public function theMailQueueIsRunTimes(int $times): void
    {
        for ($i = 0; $i < $times; $i++) {
            $this->theMailQueueIsRun();
        }
    }

    /**
     * Checks the result of the last run (see above).
     *
     * @param int $sent   Mails sent.
     * @param int $failed Mails that failed.
     */
    #[Then('/^hat der Lauf (\d+) Mails? versendet und (\d+) fehlgeschlagen$/')]
    public function theQueueRunResult(int $sent, int $failed): void
    {
        if ($this->lastQueueRun !== ['sent' => $sent, 'failed' => $failed]) {
            throw new RuntimeException('Lauf: ' . json_encode($this->lastQueueRun));
        }
    }

    /**
     * Checks how many mails of a callout have which status in the history.
     *
     * @param string $label  Label of the event.
     * @param int    $count  Number of mails.
     * @param string $status «wartende», «versendete» or «fehlgeschlagene».
     */
    #[Then('/^zeigt der Versandverlauf des Anlasses "([^"]*)" (\d+) (wartende|versendete|fehlgeschlagene) Mails?$/')]
    public function theHistoryShowsMails(string $label, int $count, string $status): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/helper/events/' . $this->helperEventByLabel($label)->getId() . '/callouts'));
        $key    = ['wartende' => 'pending', 'versendete' => 'sent', 'fehlgeschlagene' => 'failed'][$status];
        $actual = array_sum(array_column($this->responseData()['callouts'] ?? [], $key));
        if ($actual !== $count) {
            throw new RuntimeException("Versandverlauf: erwartet {$count} {$status}, erhalten {$actual}");
        }
    }

    /**
     * Stores that a callout was sent some hours ago.
     *
     * @param string $label Label of the event.
     * @param int    $hours Hours ago.
     */
    #[Given('/^für den Anlass "([^"]*)" wurde mit allen Spielerinnen vor (\d+) Stunden ausgeschrieben$/')]
    public function aCalloutWasSent(string $label, int $hours): void
    {
        $this->iSendTheCallout($label, ':', new TableNode([['includeSatisfiedPlayers', 'ja']]));
        $this->theRecordIsSaved();
        $event = $this->helperEventByLabel($label);
        if ($this->helperCalloutDao instanceof \Clubhuesli\Tests\Fake\InMemoryHelperCalloutDao) {
            $this->helperCalloutDao->age((string) $event->getId(), $hours);
        } else {
            $this->helperPdo->prepare('UPDATE helper_callout SET sent_at = sent_at - INTERVAL :hours HOUR WHERE event_id = UNHEX(:id)')
                ->execute(['hours' => $hours, 'id' => str_replace('-', '', (string) $event->getId())]);
        }
    }

    /**
     * Checks the names of the recipients of the preview.
     *
     * @param string $names Names separated by commas, empty for none.
     */
    #[Then('/^nennt die Vorschau die Empfänger "([^"]*)"$/')]
    public function thePreviewListsRecipients(string $names): void
    {
        $actual = [];
        foreach ($this->responseData()['recipients'] ?? [] as $row) {
            array_push($actual, ...$row['names']);
        }
        $expected = array_values(array_filter(array_map('trim', explode(',', $names))));
        sort($actual);
        sort($expected);
        if ($actual !== $expected) {
            throw new RuntimeException('Empfänger: erwartet «' . implode(', ', $expected) . '», erhalten «' . implode(', ', $actual) . '»');
        }
    }

    /**
     * Checks that the preview names at least these recipients.
     *
     * @param string $names Names separated by commas.
     */
    #[Then('/^nennt die Vorschau unter den Empfängern "([^"]*)"$/')]
    public function thePreviewListsAtLeast(string $names): void
    {
        $actual = [];
        foreach ($this->responseData()['recipients'] ?? [] as $row) {
            array_push($actual, ...$row['names']);
        }
        foreach (array_map('trim', explode(',', $names)) as $name) {
            if (!in_array($name, $actual, true)) {
                throw new RuntimeException("Die Vorschau nennt {$name} nicht: " . implode(', ', $actual));
            }
        }
    }

    /**
     * Checks the number of addresses of the preview.
     *
     * @param int $count The number.
     */
    #[Then('/^nennt die Vorschau (\d+) Empfänger$/')]
    public function thePreviewCountsRecipients(int $count): void
    {
        if (($this->responseData()['recipientCount'] ?? null) !== $count) {
            throw new RuntimeException('Empfänger: erwartet ' . $count . ', erhalten ' . json_encode($this->responseData()['recipientCount'] ?? null));
        }
    }

    /**
     * Sets or clears the e-mail address of a person (test data).
     *
     * @param string      $name  Name of the person.
     * @param string|null $email The address, null to clear.
     */
    #[Given('/^"([^"]*)" hat (?:die E-Mail-Adresse "([^"]*)"|keine E-Mail-Adresse)$/')]
    public function thePersonHasTheEmail(string $name, ?string $email = null): void
    {
        $person = $this->personDao->find($this->idOf($name));
        $person->setEmail($email);
        $this->personDao->save($person);
    }

    /**
     * Checks that the preview excludes nobody.
     */
    #[Then('/^nennt die Vorschau keine Ausschlüsse$/')]
    public function thePreviewExcludesNobody(): void
    {
        $excluded = $this->responseData()['excluded'] ?? [];
        if ($excluded !== []) {
            throw new RuntimeException('Unerwartet ausgeschlossen: ' . implode(', ', array_column($excluded, 'name')));
        }
    }

    /**
     * Checks that the preview excludes a person for a reason.
     *
     * @param string $name   Name of the person.
     * @param string $reason Text the reason must contain.
     */
    #[Then('/^nennt die Vorschau den Ausschluss "([^"]*)" mit dem Grund "([^"]*)"$/')]
    public function thePreviewExcludes(string $name, string $reason): void
    {
        foreach ($this->responseData()['excluded'] ?? [] as $row) {
            if ($row['name'] === $name && str_contains($row['reason'], $reason)) {
                return;
            }
        }
        throw new RuntimeException("Die Vorschau schliesst {$name} nicht mit dem Grund «{$reason}» aus: " . json_encode($this->responseData()['excluded'] ?? [], JSON_UNESCAPED_UNICODE));
    }

    /**
     * Checks that the preview lists a person as not reachable.
     *
     * @param string $name Name of the person.
     */
    #[Then('/^nennt die Vorschau "([^"]*)" als nicht erreichbar$/')]
    public function thePreviewListsUnreachable(string $name): void
    {
        if (!in_array($name, array_column($this->responseData()['unreachable'] ?? [], 'name'), true)) {
            throw new RuntimeException("Die Vorschau nennt {$name} nicht als nicht erreichbar");
        }
    }

    /**
     * Checks the group of a recipient of the preview.
     *
     * @param string $name  Name of the recipient.
     * @param string $group Expected group: player, coach or helper.
     */
    #[Then('/^gehört "([^"]*)" in der Vorschau zur Gruppe "(player|coach|helper)"$/')]
    public function thePreviewGroupOf(string $name, string $group): void
    {
        foreach ($this->responseData()['recipients'] ?? [] as $row) {
            if (in_array($name, $row['names'], true)) {
                if ($row['group'] !== $group) {
                    throw new RuntimeException("{$name} gehört zur Gruppe {$row['group']}, erwartet {$group}");
                }

                return;
            }
        }
        throw new RuntimeException("{$name} steht nicht unter den Empfängern");
    }

    /**
     * Checks the text of the mail of a group in the preview.
     *
     * @param string $group Group: player, coach or helper.
     * @param string $text  Expected text.
     */
    #[Then('/^enthält die E-Mail für die Gruppe "(player|coach|helper)" den Text "([^"]*)"$/')]
    public function theGroupMailContains(string $group, string $text): void
    {
        $mail = $this->responseData()['mails'][$group] ?? throw new RuntimeException("Keine E-Mail für die Gruppe {$group}");
        if (!str_contains($mail['subject'] . "\n" . $mail['body'], $text)) {
            throw new RuntimeException("Die E-Mail der Gruppe {$group} enthält «{$text}» nicht");
        }
    }

    /**
     * Checks the number of open assignments of the preview.
     *
     * @param int $count The number.
     */
    #[Then('/^nennt die Vorschau (\d+) (?:offene Einsätze|offenen Einsatz|offene Einsatz)$/')]
    public function thePreviewCountsOpen(int $count): void
    {
        if (($this->responseData()['openCount'] ?? null) !== $count) {
            throw new RuntimeException('Offene Einsätze: erwartet ' . $count . ', erhalten ' . json_encode($this->responseData()['openCount'] ?? null));
        }
    }

    /**
     * Checks the text of the mail in the preview.
     *
     * @param string $text Text the mail contains.
     */
    #[Then('/^enthält die E-Mail "([^"]*)"$/')]
    public function theCalloutMailContains(string $text): void
    {
        $mail = $this->responseData()['mail'] ?? [];
        if (!str_contains($mail['subject'] . "\n" . $mail['body'], $text)) {
            throw new RuntimeException("Die E-Mail enthält «{$text}» nicht: " . $mail['body']);
        }
    }

    /**
     * Checks that the mail does not contain a text.
     *
     * @param string $text Text the mail must not contain.
     */
    #[Then('/^enthält die E-Mail "([^"]*)" nicht$/')]
    public function theCalloutMailDoesNotContain(string $text): void
    {
        $mail = $this->responseData()['mail'] ?? [];
        if (str_contains($mail['subject'] . "\n" . $mail['body'], $text)) {
            throw new RuntimeException("Die E-Mail enthält «{$text}»");
        }
    }

    /**
     * Checks the history of the callouts of an event.
     *
     * @param string $label Label of the event.
     * @param int    $count Number of callouts.
     */
    #[Then('/^zeigt der Versandverlauf des Anlasses "([^"]*)" (\d+) Ausschreibungen?$/')]
    public function theHistoryShows(string $label, int $count): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/helper/events/' . $this->helperEventByLabel($label)->getId() . '/callouts'));
        $actual = count($this->responseData()['callouts'] ?? []);
        if ($actual !== $count) {
            throw new RuntimeException("Versandverlauf: erwartet {$count}, erhalten {$actual}");
        }
    }

    /**
     * Opens the list of the own assignments.
     */
    #[When('/^ich meine Einsätze abrufe$/')]
    public function iListMine(): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/helper/my-assignments'));
    }

    /**
     * Registers a person for an assignment directly (as a former registration), without the rules.
     *
     * @param string $name       Name of the helper.
     * @param string $assignment Label of the assignment.
     * @param string $label      Label of the event.
     */
    #[Given('/^"([^"]*)" ist für den Einsatz "([^"]*)" im Anlass "([^"]*)"(?: mit Gutschrift "([^"]*)")? angemeldet$/')]
    public function thePersonIsRegistered(string $name, string $assignment, string $label, ?string $credit = null): void
    {
        $found = $this->findOpenAssignment($this->helperEventByLabel($label), $assignment);
        $this->helperEventDao->register((string) $found->getId(), [
            'helperId' => $this->idOf($name), 'creditedPersonId' => $credit === null || $credit === '' ? null : $this->idOf($credit), 'substituteName' => null, 'substitutePhone' => null,
            'ageConfirmed' => false, 'substituteConfirmed' => false, 'remark' => null, 'signedUpAt' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Checks values of the check of a registration.
     *
     * @param TableNode $table Rows key and value; booleans as «ja»/«nein», null as empty.
     */
    #[Then('/^zeigt die Prüfung:$/')]
    public function theCheckShows(TableNode $table): void
    {
        $data = $this->responseData();
        foreach ($table->getRowsHash() as $key => $expected) {
            $value  = $data;
            foreach (explode('.', $key) as $part) {
                $value = is_array($value) ? ($value[$part] ?? null) : null;
            }
            $actual = is_bool($value) ? ($value ? 'ja' : 'nein') : (string) ($value ?? '');
            if ($actual !== $expected) {
                throw new RuntimeException("Prüfung «{$key}»: erwartet «{$expected}», erhalten «{$actual}»");
            }
        }
    }

    /**
     * Checks the credit shown in the list of the own assignments.
     *
     * @param string $name Expected name.
     */
    #[Then('/^zeigt die Liste meiner Einsätze die Gutschrift "([^"]*)"$/')]
    public function myListShowsTheCredit(string $name): void
    {
        $actual = array_column($this->responseData()['assignments'] ?? [], 'creditedName');
        if ($actual !== [$name]) {
            throw new RuntimeException('Gutschrift: erwartet «' . $name . '», erhalten «' . implode(', ', $actual) . '»');
        }
    }

    /**
     * Checks the players offered for the credit.
     *
     * @param string $names Names separated by commas.
     */
    #[Then('/^bietet die Prüfung als Gutschrift "([^"]*)" an$/')]
    public function theCheckOffersPlayers(string $names): void
    {
        $actual   = array_column($this->responseData()['players'] ?? [], 'name');
        $expected = array_values(array_filter(array_map('trim', explode(',', $names))));
        sort($actual);
        sort($expected);
        if ($actual !== $expected) {
            throw new RuntimeException('Spielerinnen: erwartet «' . implode(', ', $expected) . '», erhalten «' . implode(', ', $actual) . '»');
        }
    }

    /**
     * Checks who holds the first assignment with a label.
     *
     * @param string $assignment Label of the assignment.
     * @param string $label      Label of the event.
     * @param string $name       Name of the helper, empty for an open assignment.
     */
    #[Then('/^ist der Einsatz "([^"]*)" im Anlass "([^"]*)" für "([^"]*)" eingetragen$/')]
    public function theAssignmentBelongsTo(string $assignment, string $label, string $name): void
    {
        $this->findRegisteredAssignment($this->helperEventByLabel($label), $assignment, $this->idOf($name));
    }

    /**
     * Checks that an assignment of an event is open.
     *
     * @param string $assignment Label of the assignment.
     * @param string $label      Label of the event.
     */
    #[Then('/^ist der Einsatz "([^"]*)" im Anlass "([^"]*)" offen$/')]
    public function theAssignmentIsOpen(string $assignment, string $label): void
    {
        $this->findOpenAssignment($this->helperEventByLabel($label), $assignment);
    }

    /**
     * Checks details of the registration of a helper.
     *
     * @param string    $assignment Label of the assignment.
     * @param string    $label      Label of the event.
     * @param string    $name       Name of the helper.
     * @param TableNode $table      Rows credit, substituteName, substituteConfirmed, ageConfirmed, remark.
     */
    #[Then('/^hat der Einsatz "([^"]*)" im Anlass "([^"]*)" von "([^"]*)" diese Angaben:$/')]
    public function theRegistrationHas(string $assignment, string $label, string $name, TableNode $table): void
    {
        $values = $this->findRegisteredAssignment($this->helperEventByLabel($label), $assignment, $this->idOf($name))->toStorage();
        $values['credit'] = $values['creditedPersonId'] === null ? '' : (string) $this->personDao->find($values['creditedPersonId'])?->getDisplayName();
        foreach ($table->getRowsHash() as $key => $expected) {
            $actual = $values[$key] ?? '';
            $actual = is_bool($actual) ? ($actual ? 'ja' : 'nein') : (string) ($actual ?? '');
            if ($actual !== $expected) {
                throw new RuntimeException("Angabe «{$key}»: erwartet «{$expected}», erhalten «{$actual}»");
            }
        }
    }

    /**
     * Checks the state of an assignment in the overview of the open assignments.
     *
     * @param string $assignment Label of the assignment.
     * @param string $label      Label of the event.
     * @param int    $count      Number of assignments in that state.
     * @param string $state      offen, besetzt or meiner.
     */
    #[Then('/^zeigt die Übersicht beim Anlass "([^"]*)" (\d+) Eins(?:atz|ätze) "([^"]*)" im Zustand "([^"]*)"$/')]
    public function theOverviewShows(string $label, int $count, string $assignment, string $state): void
    {
        $actual = 0;
        foreach ($this->responseData()['events'] ?? [] as $event) {
            if ($event['label'] !== $label) {
                continue;
            }
            foreach ($event['shifts'] as $shift) {
                foreach ($shift['assignments'] as $row) {
                    $actual += ($row['label'] === $assignment && $row['state'] === $state) ? 1 : 0;
                }
            }
        }
        if ($actual !== $count) {
            throw new RuntimeException("Übersicht «{$label}»: erwartet {$count}× «{$assignment}» «{$state}», erhalten {$actual} " . substr(json_encode($this->responseData()), 0, 600));
        }
    }

    /**
     * Checks that the overview shows no event of a label.
     *
     * @param string $label Label of the event.
     */
    #[Then('/^zeigt die Übersicht den Anlass "([^"]*)" nicht$/')]
    public function theOverviewDoesNotShow(string $label): void
    {
        foreach ($this->responseData()['events'] ?? [] as $event) {
            if ($event['label'] === $label) {
                throw new RuntimeException("Die Übersicht zeigt den Anlass «{$label}»");
            }
        }
    }

    /**
     * Checks that the response does not reveal who holds an assignment.
     */
    #[Then('/^nennt die Antwort keine anderen Helfer$/')]
    public function theResponseNamesNoHelpers(): void
    {
        if (str_contains((string) json_encode($this->responseData()), 'helperId')) {
            throw new RuntimeException('Die Antwort enthält Helfer');
        }
    }

    /**
     * Checks the labels of the own assignments.
     *
     * @param string $labels Labels separated by commas.
     */
    #[Then('/^zeigt die Liste meiner Einsätze "([^"]*)"$/')]
    public function theMineListShows(string $labels): void
    {
        $actual   = array_column($this->responseData()['assignments'] ?? [], 'label');
        $expected = array_values(array_filter(array_map('trim', explode(',', $labels))));
        if ($actual !== $expected) {
            throw new RuntimeException('Liste: erwartet «' . implode(', ', $expected) . '», erhalten «' . implode(', ', $actual) . '»');
        }
    }

    /**
     * Checks whether the first of the own assignments may be withdrawn.
     *
     * @param string $can «kann» or «kann nicht».
     */
    #[Then('/^(kann|kann nicht) ich den ersten Einsatz selbst zurückziehen$/')]
    public function theMineCanBeWithdrawn(string $can): void
    {
        $first = ($this->responseData()['assignments'] ?? [])[0] ?? null;
        if ($first === null || $first['canWithdraw'] !== ($can === 'kann')) {
            throw new RuntimeException('Zurückziehen: erwartet «' . $can . '»');
        }
    }

    /**
     * Checks the changes of the credit that were logged.
     *
     * @param int $count Expected number of log entries (field gutschrift) in the in-memory backend.
     */
    #[Then('/^sind (\d+) Änderungen der Gutschrift protokolliert$/')]
    public function theCreditChangesAreLogged(int $count): void
    {
        if ($this->helperPdo !== null) {
            $actual = (int) $this->helperPdo->query("SELECT COUNT(*) FROM helper_assignment_log WHERE field = 'credit'")->fetchColumn();
        } else {
            $actual = 0;
            foreach ($this->helperEventDao->findAll() as $event) {
                foreach ($event->getShifts() as $shift) {
                    foreach ($shift->getAssignments() as $assignment) {
                        $actual += count(array_filter(
                            $this->helperEventDao->logOf((string) $assignment->getId()),
                            static fn (array $entry): bool => $entry['field'] === 'credit'
                        ));
                    }
                }
            }
        }
        if ($actual !== $count) {
            throw new RuntimeException("Protokoll: erwartet {$count} Einträge, erhalten {$actual}");
        }
    }

    /**
     * Stores a natural person with a birth date.
     *
     * @param string      $name      Display name «First Last».
     * @param string|null $birthDate Birth date `YYYY-MM-DD`.
     */
    private function storeHelperPerson(string $name, ?string $birthDate): void
    {
        [$first, $last] = explode(' ', $name, 2) + [1 => 'Muster'];
        $this->personDao->save(\Clubhuesli\Model\NaturalPerson::fromArray([
            'firstName' => $first, 'lastName' => $last,
            'email'     => mb_strtolower($first . '.' . $last) . '@example.org', 'birthDate' => $birthDate,
        ]));
    }

    /**
     * Turns a step table into the payload of a registration.
     *
     * @param array<string, string> $rows Table rows.
     *
     * @return array<string, mixed> The payload.
     */
    private function signupPayload(array $rows): array
    {
        $payload = [];
        foreach ($rows as $key => $value) {
            if ($key === 'credit') {
                $payload['creditedPersonId'] = $value === '' ? null : $this->idOf($value);
            } elseif ($key === 'helper') {
                $payload['helperId'] = $this->idOf($value);
            } elseif (in_array($key, ['ageConfirmed', 'substituteConfirmed', 'confirmOverlap'], true)) {
                $payload[$key] = $value === 'ja';
            } else {
                $payload[$key] = $value;
            }
        }

        return $payload;
    }

    /**
     * Finds the first open assignment with a label.
     *
     * @param \Clubhuesli\Model\HelperEvent $event The event.
     * @param string                        $label Label of the assignment.
     *
     * @return \Clubhuesli\Model\HelperAssignment The assignment.
     */
    private function findOpenAssignment(\Clubhuesli\Model\HelperEvent $event, string $label): \Clubhuesli\Model\HelperAssignment
    {
        foreach ($this->allAssignments($event) as $assignment) {
            if ($assignment->getLabel() === $label && !$assignment->hasHelper()) {
                return $assignment;
            }
        }
        throw new RuntimeException("Der Anlass hat keinen offenen Einsatz «{$label}»");
    }

    /**
     * Finds the first registered assignment with a label.
     *
     * @param \Clubhuesli\Model\HelperEvent $event    The event.
     * @param string                        $label    Label of the assignment.
     * @param string|null                   $personId Only an assignment of this helper.
     *
     * @return \Clubhuesli\Model\HelperAssignment The assignment.
     */
    private function findRegisteredAssignment(\Clubhuesli\Model\HelperEvent $event, string $label, ?string $personId = null): \Clubhuesli\Model\HelperAssignment
    {
        foreach ($this->allAssignments($event) as $assignment) {
            if ($assignment->getLabel() === $label && $assignment->hasHelper()
                && ($personId === null || $assignment->getHelperId() === strtolower($personId))) {
                return $assignment;
            }
        }
        throw new RuntimeException("Der Anlass hat keinen vergebenen Einsatz «{$label}»");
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

    /**
     * Checks that the overview shows an event.
     *
     * @param string $label Label of the event.
     */
    #[Then('/^zeigt die Übersicht den Anlass "([^"]*)"$/')]
    public function theOverviewShowsTheEvent(string $label): void
    {
        if (!in_array($label, array_column($this->responseData()['events'] ?? [], 'label'), true)) {
            throw new RuntimeException("Die Übersicht zeigt den Anlass «{$label}» nicht");
        }
    }

    /**
     * Checks the state of the coverage of an event.
     *
     * @param string $label    Label of the event.
     * @param int    $covered  Covered assignments.
     * @param int    $total    All assignments.
     */
    #[Then('/^zeigt die Übersicht beim Anlass "([^"]*)" den Stand (\d+) von (\d+)$/')]
    public function theOverviewShowsTheState(string $label, int $covered, int $total): void
    {
        foreach ($this->responseData()['events'] ?? [] as $event) {
            if ($event['label'] === $label) {
                if ($event['covered'] !== $covered || $event['total'] !== $total) {
                    throw new RuntimeException("Stand von «{$label}»: erwartet {$covered} von {$total}, erhalten {$event['covered']} von {$event['total']}");
                }

                return;
            }
        }
        throw new RuntimeException("Die Übersicht zeigt den Anlass «{$label}» nicht");
    }

    /**
     * Checks the collision flag of an event.
     *
     * @param string $label Label of the event.
     */
    #[Then('/^ist der Anlass "([^"]*)" als kollidierend gekennzeichnet$/')]
    public function theEventIsMarkedAsConflict(string $label): void
    {
        foreach ($this->responseData()['events'] ?? [] as $event) {
            if ($event['label'] === $label && $event['conflict'] === true) {
                return;
            }
        }
        throw new RuntimeException("Der Anlass «{$label}» ist nicht als kollidierend gekennzeichnet");
    }

    /**
     * Checks that a text occurs in the response.
     *
     * @param string $text Text that must appear.
     */
    #[Then('/^nennt die Antwort "([^"]*)"$/')]
    public function theResponseContains(string $text): void
    {
        if (!str_contains((string) json_encode($this->responseData(), JSON_UNESCAPED_UNICODE), $text)) {
            throw new RuntimeException("Die Antwort nennt «{$text}» nicht");
        }
    }

    /**
     * Checks that a text does not occur in the response.
     *
     * @param string $text Text that must not appear.
     */
    #[Then('/^nennt die Antwort "([^"]*)" nicht$/')]
    public function theResponseDoesNotContain(string $text): void
    {
        if (str_contains((string) json_encode($this->responseData(), JSON_UNESCAPED_UNICODE), $text)) {
            throw new RuntimeException("Die Antwort nennt «{$text}»");
        }
    }

    /**
     * Checks values of the statistics.
     *
     * @param TableNode $table Rows key (dot path) and value.
     */
    #[Then('/^zeigt die Statistik:$/')]
    public function theStatisticsShow(TableNode $table): void
    {
        $this->theCheckShows($table);
    }

    /**
     * Checks which events the statistics overview lists.
     *
     * @param string $labels Labels separated by commas.
     */
    #[Then('/^zeigt die Statistikübersicht die Anlässe "([^"]*)"$/')]
    public function theOverviewListsTheEvents(string $labels): void
    {
        $actual   = array_column($this->responseData()['events'] ?? [], 'label');
        $expected = array_values(array_filter(array_map('trim', explode(',', $labels))));
        sort($actual);
        sort($expected);
        if ($actual !== $expected) {
            throw new RuntimeException('Anlässe: erwartet «' . implode(', ', $expected) . '», erhalten «' . implode(', ', $actual) . '»');
        }
    }

    /**
     * Checks that the first of the own assignments is marked as overlapping.
     */
    #[Then('/^ist der erste Einsatz meiner Liste als überlappend gekennzeichnet$/')]
    public function theFirstMineOverlaps(): void
    {
        if (($this->responseData()['assignments'][0]['overlap'] ?? false) !== true) {
            throw new RuntimeException('Der erste Einsatz ist nicht als überlappend gekennzeichnet');
        }
    }

    /**
     * Runs the daily job that reminds the coordinators, as if it were run some days from today.
     *
     * @param int $days Days from today.
     */
    #[When('/^der Erinnerungslauf in (\d+) Tagen ausgeführt wird$/')]
    public function theReminderRunsIn(int $days): void
    {
        $now = (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Zurich')))->modify("+{$days} days");
        $this->reminded = (new \Clubhuesli\Service\HelperReminderService($this->helperEventDao, $this->userDao, $this->mailQueueDao))->run($now);
    }

    /** @var int Number of events of the last reminder run. */
    private int $reminded = 0;

    /**
     * Sets the days of the reminder at an event.
     *
     * @param string $label Label of the event.
     * @param string $days  Days before the event, empty for the default.
     */
    #[When('/^ich beim Anlass "([^"]*)" die Erinnerung auf "([^"]*)" Tage setze$/')]
    public function iSetTheReminderDays(string $label, string $days): void
    {
        $event = $this->helperEventByLabel($label);
        $body  = array_intersect_key($event->toArray(), array_flip(['label', 'eventTypeId', 'date', 'startTime', 'endTime', 'location', 'remark']));
        $this->response = $this->kernel->handle(Request::create('PUT', '/helper/events/' . $event->getId(), $body + ['reminderDays' => $days, 'shiftCount' => $event->toArray()['shiftCount']]));
    }

    /**
     * Checks how many reminders the last run queued and how many mails belong to them.
     *
     * @param int $events Events with a reminder.
     */
    #[Then('/^hat der Erinnerungslauf (\d+) Erinnerung(?:en)? vorgemerkt$/')]
    public function theReminderRunQueued(int $events): void
    {
        if ($this->reminded !== $events) {
            throw new RuntimeException("Erinnerungen: erwartet {$events}, erhalten {$this->reminded}");
        }
    }

    /**
     * Checks the reminders in the mail queue.
     *
     * @param int    $count   Expected number.
     * @param string $address Recipient.
     * @param string $text    Text that the subject must contain.
     */
    #[Then('/^liegen (\d+) Erinnerungs-Mail(?:s)? an "([^"]*)" mit dem Betreff «([^»]*)» in der Warteschlange$/')]
    public function reminderMailsAreQueued(int $count, string $address, string $text): void
    {
        $mails = array_filter(
            $this->mailQueueDao->nextPackage(1000),
            static fn (array $mail): bool => $mail['to'] === $address && str_starts_with($mail['subject'], 'Erinnerung:') && str_contains($mail['subject'], $text)
        );
        if (count($mails) !== $count) {
            throw new RuntimeException("Erinnerungen an {$address} mit «{$text}»: erwartet {$count}, erhalten " . count($mails));
        }
        foreach ($mails as $mail) {
            if (!str_contains($mail['body'], '#/helper/callout/')) {
                throw new RuntimeException('Die Erinnerung enthält keinen Link zur Ausschreibung');
            }
        }
    }

    /**
     * Checks the mails about a cancelled event in the queue.
     *
     * @param int    $count   Expected number.
     * @param string $address Recipient.
     * @param string $text    Text of the body.
     */
    #[Then('/^liegen (\d+) Absage-Mails? an "([^"]*)" mit dem Text «([^»]*)» in der Warteschlange$/')]
    public function cancellationMailsAreQueued(int $count, string $address, string $text): void
    {
        $mails = array_filter(
            $this->mailQueueDao->nextPackage(1000),
            static fn (array $mail): bool => $mail['to'] === $address && str_starts_with($mail['subject'], 'Anlass abgesagt:') && str_contains($mail['body'], $text)
        );
        if (count($mails) !== $count) {
            throw new RuntimeException("Absage-Mails an {$address} mit «{$text}»: erwartet {$count}, erhalten " . count($mails));
        }
    }

    /**
     * Checks that no cancellation mail at all is queued.
     */
    #[Then('/^liegt keine Absage-Mail in der Warteschlange$/')]
    public function noCancellationMailIsQueued(): void
    {
        foreach ($this->mailQueueDao->nextPackage(1000) as $mail) {
            if (str_starts_with($mail['subject'], 'Anlass abgesagt:')) {
                throw new RuntimeException('Unerwartet eine Absage-Mail an ' . $mail['to']);
            }
        }
    }

    /**
     * Lists the matches that can be linked to a helper event.
     */
    #[When('/^ich die verknüpfbaren Spiele abrufe$/')]
    public function iLoadTheLinkableGames(): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/helper/games'));
    }

    /**
     * Checks the titles of the matches in the last list.
     *
     * @param string $titles Titles separated by commas, empty for none.
     */
    #[Then('/^nennt die Liste die Spiele "([^"]*)"$/')]
    public function theGameListNames(string $titles): void
    {
        $actual   = array_column($this->responseData()['games'] ?? [], 'title');
        $expected = array_values(array_filter(array_map('trim', explode(',', $titles))));
        sort($actual);
        sort($expected);
        if ($actual !== $expected) {
            throw new RuntimeException('Spiele: erwartet «' . implode(', ', $expected) . '», erhalten «' . implode(', ', $actual) . '»');
        }
    }

    /**
     * Checks which helper event a match of the list belongs to.
     *
     * @param string $title Title of the match.
     * @param string $label Label of the event, empty when the match is free.
     */
    #[Then('/^gehört das Spiel "([^"]*)" in der Liste zum Anlass "([^"]*)"$/')]
    public function theGameBelongsToTheEvent(string $title, string $label): void
    {
        foreach ($this->responseData()['games'] ?? [] as $game) {
            if ($game['title'] === $title) {
                if (($game['linkedEventLabel'] ?? '') !== $label) {
                    throw new RuntimeException("Spiel {$title} gehört zu «" . ($game['linkedEventLabel'] ?? '') . "», erwartet «{$label}»");
                }

                return;
            }
        }
        throw new RuntimeException("Spiel {$title} steht nicht in der Liste");
    }

    /**
     * Checks the matches linked to an event.
     *
     * @param string $label  Label of the event.
     * @param string $titles Titles separated by commas, empty for none.
     */
    #[Then('/^sind beim Anlass "([^"]*)" die Spiele "([^"]*)" verknüpft$/')]
    public function theEventHasTheGames(string $label, string $titles): void
    {
        $expected = array_map(fn (string $title): string => $this->eventIdOf($title), array_values(array_filter(array_map('trim', explode(',', $titles)))));
        $actual   = $this->helperEventByLabel($label)->getGameIds();
        sort($expected);
        sort($actual);
        if ($actual !== $expected) {
            throw new RuntimeException("Beim Anlass «{$label}» sind andere Spiele verknüpft als erwartet");
        }
    }

    /**
     * Checks a value of the first linked match in the last response.
     *
     * @param string $key   Key: date, startTime, location, team.
     * @param string $value Expected value.
     */
    #[Then('/^zeigt das verknüpfte Spiel (date|startTime|location|team) "([^"]*)"$/')]
    public function theLinkedGameShows(string $key, string $value): void
    {
        $game = $this->responseData()['event']['games'][0] ?? throw new RuntimeException('Kein verknüpftes Spiel in der Antwort');
        if ((string) $game[$key] !== $value) {
            throw new RuntimeException("Spiel {$key}: erwartet «{$value}», erhalten «{$game[$key]}»");
        }
    }

    /**
     * Moves a match of the team plan (test data, directly in the storage).
     *
     * @param string $title Title of the match.
     * @param string $day   Relative day, e.g. «in 21 Tagen».
     * @param string $time  New start time.
     */
    #[When('/^das Spiel "([^"]*)" auf (in \d+ Tagen) um (\d{2}:\d{2}) verschoben wird$/')]
    public function theGameIsMoved(string $title, string $day, string $time): void
    {
        $match = $this->eventDao->find($this->eventIdOf($title)) ?? throw new RuntimeException("Spiel {$title} fehlt");
        $match->fillFromArray(['date' => $this->eventDay($day), 'startTime' => $time, 'endTime' => '23:59']);
        $this->eventDao->save($match);
    }

    /**
     * Cancels a match of the team plan (test data, directly in the storage).
     *
     * @param string $title Title of the match.
     */
    #[When('/^das Spiel "([^"]*)" abgesagt wird$/')]
    public function theGameIsCancelled(string $title): void
    {
        $match = $this->eventDao->find($this->eventIdOf($title)) ?? throw new RuntimeException("Spiel {$title} fehlt");
        $match->setStatus(\Clubhuesli\Model\TeamEvent::STATUS_CANCELLED);
        $this->eventDao->save($match);
    }

    /**
     * Confirms the hints about the linked matches.
     *
     * @param string $label Label of the event.
     */
    #[When('/^ich beim Anlass "([^"]*)" die Hinweise zu den Spielen bestätige$/')]
    public function iAcknowledgeTheGameHints(string $label): void
    {
        $this->response = $this->kernel->handle(Request::create('POST', '/helper/events/' . $this->helperEventByLabel($label)->getId() . '/games/acknowledge'));
    }

    /**
     * Checks the hints about the linked matches in the last response.
     *
     * @param string $text Text that one hint contains, empty for no hint at all.
     */
    #[Then('/^zeigt der Anlass den Hinweis "([^"]*)"$/')]
    public function theEventShowsTheHint(string $text): void
    {
        $warnings = $this->responseData()['event']['gameWarnings'] ?? [];
        if ($text === '') {
            if ($warnings !== []) {
                throw new RuntimeException('Unerwartete Hinweise: ' . implode(' / ', $warnings));
            }

            return;
        }
        foreach ($warnings as $warning) {
            if (str_contains($warning, $text)) {
                return;
            }
        }
        throw new RuntimeException("Kein Hinweis mit «{$text}»; vorhanden: " . implode(' / ', $warnings));
    }

    /**
     * Checks mails in the queue by recipient, subject and text.
     *
     * @param int    $count   Expected number.
     * @param string $address Recipient.
     * @param string $subject Beginning of the subject.
     * @param string $text    Text of the body.
     */
    #[Then('/^liegen (\d+) Mails? an "([^"]*)" mit dem Betreff «([^»]*)» und dem Text «([^»]*)» in der Warteschlange$/')]
    public function mailsWithSubjectAndTextAreQueued(int $count, string $address, string $subject, string $text): void
    {
        $mails = array_filter(
            $this->mailQueueDao->nextPackage(1000),
            static fn (array $mail): bool => $mail['to'] === $address && str_starts_with($mail['subject'], $subject) && str_contains($mail['body'], $text)
        );
        if (count($mails) !== $count) {
            throw new RuntimeException("Mails an {$address} («{$subject}», «{$text}»): erwartet {$count}, erhalten " . count($mails));
        }
    }

    /**
     * Checks that no mail with a subject is queued.
     *
     * @param string $subject Beginning of the subject.
     */
    #[Then('/^liegt keine Mail mit dem Betreff «([^»]*)» in der Warteschlange$/')]
    public function noMailWithSubjectIsQueued(string $subject): void
    {
        foreach ($this->mailQueueDao->nextPackage(1000) as $mail) {
            if (str_starts_with($mail['subject'], $subject)) {
                throw new RuntimeException("Unerwartet eine Mail «{$mail['subject']}» an {$mail['to']}");
            }
        }
    }

    /**
     * Stores a member with contact data and with data that the helper coordinator must not see.
     *
     * @param string $name  Display name «First Last».
     * @param int    $years Age in years.
     */
    #[Given('/^das Mitglied "([^"]*)" ist (\d+) Jahre alt und hat Telefon, Adresse und Notiz erfasst$/')]
    public function theMemberHasContactAndPrivateData(string $name, int $years): void
    {
        [$first, $last] = explode(' ', $name, 2) + [1 => 'Muster'];
        $this->personDao->save(\Clubhuesli\Model\NaturalPerson::fromArray([
            'firstName' => $first, 'lastName' => $last, 'email' => mb_strtolower($first . '.' . $last) . '@example.org',
            'birthDate' => (new \DateTimeImmutable('today'))->modify("-{$years} years -30 days")->format('Y-m-d'),
            'phone'     => '079 123 45 67', 'address' => 'Bahnhofstrasse 1', 'zip' => '8000', 'city' => 'Zürich',
            'note'      => 'Geheime Notiz',
        ]));
    }

    /**
     * Reads the member list of the helper coordination.
     *
     * @param string $search Optional search text.
     */
    #[When('/^ich die Mitglieder der Helferkoordination abrufe(?: mit der Suche "([^"]*)")?$/')]
    public function iFetchTheHelperMembers(string $search = ''): void
    {
        $this->response = $this->kernel->handle(Request::create('GET', '/helper/members', [], $search === '' ? [] : ['search' => $search]));
    }

    /**
     * Reads the member list of the helper coordination including all active members.
     *
     * @param string $search Optional search text.
     */
    #[When('/^ich die Mitglieder der Helferkoordination mit allen Aktivmitgliedern abrufe(?: mit der Suche "([^"]*)")?$/')]
    public function iFetchAllHelperMembers(string $search = ''): void
    {
        $query          = ['includeActive' => '1'] + ($search === '' ? [] : ['search' => $search]);
        $this->response = $this->kernel->handle(Request::create('GET', '/helper/members', [], $query));
    }

    /**
     * Checks one entry of the member list.
     *
     * @param string $name  Display name.
     * @param string $email Expected e-mail address.
     * @param string $phone Expected phone number.
     * @param int    $age   Expected age.
     */
    #[Then('/^zeigt die Mitgliederliste "([^"]*)" mit der E-Mail-Adresse "([^"]*)", dem Telefon "([^"]*)" und dem Alter (\d+)$/')]
    public function theHelperMemberListShows(string $name, string $email, string $phone, int $age): void
    {
        foreach ($this->responseData()['members'] ?? [] as $member) {
            if ($member['displayName'] === $name) {
                if ($member['email'] !== $email || $member['phone'] !== $phone || $member['age'] !== $age) {
                    throw new RuntimeException("«{$name}»: " . json_encode($member));
                }

                return;
            }
        }
        throw new RuntimeException("«{$name}» fehlt in der Mitgliederliste");
    }

    /**
     * Checks that the member list carries nothing but name, e-mail, phone and age.
     */
    #[Then('/^enthält die Mitgliederliste nur Name, E-Mail, Telefon und Alter$/')]
    public function theMemberListHasNothingElse(): void
    {
        $members = $this->responseData()['members'] ?? [];
        if ($members === []) {
            throw new RuntimeException('Die Mitgliederliste ist leer');
        }
        foreach ($members as $member) {
            $extra = array_diff(array_keys($member), ['id', 'displayName', 'email', 'phone', 'age']);
            if ($extra !== []) {
                throw new RuntimeException('Unerwartete Angaben: ' . implode(', ', $extra));
            }
        }
        $raw = (string) json_encode($members);
        foreach (['Bahnhofstrasse', 'Geheime Notiz', 'birthDate'] as $secret) {
            if (str_contains($raw, $secret)) {
                throw new RuntimeException("Die Liste enthält «{$secret}»");
            }
        }
    }

    /**
     * Checks that the list holds exactly some members.
     *
     * @param int $count Expected number.
     */
    #[Then('/^enthält die Mitgliederliste (\d+) Eintr(?:ag|äge)$/')]
    public function theMemberListHasEntries(int $count): void
    {
        $actual = count($this->responseData()['members'] ?? []);
        if ($actual !== $count) {
            throw new RuntimeException("Erwartet {$count} Einträge, erhalten {$actual}");
        }
    }
}
