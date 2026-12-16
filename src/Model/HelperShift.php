<?php

declare(strict_types=1);

namespace Clubhuesli\Model;

use Clubhuesli\Uuid;

/**
 * A shift (Schicht) of a helper event with its own times and its assignments.
 */
class HelperShift
{
    /** @var string Id (UUIDv7). */
    private string $id;

    /** @var array<int, HelperAssignment> The assignments of the shift. */
    private array $assignments = [];

    /**
     * @param int    $number    Number of the shift within the event, starting at 1.
     * @param string $startTime Local start `HH:MM`.
     * @param string $endTime   Local end `HH:MM`.
     * @param string|null $id   Id of a stored shift; a new one gets an id.
     */
    public function __construct(
        private readonly int $number,
        private string $startTime,
        private string $endTime,
        ?string $id = null,
    ) {
        $this->id = $id ?? Uuid::generate();
    }

    /**
     * Returns the id.
     *
     * @return string The id.
     */
    public function getId(): string
    {
        return $this->id;
    }

    /**
     * Returns the number.
     *
     * @return int The number.
     */
    public function getNumber(): int
    {
        return $this->number;
    }

    /**
     * Returns the start time.
     *
     * @return string Local `HH:MM`.
     */
    public function getStartTime(): string
    {
        return $this->startTime;
    }

    /**
     * Returns the end time.
     *
     * @return string Local `HH:MM`.
     */
    public function getEndTime(): string
    {
        return $this->endTime;
    }

    /**
     * Changes the times.
     *
     * @param string $startTime Local start `HH:MM`.
     * @param string $endTime   Local end `HH:MM`.
     */
    public function setTimes(string $startTime, string $endTime): void
    {
        $this->startTime = $startTime;
        $this->endTime   = $endTime;
    }

    /**
     * Returns the assignments.
     *
     * @return array<int, HelperAssignment> The assignments.
     */
    public function getAssignments(): array
    {
        return $this->assignments;
    }

    /**
     * Replaces the assignments.
     *
     * @param array<int, HelperAssignment> $assignments The assignments.
     */
    public function setAssignments(array $assignments): void
    {
        $this->assignments = array_values($assignments);
    }

    /**
     * Adds an assignment.
     *
     * @param HelperAssignment $assignment The assignment.
     */
    public function addAssignment(HelperAssignment $assignment): void
    {
        $this->assignments[] = $assignment;
    }

    /**
     * Counts the registered helpers of the shift.
     *
     * @return int Number of assignments with a helper.
     */
    public function countHelpers(): int
    {
        return count(array_filter($this->assignments, static fn (HelperAssignment $a): bool => $a->hasHelper()));
    }
}
