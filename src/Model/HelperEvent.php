<?php

declare(strict_types=1);

namespace Clubhuesli\Model;

use Clubhuesli\Uuid;
use Clubhuesli\Validation\ValidationException;
use Clubhuesli\Validation\Validator;
use DateTimeImmutable;

/**
 * A helper event (Anlass) with its shifts and assignments. It is not the game or training of the team plan.
 *
 * The date and times are local times (Europe/Zurich). The event type is chosen once; the assignments are copies.
 */
class HelperEvent
{
    /** Highest number of shifts. */
    public const SHIFTS_MAX = 20;

    /** @var string|null Id (UUIDv7), null until stored. */
    private ?string $id = null;

    /** @var string|null Label. */
    private ?string $label = null;

    /** @var string|null Event type the assignments were copied from. */
    private ?string $eventTypeId = null;

    /** @var string|null Date `YYYY-MM-DD`. */
    private ?string $date = null;

    /** @var string|null Start `HH:MM`. */
    private ?string $startTime = null;

    /** @var string|null End `HH:MM`. */
    private ?string $endTime = null;

    /** @var int|null Season the date belongs to; null when it is in no season. */
    private ?int $seasonId = null;

    /** @var string|null Location. */
    private ?string $location = null;

    /** @var string|null Remark. */
    private ?string $remark = null;

    /** @var array<int, string> Ids of the linked matches of the team plan. */
    private array $gameIds = [];

    /** @var array<string, array{date: string, startTime: string, status: string}> State of each linked match when the coordinator last saw it. */
    private array $seenGames = [];

    /** @var int|null Days before the event on which the coordinator is reminded; null means the system default. */
    private ?int $reminderDays = null;

    /** @var string|null Moment (UTC) of the reminder to the coordinator; it is sent at most once. */
    private ?string $reminderSentAt = null;

    /** @var HelperEventStatus Status. */
    private HelperEventStatus $status = HelperEventStatus::ACTIVE;

    /** @var array<int, HelperShift> Shifts, numbered from 1. */
    private array $shifts = [];

    /**
     * Returns the id.
     *
     * @return string|null The id.
     */
    public function getId(): ?string
    {
        return $this->id;
    }

    /**
     * Sets the id.
     *
     * @param string|null $id The id.
     *
     * @throws ValidationException When the id is not a UUID.
     */
    public function setId(?string $id): void
    {
        if ($id !== null && !Uuid::isValid($id)) {
            throw new ValidationException('id', 'Ungültige Anlass-Id');
        }
        $this->id = $id === null ? null : strtolower($id);
    }

    /**
     * Returns the label.
     *
     * @return string|null The label.
     */
    public function getLabel(): ?string
    {
        return $this->label;
    }

    /**
     * Sets the label.
     *
     * @param string|null $label 1 to 150 characters.
     *
     * @throws ValidationException When missing or too long.
     */
    public function setLabel(?string $label): void
    {
        $this->label = Validator::requireText($label, 'label', 1, 150, 'Bitte Bezeichnung erfassen (höchstens 150 Zeichen)');
    }

    /**
     * Returns the event type.
     *
     * @return string|null Id of the event type.
     */
    public function getEventTypeId(): ?string
    {
        return $this->eventTypeId;
    }

    /**
     * Sets the event type.
     *
     * @param string|null $id Id of the event type.
     *
     * @throws ValidationException When missing or no UUID.
     */
    public function setEventTypeId(?string $id): void
    {
        if ($id === null || !Uuid::isValid($id)) {
            throw new ValidationException('eventTypeId', 'Bitte eine Anlassart wählen');
        }
        $this->eventTypeId = strtolower($id);
    }

    /**
     * Returns the date.
     *
     * @return string|null `YYYY-MM-DD`.
     */
    public function getDate(): ?string
    {
        return $this->date;
    }

    /**
     * Sets the date.
     *
     * @param string|null $date `YYYY-MM-DD`.
     *
     * @throws ValidationException When missing or no date.
     */
    public function setDate(?string $date): void
    {
        $date = Validator::optionalDate($date, 'date');
        if ($date === null) {
            throw new ValidationException('date', 'Bitte ein Datum erfassen');
        }
        $this->date = $date;
    }

    /**
     * Returns the start time.
     *
     * @return string|null `HH:MM`.
     */
    public function getStartTime(): ?string
    {
        return $this->startTime;
    }

