<?php

declare(strict_types=1);

namespace Clubhuesli\Tests\Fake;

use Clubhuesli\Dao\ParticipationDao;
use Clubhuesli\Model\AbsenceReason;
use Clubhuesli\Model\Participation;
use Clubhuesli\Uuid;

/**
 * Participation DAO keeping its data in memory, used by the tests.
 */
final class InMemoryParticipationDao extends ParticipationDao
{
    /** @var array<string, Participation> Answers, keyed by `event|person`. */
    private array $answers = [];

    /** @var array<int, array{id: string, personId: string, from: string, to: string, reason: AbsenceReason, comment: string|null}> Absences. */
    private array $absences = [];

    /**
     * {@inheritDoc}
     */
    public function find(string $eventId, string $personId): ?Participation
    {
        return $this->answers[strtolower($eventId) . '|' . strtolower($personId)] ?? null;
    }

    /**
     * {@inheritDoc}
     */
    public function findByEvent(string $eventId): array
    {
        return array_values(array_filter(
            $this->answers,
            static fn (Participation $answer): bool => strtolower($answer->eventId) === strtolower($eventId)
        ));
    }

    /**
     * {@inheritDoc}
     */
    public function save(Participation $participation): void
    {
        $this->answers[strtolower($participation->eventId) . '|' . strtolower($participation->personId)] = $participation;
    }

    /**
     * {@inheritDoc}
     */
    public function hasAnswers(string $eventId): bool
    {
        return $this->findByEvent($eventId) !== [];
    }

    /**
     * {@inheritDoc}
     */
    public function deleteByEvent(string $eventId): void
    {
        foreach (array_keys($this->answers) as $key) {
            if (str_starts_with($key, strtolower($eventId) . '|')) {
                unset($this->answers[$key]);
            }
        }
    }

    /**
     * {@inheritDoc}
     */
    public function addAbsence(string $personId, string $from, string $to, AbsenceReason $reason, ?string $comment, string $createdBy): void
    {
        $this->absences[] = ['id' => Uuid::generate(), 'personId' => strtolower($personId), 'from' => $from, 'to' => $to, 'reason' => $reason, 'comment' => $comment, 'createdBy' => $createdBy];
    }

    /**
     * {@inheritDoc}
     */
    public function findAbsence(string $personId, string $day): ?array
    {
        foreach (array_reverse($this->absences) as $absence) {
            if ($absence['personId'] === strtolower($personId) && $absence['from'] <= $day && $absence['to'] >= $day) {
                return ['reason' => $absence['reason'], 'comment' => $absence['comment'], 'createdBy' => $absence['createdBy']];
            }
        }

        return null;
    }

    /**
     * {@inheritDoc}
     */
    public function findAbsencesFrom(array $personIds, string $day): array
    {
        $ids   = array_map('strtolower', $personIds);
        $found = array_values(array_filter(
            $this->absences,
            static fn (array $absence): bool => in_array($absence['personId'], $ids, true) && $absence['to'] >= $day
        ));
        usort($found, static fn (array $a, array $b): int => [$a['from'], $a['to']] <=> [$b['from'], $b['to']]);

        return $found;
    }

    /**
     * {@inheritDoc}
     */
    public function deleteAbsence(string $id): void
    {
        $this->absences = array_values(array_filter(
            $this->absences,
            static fn (array $absence): bool => strtolower($absence['id']) !== strtolower($id)
        ));
    }

    /**
     * {@inheritDoc}
     */
    public function delete(string $eventId, string $personId): void
    {
        unset($this->answers[strtolower($eventId) . '|' . strtolower($personId)]);
    }
}
