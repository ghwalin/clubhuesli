<?php

declare(strict_types=1);

namespace Clubhuesli\Service;

use Clubhuesli\Dao\ParticipationDao;
use Clubhuesli\Dao\TeamEventDao;
use Clubhuesli\Http\HttpException;
use Clubhuesli\Model\AbsenceReason;
use Clubhuesli\Model\EventKind;
use Clubhuesli\Model\Participation;
use Clubhuesli\Model\TeamEvent;
use Clubhuesli\Validation\ValidationException;
use DateTimeImmutable;
use DateTimeZone;

/**
 * The rules of registration and cancellation: who may answer when, what a late
 * cancellation is, what happens when an event moves and how an absence for a
 * period applies to the events of a player or coach.
 *
 * Players and coaches of a team answer for its trainings and matches; they are counted separately. Who did not answer
 * is «offen»; there is no stored row for that.
 */
final class ParticipationService
{
    /** Time zone in which dates and times of events are kept. */
    private const ZONE = 'Europe/Zurich';

    /** Most characters of a comment. */
    private const MAX_COMMENT = 250;

    /**
     * @param ParticipationDao $participationDao Data access for answers and absences.
     * @param TeamEventDao     $eventDao         Data access for events.
     * @param MembershipReader $reader           Read service for memberships.
     */
    public function __construct(
        private readonly ParticipationDao $participationDao,
        private readonly TeamEventDao $eventDao,
        private readonly MembershipReader $reader,
    ) {
    }