    /**
     * Returns the end time.
     *
     * @return string|null `HH:MM`.
     */
    public function getEndTime(): ?string
    {
        return $this->endTime;
    }

    /**
     * Sets start and end time and checks that the end is after the start.
     *
     * @param string|null $startTime `HH:MM`.
     * @param string|null $endTime   `HH:MM`.
     *
     * @throws ValidationException When a time is missing, invalid or the end is not after the start.
     */
    public function setTimes(?string $startTime, ?string $endTime): void
    {
        $errors = [];
        $start  = self::time($startTime, 'startTime', 'Bitte eine Startzeit erfassen', $errors);
        $end    = self::time($endTime, 'endTime', 'Bitte eine Endzeit erfassen', $errors);
        if ($errors === [] && $end <= $start) {
            $errors[] = ['field' => 'endTime', 'message' => 'Die Endzeit muss nach der Startzeit liegen'];
        }
        if ($errors !== []) {
            throw ValidationException::fromErrors($errors);
        }
        $this->startTime = $start;
        $this->endTime   = $end;
    }

    /**
     * Returns the season.
     *
     * @return int|null Id of the season, null when the date is in no season.
     */
    public function getSeasonId(): ?int
    {
        return $this->seasonId;
    }

    /**
     * Sets the season.
     *
     * @param int|null $seasonId Id of the season the date belongs to.
     */
    public function setSeasonId(?int $seasonId): void
    {
        $this->seasonId = $seasonId;
    }

    /**
     * Returns the location.
     *
     * @return string|null The location.
     */
    public function getLocation(): ?string
    {
        return $this->location;
    }

    /**
     * Sets the location.
     *
     * @param string|null $location Up to 150 characters; empty means none.
     *
     * @throws ValidationException When too long.
     */
    public function setLocation(?string $location): void
    {
        $this->location = Validator::optionalText($location, 'location', 1, 150, 'Der Ort darf höchstens 150 Zeichen lang sein');
    }

    /**
     * Returns the remark.
     *
     * @return string|null The remark.
     */
    public function getRemark(): ?string
    {
        return $this->remark;
    }

    /**
     * Sets the remark.
     *
     * @param string|null $remark Free text; empty means none.
     */
    public function setRemark(?string $remark): void
    {
        $remark = $remark === null ? null : trim($remark);
        $this->remark = $remark === '' ? null : $remark;
    }

    /**
     * Returns the ids of the linked matches.
     *
     * @return array<int, string> The ids (UUIDs).
     */
    public function getGameIds(): array
    {
        return $this->gameIds;
    }

    /**
     * Sets the linked matches.
     *
     * @param mixed $ids List of match ids; empty or null means none.
     *
     * @throws ValidationException When the value is not a list of ids.
     */
    public function setGameIds(mixed $ids): void
    {
        if ($ids === null || $ids === '') {
            $ids = [];
        }
        if (!is_array($ids) || array_filter($ids, static fn (mixed $id): bool => !is_string($id) || $id === '') !== []) {
            throw new ValidationException('gameIds', 'Die Spiele sind ungültig');
        }
        $this->gameIds = array_values(array_unique($ids));
    }

    /**
     * Returns the state of the linked matches when the coordinator last saw them.
     *
     * @return array<string, array{date: string, startTime: string, status: string}> By match id.
     */
    public function getSeenGames(): array
    {
        return $this->seenGames;
    }

    /**
     * Sets the state of the linked matches that the coordinator has seen.
     *
     * @param array<string, array{date: string, startTime: string, status: string}> $seen By match id; other ids are dropped.
     */
    public function setSeenGames(array $seen): void
    {
        $this->seenGames = array_intersect_key($seen, array_flip($this->gameIds));
    }

    /**
     * Returns the days before the event on which the coordinator is reminded.
     *
     * @return int|null The days; null means the system default.
     */
    public function getReminderDays(): ?int
    {
        return $this->reminderDays;
    }

    /**
     * Sets the days before the event on which the coordinator is reminded.
     *
     * @param mixed $days Whole number from 0 to 60; empty means the system default.
     *
     * @throws ValidationException When the value is not a whole number from 0 to 60.
     */
    public function setReminderDays(mixed $days): void
    {
        if ($days === null || $days === '') {
            $this->reminderDays = null;

            return;
        }
        if (!is_int($days) && !(is_string($days) && ctype_digit($days)) || (int) $days > 60) {
            throw new ValidationException('reminderDays', 'Die Erinnerung muss zwischen 0 und 60 Tage vor dem Anlass liegen');
        }
        $this->reminderDays = (int) $days;
    }

