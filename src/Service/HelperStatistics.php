<?php

declare(strict_types=1);

namespace Clubhuesli\Service;

use Clubhuesli\Model\HelperAssignment;
use Clubhuesli\Model\HelperAssignmentStatus;
use Clubhuesli\Model\HelperEvent;

/**
 * Calculates the target and actual numbers of the assignments of an event.
 *
 * Target = generated assignments, actual = assignments with a helper, open = target − actual.
 */
final class HelperStatistics
{
    /**
     * Returns the numbers of an event.
     *
     * @param HelperEvent $event The event.
     *
     * @return array<string, mixed> Totals plus the numbers per assignment type and per shift.
     */
    public function of(HelperEvent $event): array
    {
        $all     = [];
        $byShift = [];
        $byType  = [];
        foreach ($event->getShifts() as $shift) {
            foreach ($shift->getAssignments() as $assignment) {
                $all[] = $assignment;
                $this->count($byShift[$shift->getNumber()], $assignment);
                $this->count($byType[$assignment->getLabel()], $assignment);
            }
        }
        $totals = [];
        foreach ($all as $assignment) {
            $this->count($totals, $assignment);
        }
        $totals = $this->finish($totals);
        ksort($byShift);
        ksort($byType);

        return $totals + [
            'byShift' => array_map(fn (array $row, int $number): array => ['shift' => $number] + $this->finish($row), $byShift, array_keys($byShift)),
            'byType'  => array_map(fn (array $row, string $label): array => ['label' => $label] + $this->finish($row), $byType, array_keys($byType)),
        ];
    }

    /**
     * Adds an assignment to a counter.
     *
     * @param array<string, int>|null $counter    The counter (created when null).
     * @param HelperAssignment        $assignment The assignment.
     */
    private function count(?array &$counter, HelperAssignment $assignment): void
    {
        $counter = ($counter ?? []) + ['planned' => 0, 'registered' => 0, 'done' => 0, 'noShow' => 0, 'withSubstitute' => 0, 'withoutCredit' => 0];
        $counter['planned']++;
        if (!$assignment->hasHelper()) {
            return;
        }
        $counter['registered']++;
        $counter['done'] += $assignment->getStatus() === HelperAssignmentStatus::DONE ? 1 : 0;
        $counter['noShow'] += $assignment->getStatus() === HelperAssignmentStatus::NO_SHOW ? 1 : 0;
        $counter['withSubstitute'] += $assignment->toArray()['substituteName'] !== null ? 1 : 0;
        $counter['withoutCredit'] += $assignment->getCreditedPersonId() === null ? 1 : 0;
    }

    /**
     * Adds the open number and the coverage to a counter.
     *
     * @param array<string, int> $counter The counter.
     *
     * @return array<string, int> The counter with `open` and `coverage` (percent).
     */
    private function finish(array $counter): array
    {
        $counter += ['planned' => 0, 'registered' => 0, 'done' => 0, 'noShow' => 0, 'withSubstitute' => 0, 'withoutCredit' => 0];
        $counter['open']     = $counter['planned'] - $counter['registered'];
        $counter['coverage'] = $counter['planned'] === 0 ? 100 : (int) round($counter['registered'] * 100 / $counter['planned']);

        return $counter;
    }
}