    /**
     * Returns the current moment in the time zone of the events.
     *
     * @return DateTimeImmutable The moment.
     */
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone(self::ZONE));
    }

    /**
     * Tells whether an event still takes answers: it is not cancelled and has not started.
     *
     * @param TeamEvent              $event The event.
     * @param DateTimeImmutable|null $now   The moment; defaults to now.
     *
     * @return bool True when players may still answer.
     */
    public function isOpen(TeamEvent $event, ?DateTimeImmutable $now = null): bool
    {
        $start = $event->getStart();

        // Dates are local wall-clock text, so they are compared as text in the same zone.
        return $event->getStatus() === TeamEvent::STATUS_PLANNED
            && $start !== null
            && $start->format('Y-m-d H:i') > $this->localNow($now)->format('Y-m-d H:i');
    }

    /**
     * Tells whether the registration deadline of an event is over.
     *
     * @param TeamEvent              $event The event.
     * @param DateTimeImmutable|null $now   The moment; defaults to now.
     *
     * @return bool True when it is over.
     */
    public function isDeadlinePassed(TeamEvent $event, ?DateTimeImmutable $now = null): bool
    {
        $deadline = $event->getDeadline() ?? $event->defaultDeadline();
        return $deadline !== null && $this->localNow($now)->format('Y-m-d H:i') >= $deadline;
    }

    /**
     * Returns the persons an event is for: the players of the team for a training or match, all members of the
     * group (including child groups) for an event of a group.
     *
     * @param TeamEvent $event The event.
     *
     * @return array<int, string> Ids of the persons.
     */
    public function participantIds(TeamEvent $event): array
    {
        return $event->getKind() === EventKind::EVENT
            ? $this->reader->currentMemberIds((string) $event->getTeamId())
            : $this->reader->currentPlayerIds((string) $event->getTeamId());
    }

    /**
     * Returns everybody who answers for an event: the participants and, for a training or match, the coaches.
     *
     * @param TeamEvent $event The event.
     *
     * @return array<int, string> Ids of the persons, each once.
     */
    public function recipientIds(TeamEvent $event): array
    {
        return [...$this->participantIds($event), ...$this->coachIds($event)];
    }

    /**
     * Tells whether a person has registered or cancelled for an event, or is absent on its day.
     *
     * @param TeamEvent $event    The event.
     * @param string    $personId Id of the person.
     *
     * @return bool True when no answer is missing.
     */
    public function hasAnswered(TeamEvent $event, string $personId): bool
    {
        return $this->answerOf($event, $personId) !== null
            || $this->participationDao->findAbsence($personId, (string) $event->getDate()) !== null;
    }

    /**
     * Tells whether a person may answer for an event: a player or coach of the team for a training or match, a member
     * of the group (or of a child group) for an event of a group.
     *
     * @param TeamEvent $event    The event.
     * @param string    $personId Id of the person.
     *
     * @return bool True when the person is addressed by the event.
     */
    public function isAddressedTo(TeamEvent $event, string $personId): bool
    {
        $groups = $event->getKind() === EventKind::EVENT
            ? $this->reader->memberGroupIds($personId)
            : $this->teamIdsOf($personId);

        return in_array(strtolower((string) $event->getTeamId()), array_map('strtolower', $groups), true);
    }

    /**
     * Returns the events of a period that are for a person: trainings and matches of the teams the person plays
     * in or coaches, and the events of every group the person belongs to.
     *
     * @param string      $personId Id of the person.
     * @param string|null $from     First day `YYYY-MM-DD`.
     * @param string|null $to       Last day `YYYY-MM-DD`.
     *
     * @return array<int, TeamEvent> The events (each once).
     */
    public function eventsOf(string $personId, ?string $from, ?string $to): array
    {
        $events = [];
        foreach ($this->teamIdsOf($personId) as $teamId) {
            foreach ($this->eventDao->findByTeam($teamId, $from, $to) as $event) {
                $events[(string) $event->getId()] = $event;
            }
        }
        foreach ($this->reader->memberGroupIds($personId) as $groupId) {
            foreach ($this->eventDao->findByTeam($groupId, $from, $to, EventKind::EVENT) as $event) {
                $events[(string) $event->getId()] = $event;
            }
        }

        return array_values($events);
    }

    /**
     * Records the answer of a player.
     *
     * @param TeamEvent              $event    The event.
     * @param string                 $personId Id of the player.
     * @param string                 $status   `angemeldet` or `abgemeldet`.
     * @param string|null            $reason   Reason of a cancellation (required then).
     * @param string|null            $comment  Optional comment for the coach.
     * @param string|null            $changedBy Id of the person that answers.
     * @param DateTimeImmutable|null $now      The moment; defaults to now.
     *
     * @return Participation The stored answer.
     *
     * @throws HttpException       When the event is cancelled or over, or the deadline forbids a registration.
     * @throws ValidationException When status, reason or comment are invalid.
     */
    public function respond(
        TeamEvent $event,
        string $personId,
        string $status,
        ?string $reason,
        ?string $comment,
        ?string $changedBy,
        ?DateTimeImmutable $now = null,
    ): Participation {
        if (!in_array($status, [Participation::REGISTERED, Participation::CANCELLED], true)) {
            throw new ValidationException('status', 'Bitte «angemeldet» oder «abgemeldet» wählen');
        }
        if ($event->getStatus() === TeamEvent::STATUS_CANCELLED) {
            throw new HttpException(409, 'Der Termin ist abgesagt');
        }
        if (!$this->isOpen($event, $now)) {
            throw new HttpException(409, 'Der Termin liegt in der Vergangenheit');
        }
        $comment = $comment === null || trim($comment) === '' ? null : trim($comment);
        if ($comment !== null && mb_strlen($comment) > self::MAX_COMMENT) {
            throw new ValidationException('comment', 'Der Kommentar darf höchstens ' . self::MAX_COMMENT . ' Zeichen lang sein');
        }
        $late = $this->isDeadlinePassed($event, $now);

        if ($status === Participation::REGISTERED) {
            if ($late) {
                throw new HttpException(409, 'Der Anmeldeschluss ist vorbei, eine Anmeldung ist nicht mehr möglich');
            }

            return $this->store($event, $personId, $status, null, $comment, false, $changedBy);
        }

        $reasonEnum = AbsenceReason::tryFrom((string) $reason);
        if ($reasonEnum === null) {
            throw new ValidationException('reason', 'Bitte einen Grund wählen (Krank, Verletzt, Schule/Arbeit, Ferien, Anderes)');
        }

        return $this->store($event, $personId, $status, $reasonEnum, $comment, $late, $changedBy);
    }

    /**
     * Sets the status of a player or coach on behalf of the team, also after the event took place. Reason and
     * comment of the earlier answer are dropped when the status changes; an unchanged status stays as it is.
     *
     * @param TeamEvent $event     The event.
     * @param string    $personId  Id of the player or coach.
     * @param string    $status    `attending` or `absent`.
     * @param string    $changedBy Id of the person that changes it.
     *
     * @return Participation The stored answer.
     *
     * @throws HttpException       When the event is cancelled.
     * @throws ValidationException When the status is invalid.
     */
    public function setByTeam(TeamEvent $event, string $personId, string $status, string $changedBy): Participation
    {
        if (!in_array($status, [Participation::REGISTERED, Participation::CANCELLED], true)) {
            throw new ValidationException('status', 'Bitte «angemeldet» oder «abgemeldet» wählen');
        }
        if ($event->getStatus() === TeamEvent::STATUS_CANCELLED) {
            throw new HttpException(409, 'Der Termin ist abgesagt');
        }
        $answer = $this->answerOf($event, $personId);
        if ($answer?->status === $status) {
            return $answer;
        }

        return $this->store($event, $personId, $status, null, null, false, $changedBy);
    }

    /**
     * Returns who is listed for an event: the participants and the coaches of the team.
     *
     * @param TeamEvent              $event The event.
     * @param DateTimeImmutable|null $day   Day whose team counts; defaults to today.
     *
     * @return array{players: array<int, string>, coaches: array<int, string>} Ids of the persons, each in one list only.
     */
    public function lineUp(TeamEvent $event, ?DateTimeImmutable $day = null): array
    {
        $teamId = (string) $event->getTeamId();
        if ($day === null) {
            return ['players' => $this->participantIds($event), 'coaches' => $this->coachIds($event)];
        }
        $players = $this->reader->currentPlayerIds($teamId, $day);

        return ['players' => $players, 'coaches' => array_values(array_diff($this->reader->currentCoachIds($teamId, $day), $players))];
    }

    /**
     * Returns the answers of the given persons (including «offen»).
     *
     * @param TeamEvent          $event     The event.
     * @param array<int, string> $personIds The persons.
     *
     * @return array<int, array{personId: string, answer: Participation|null}> One entry per person.
     */
    public function answersFor(TeamEvent $event, array $personIds): array
    {
        return $this->answersOf($event, $personIds);
    }

    /**
     * Cancels a player for all events of the player's teams in a period and remembers the absence
     * for events that are created later.
     *
     * @param string                 $personId  Id of the player.
     * @param string|null            $from      First day `YYYY-MM-DD`.
     * @param string|null            $to        Last day `YYYY-MM-DD`.
     * @param string|null            $reason    Reason (required).
     * @param string|null            $comment   Optional comment.
     * @param string                 $changedBy Id of the person that enters the absence: the player or a guardian.
     * @param DateTimeImmutable|null $now       The moment; defaults to now.
     *
     * @return int Number of events the player was cancelled for.
     *
     * @throws ValidationException When a value is invalid.
     */
    public function absent(
        string $personId,
        ?string $from,
        ?string $to,
        ?string $reason,
        ?string $comment,
        string $changedBy,
        ?DateTimeImmutable $now = null,
    ): int {
        $day = static fn (?string $value): ?DateTimeImmutable => $value === null || trim($value) === ''
            ? null
            : (DateTimeImmutable::createFromFormat('!Y-m-d', trim($value)) ?: null);
        $first = $day($from);
        $last  = $day($to);
        $errors = [];
        if ($first === null) {
            $errors[] = ['field' => 'from', 'message' => 'Bitte das erste Datum der Abwesenheit erfassen'];
        }
        if ($last === null) {
            $errors[] = ['field' => 'to', 'message' => 'Bitte das letzte Datum der Abwesenheit erfassen'];
        } elseif ($first !== null && $last < $first) {
            $errors[] = ['field' => 'to', 'message' => 'Das Enddatum darf nicht vor dem Startdatum liegen'];
        }
        $reasonEnum = AbsenceReason::tryFrom((string) $reason);
        if ($reasonEnum === null) {
            $errors[] = ['field' => 'reason', 'message' => 'Bitte einen Grund wählen (Krank, Verletzt, Schule/Arbeit, Ferien, Anderes)'];
        }
        $comment = $comment === null || trim($comment) === '' ? null : trim($comment);
        if ($comment !== null && mb_strlen($comment) > self::MAX_COMMENT) {
            $errors[] = ['field' => 'comment', 'message' => 'Der Kommentar darf höchstens ' . self::MAX_COMMENT . ' Zeichen lang sein'];
        }
        if ($errors !== []) {
            throw ValidationException::fromErrors($errors);
        }

        $this->participationDao->addAbsence($personId, $first->format('Y-m-d'), $last->format('Y-m-d'), $reasonEnum, $comment, $changedBy);

        $count = 0;
        foreach ($this->eventsOf($personId, $first->format('Y-m-d'), $last->format('Y-m-d')) as $event) {
            if ($this->isOpen($event, $now)) {
                $this->store($event, $personId, Participation::CANCELLED, $reasonEnum, $comment, $this->isDeadlinePassed($event, $now), $changedBy);
                ++$count;
            }
        }

        return $count;
    }

    /**
     * Lists the current and coming absences of some persons.
     *
     * @param array<int, string>     $personIds Ids of the persons.
     * @param DateTimeImmutable|null $now       The moment; defaults to now.
     *
     * @return array<int, array{id: string, personId: string, from: string, to: string, reason: AbsenceReason, comment: string|null, createdBy: string|null}>
     *     The absences ordered by their first day.
     */
    public function absencesOf(array $personIds, ?DateTimeImmutable $now = null): array
    {
        return $this->participationDao->findAbsencesFrom($personIds, $this->localNow($now)->format('Y-m-d'));
    }

    /**
     * Deletes an absence and takes back the cancellations it caused: for the events of the period that are still
     * open the person is «offen» again, or cancelled by another absence that covers the day. Answers given or
     * changed afterwards stay, as do those for past and cancelled events.
     *
     * @param array{id: string, personId: string, from: string, to: string, reason: AbsenceReason, comment: string|null, createdBy: string|null} $absence
     *     The absence, as {@see self::absencesOf()} returns it.
     * @param DateTimeImmutable|null $now The moment; defaults to now.
     */
    public function removeAbsence(array $absence, ?DateTimeImmutable $now = null): void
    {
        $personId = $absence['personId'];
        $this->participationDao->deleteAbsence($absence['id']);

        foreach ($this->eventsOf($personId, $absence['from'], $absence['to']) as $event) {
            $answer = $this->answerOf($event, $personId);
            // Only an answer that still is what the absence wrote.
            $caused = $answer !== null && $answer->status === Participation::CANCELLED
                && $answer->reason === $absence['reason'] && $answer->comment === $absence['comment']
                && strtolower((string) $answer->changedBy) === strtolower($absence['createdBy'] ?? $personId);
            if (!$caused || !$this->isOpen($event, $now)) {
                continue;
            }
            $other = $this->participationDao->findAbsence($personId, (string) $event->getDate());
            if ($other === null) {
                $this->participationDao->delete((string) $event->getId(), $personId);
            } else {
                $this->store($event, $personId, Participation::CANCELLED, $other['reason'], $other['comment'], $answer->shortNotice, $other['createdBy'] ?? $personId);
            }
        }
    }

    /**
     * Applies the stored absences to new events: players and coaches who are absent on that day are cancelled.
     *
     * @param array<int, TeamEvent>  $events New events of one team.
     * @param DateTimeImmutable|null $now    The moment; defaults to now.
     */
    public function applyAbsences(array $events, ?DateTimeImmutable $now = null): void
    {
        foreach ($events as $event) {
            foreach ([...$this->participantIds($event), ...$this->coachIds($event)] as $personId) {
                $absence = $this->participationDao->findAbsence($personId, (string) $event->getDate());
                if ($absence !== null && $this->isOpen($event, $now)) {
                    $this->store($event, $personId, Participation::CANCELLED, $absence['reason'], $absence['comment'], false, $absence['createdBy'] ?? $personId);
                }
            }
        }
    }

    /**
     * Resets all answers to an event: everybody is «offen» again (the event moved).
     *
     * @param TeamEvent $event The event.
     */
    public function reset(TeamEvent $event): void
    {
        $this->participationDao->deleteByEvent((string) $event->getId());
    }

    /**
     * Tells whether somebody has registered or cancelled for the event.
     *
     * @param TeamEvent $event The event.
     *
     * @return bool True when at least one answer exists.
     */
    public function hasAnswers(TeamEvent $event): bool
    {
        return $this->participationDao->hasAnswers((string) $event->getId());
    }

    /**
     * Returns the answer of a player.
     *
     * @param TeamEvent $event    The event.
     * @param string    $personId Id of the player.
     *
     * @return Participation|null The answer, or null for «offen».
     */
    public function answerOf(TeamEvent $event, string $personId): ?Participation
    {
        return $this->participationDao->find((string) $event->getId(), $personId);
    }

    /**
     * Counts the current players of the team by their answer to an event: registered, cancelled and
     * «offen» (not answered yet). Only numbers, never names or reasons, so every player may see them.
     *
     * @param TeamEvent $event The event.
     *
     * @return array{registered: int, cancelled: int, open: int} The numbers.
     */
    public function counts(TeamEvent $event): array
    {
        return self::tally($this->answersOfTeam($event));
    }

    /**
     * Counts the coaches of the team by their answer, separately from the players.
     *
     * @param TeamEvent $event The event.
     *
     * @return array{registered: int, cancelled: int, open: int} The numbers.
     */
    public function coachCounts(TeamEvent $event): array
    {
        return self::tally($this->answersOfCoaches($event));
    }

    /**
     * @param array<int, array{personId: string, answer: Participation|null}> $rows Answers.
     *
     * @return array{registered: int, cancelled: int, open: int} The numbers by answer.
     */
    private static function tally(array $rows): array
    {
        $counts = ['registered' => 0, 'cancelled' => 0, 'open' => 0];
        foreach ($rows as $row) {
            $status = $row['answer']?->status ?? Participation::OPEN;
            if ($status === Participation::REGISTERED) {
                ++$counts['registered'];
            } elseif ($status === Participation::CANCELLED) {
                ++$counts['cancelled'];
            } else {
                ++$counts['open'];
            }
        }

        return $counts;
    }

    /**
     * Returns the answers of all players of the team (including «offen»), for the coaches.
     *
     * @param TeamEvent $event The event.
     *
     * @return array<int, array{personId: string, answer: Participation|null}> One entry per current player.
     */
    public function answersOfTeam(TeamEvent $event): array
    {
        return $this->answersOf($event, $this->participantIds($event));
    }

    /**
     * Returns the answers of the coaches of the team (including «offen»). An event of a group has no coaches of its own,
     * and who also plays in the team counts as player only.
     *
     * @param TeamEvent $event The event.
     *
     * @return array<int, array{personId: string, answer: Participation|null}> One entry per current coach.
     */
    public function answersOfCoaches(TeamEvent $event): array
    {
        return $this->answersOf($event, $this->coachIds($event));
    }

    /**
     * @param TeamEvent $event The event.
     *
     * @return array<int, string> Ids of the coaches of a training or match who do not play in the team.
     */
    private function coachIds(TeamEvent $event): array
    {
        if ($event->getKind() === EventKind::EVENT) {
            return [];
        }

        return array_values(array_diff($this->reader->currentCoachIds((string) $event->getTeamId()), $this->participantIds($event)));
    }

    /**
     * @param string $personId Id of the person.
     *
     * @return array<int, string> Teams the person plays in or coaches.
     */
    private function teamIdsOf(string $personId): array
    {
        return array_values(array_unique([...$this->reader->playedTeamIds($personId), ...$this->reader->coachedTeamIds($personId)]));
    }

    /**
     * @param TeamEvent          $event     The event.
     * @param array<int, string> $personIds The persons.
     *
     * @return array<int, array{personId: string, answer: Participation|null}> One entry per person.
     */
    private function answersOf(TeamEvent $event, array $personIds): array
    {
        $byPerson = [];
        foreach ($this->participationDao->findByEvent((string) $event->getId()) as $answer) {
            $byPerson[strtolower($answer->personId)] = $answer;
        }

        return array_map(
            static fn (string $personId): array => ['personId' => $personId, 'answer' => $byPerson[strtolower($personId)] ?? null],
            $personIds
        );
    }

    /**
     * Stores an answer.
     *
     * @param TeamEvent          $event      The event.
     * @param string             $personId   Id of the player.
     * @param string             $status     The status.
     * @param AbsenceReason|null $reason     The reason.
     * @param string|null        $comment    The comment.
     * @param bool               $shortNotice Whether it is a late cancellation.
     * @param string|null        $changedBy  Id of the person that answered.
     *
     * @return Participation The stored answer.
     */
    private function store(
        TeamEvent $event,
        string $personId,
        string $status,
        ?AbsenceReason $reason,
        ?string $comment,
        bool $shortNotice,
        ?string $changedBy,
    ): Participation {
        $answer = new Participation(
            (string) $event->getId(),
            $personId,
            $status,
            $reason,
            $comment,
            $shortNotice,
            new DateTimeImmutable('now', new DateTimeZone('UTC')),
            $changedBy
        );
        $this->participationDao->save($answer);

        return $answer;
    }

    /**
     * Returns a moment in the time zone of the events.
     *
     * @param DateTimeImmutable|null $now A moment; defaults to now.
     *
     * @return DateTimeImmutable The moment as local time.
     */
    private function localNow(?DateTimeImmutable $now): DateTimeImmutable
    {
        return ($now ?? new DateTimeImmutable('now'))->setTimezone(new DateTimeZone(self::ZONE));
    }
}