    /**
     * Returns when the coordinator was reminded.
     *
     * @return string|null Moment (UTC), null when no reminder was sent.
     */
    public function getReminderSentAt(): ?string
    {
        return $this->reminderSentAt;
    }

    /**
     * Sets when the coordinator was reminded.
     *
     * @param string|null $sentAt Moment (UTC), null to arm the reminder again.
     */
    public function setReminderSentAt(?string $sentAt): void
    {
        $this->reminderSentAt = $sentAt;
    }

    /**
     * Returns the status.
     *
     * @return HelperEventStatus The status.
     */
    public function getStatus(): HelperEventStatus
    {
        return $this->status;
    }

    /**
     * Sets the status.
     *
     * @param HelperEventStatus|string|null $status Status or its value; null means active.
     *
     * @throws ValidationException When unknown.
     */
    public function setStatus(HelperEventStatus|string|null $status): void
    {
        if ($status === null || $status === '') {
            $status = HelperEventStatus::ACTIVE;
        }
        if (is_string($status)) {
            $parsed = HelperEventStatus::tryFrom(strtolower(trim($status)));
            if ($parsed === null) {
                throw new ValidationException('status', 'Unbekannter Status');
            }
            $status = $parsed;
        }
        $this->status = $status;
    }

    /**
     * Returns the shifts.
     *
     * @return array<int, HelperShift> The shifts ordered by number.
     */
    public function getShifts(): array
    {
        return $this->shifts;
    }

    /**
     * Replaces the shifts (also used when loading).
     *
     * @param array<int, HelperShift> $shifts The shifts.
     */
    public function setShifts(array $shifts): void
    {
        $this->shifts = array_values($shifts);
    }

    /**
     * Builds the times of the shifts from a payload and checks them against the times of the event.
     *
     * @param mixed $count Wanted number of shifts, null = as many as listed (at least 1).
     * @param mixed $list  List of shifts with `startTime` and `endTime`.
     *
     * @return array<int, array{startTime: string, endTime: string}> The times, one entry per shift.
     *
     * @throws ValidationException When the number is invalid or a shift time is missing, invalid or outside of the event.
     */
    public function shiftTimes(mixed $count, mixed $list): array
    {
        $list = is_array($list) ? array_values($list) : [];
        if ($count === null || $count === '') {
            $count = max(1, count($list));
        }
        if (is_string($count) && preg_match('/^\d+$/', trim($count)) === 1) {
            $count = (int) trim($count);
        }
        if (!is_int($count) || $count < 1 || $count > self::SHIFTS_MAX) {
            throw new ValidationException('shiftCount', 'Die Anzahl Schichten muss eine ganze Zahl von 1 bis 20 sein');
        }
        if ($count === 1 && $list === []) {
            return [['startTime' => (string) $this->startTime, 'endTime' => (string) $this->endTime]];
        }
        if (count($list) !== $count) {
            throw new ValidationException('shifts', 'Bitte für jede Schicht eine Start- und eine Endzeit angeben');
        }
        $result = [];
        foreach ($list as $shift) {
            $errors = [];
            $start  = self::time(is_array($shift) && is_string($shift['startTime'] ?? null) ? $shift['startTime'] : null, 'shifts', 'Bitte für jede Schicht eine Start- und eine Endzeit angeben', $errors);
            $end    = self::time(is_array($shift) && is_string($shift['endTime'] ?? null) ? $shift['endTime'] : null, 'shifts', 'Bitte für jede Schicht eine Start- und eine Endzeit angeben', $errors);
            if ($errors !== []) {
                throw new ValidationException('shifts', 'Bitte für jede Schicht eine Start- und eine Endzeit angeben');
            }
            if ($end <= $start) {
                throw new ValidationException('shifts', 'Die Endzeit muss nach der Startzeit liegen');
            }
            if ($this->startTime !== null && $this->endTime !== null && ($start < $this->startTime || $end > $this->endTime)) {
                throw new ValidationException('shifts', 'Die Schicht muss innerhalb der Zeiten des Anlasses liegen');
            }
            $result[] = ['startTime' => $start, 'endTime' => $end];
        }

        return $result;
    }

    /**
     * Returns the local start of a shift.
     *
     * @param HelperShift $shift The shift.
     *
     * @return string `YYYY-MM-DD HH:MM`.
     */
    public function shiftStart(HelperShift $shift): string
    {
        return $this->date . ' ' . $shift->getStartTime();
    }

    /**
     * Finds the shift that holds an assignment.
     *
     * @param string $assignmentId Id of the assignment.
     *
     * @return HelperShift|null The shift, or null.
     */
    public function shiftOf(string $assignmentId): ?HelperShift
    {
        foreach ($this->shifts as $shift) {
            foreach ($shift->getAssignments() as $assignment) {
                if ($assignment->getId() === $assignmentId) {
                    return $shift;
                }
            }
        }

        return null;
    }

    /**
     * Counts all registered helpers of the event.
     *
     * @return int Number of assignments with a helper.
     */
    public function countHelpers(): int
    {
        return array_sum(array_map(static fn (HelperShift $shift): int => $shift->countHelpers(), $this->shifts));
    }

    /**
     * Tells whether the date lies before today.
     *
     * @return bool True when the date is in the past.
     */
    public function isInThePast(): bool
    {
        $today = new DateTimeImmutable('today', new \DateTimeZone('Europe/Zurich'));

        return $this->date !== null && $this->date < $today->format('Y-m-d');
    }

    /**
     * Builds an event from an API payload; all invalid or missing fields are reported at once.
     *
     * The shifts and their assignments are not part of it, see {@see self::shiftTimes()}.
     *
     * @param array<string, mixed> $data Payload with label, eventTypeId, date, startTime, endTime, location, remark.
     *
     * @return static The event.
     *
     * @throws ValidationException When a value is invalid or missing.
     */
    public static function fromArray(array $data): static
    {
        $event  = new static();
        $errors = [];
        $apply  = static function (callable $setter) use (&$errors): void {
            try {
                $setter();
            } catch (ValidationException $exception) {
                array_push($errors, ...$exception->getErrors());
            }
        };
        $text = static fn (string $key): ?string => is_scalar($data[$key] ?? null) ? (string) $data[$key] : null;

        $apply(static fn () => $event->setLabel($text('label')));
        $apply(static fn () => $event->setEventTypeId($text('eventTypeId')));
        $apply(static fn () => $event->setDate($text('date')));
        $apply(static fn () => $event->setTimes($text('startTime'), $text('endTime')));
        $apply(static fn () => $event->setLocation($text('location')));
        $apply(static fn () => $event->setRemark($text('remark')));
        $apply(static fn () => $event->setGameIds($data['gameIds'] ?? null));
        $apply(static fn () => $event->setReminderDays($data['reminderDays'] ?? null));
        if ($errors !== []) {
            throw ValidationException::fromErrors($errors);
        }

        return $event;
    }

    /**
     * Returns the attributes without the shifts for the JSON API.
     *
     * @return array<string, mixed> The attributes.
     */
    public function toArray(): array
    {
        return [
            'id'          => $this->id,
            'label'       => $this->label,
            'eventTypeId' => $this->eventTypeId,
            'date'        => $this->date,
            'startTime'   => $this->startTime,
            'endTime'     => $this->endTime,
            'shiftCount'  => count($this->shifts),
            'seasonId'    => $this->seasonId,
            'location'    => $this->location,
            'remark'      => $this->remark,
            'gameIds'     => $this->gameIds,
            'reminderDays' => $this->reminderDays,
            'reminderSentAt' => $this->reminderSentAt,
            'status'      => $this->status->value,
        ];
    }

    /**
     * Reads a `HH:MM` time.
     *
     * @param string|null                                $value   Raw value, `HH:MM` or `HH:MM:SS`.
     * @param string                                     $field   Field of the error.
     * @param string                                     $message Message when missing or invalid.
     * @param array<int, array{field: string, message: string}> $errors Collects the error.
     *
     * @return string The time `HH:MM`, empty on error.
     */
    private static function time(?string $value, string $field, string $message, array &$errors): string
    {
        $value = $value === null ? '' : trim($value);
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)(:[0-5]\d)?$/', $value, $matches) !== 1) {
            $errors[] = ['field' => $field, 'message' => $message];

            return '';
        }

        return $matches[1] . ':' . $matches[2];
    }
}
