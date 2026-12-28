<?php

declare(strict_types=1);

namespace Clubhuesli\Model;

use DateInterval;
use DateTimeImmutable;

/**
 * A training or a match of a team. Date and times are the local wall-clock time
 * (Europe/Zurich), so a weekly series keeps its time across the change between
 * summer and winter time.
 *
 * The values are kept as sent; {@see self::validate()} checks all rules at once.
 */
class TeamEvent
{
    /** Status of an event that takes place. */
    public const STATUS_PLANNED = 'planned';

    /** Status of a cancelled event; it stays in the calendar. */
    public const STATUS_CANCELLED = 'cancelled';

    /** Most events one weekly series may have. */
    public const MAX_SERIES = 60;

    /** @var string|null Id (UUID), null as long as the event is not stored. */
    private ?string $id = null;

    /** @var bool Whether members are reminded (events of a group only). */
    private bool $reminder = false;

    /** @var string|null When the event was stored. */
    private ?string $createdAt = null;

    /** @var string|null Id of the team (UUID). */
    private ?string $teamId = null;

    /** @var EventKind Training or match. */
    private EventKind $kind = EventKind::TRAINING;

    /** @var string|null Title, at most 100 characters. */
    private ?string $title = null;

    /** @var string|null Date `YYYY-MM-DD`. */
    private ?string $date = null;

    /** @var string|null Start `HH:MM`. */
    private ?string $startTime = null;

    /** @var string|null End `HH:MM`. */
    private ?string $endTime = null;

    /** @var string|null Place, at most 150 characters. */
    private ?string $location = null;

    /** @var string|null Description or notes. */
    private ?string $description = null;

    /** @var string|null Opponent (matches). */
    private ?string $opponent = null;

    /** @var bool|null True for a home game, false for an away game (matches). */
    private ?bool $home = null;

    /** @var int|null Number of participants at most; null means unlimited. */
    private ?int $maxParticipants = null;

    /** @var string|null Registration deadline `YYYY-MM-DD HH:MM`. */
    private ?string $deadline = null;

    /** @var string|null Id of the weekly series (UUID). */
    private ?string $seriesId = null;

    /** @var string Status: planned or cancelled. */
    private string $status = self::STATUS_PLANNED;

    /** @var string|null Id of the coach that created the event (UUID). */
    private ?string $createdBy = null;

    /** @var string|null Raw value of the field `maxParticipants` as sent (to report invalid input). */
    private ?string $rawMax = null;

    /**
     * Returns the id.
     *
     * @return string|null The id, or null when not stored yet.
     */
    public function getId(): ?string
    {
        return $this->id;
    }

    /**
     * Sets the id.
     *
     * @param string|null $id The id (UUID).
     */
    public function setId(?string $id): void
    {
        $this->id = $id;
    }

    /**
     * Returns the id of the team.
     *
     * @return string|null The id (UUID).
     */
    public function getTeamId(): ?string
    {
        return $this->teamId;
    }

    /**
     * Sets the id of the team.
     *
     * @param string|null $teamId The id (UUID).
     */
    public function setTeamId(?string $teamId): void
    {
        $this->teamId = $teamId;
    }

    /**
     * Returns the kind.
     *
     * @return EventKind Training or match.
     */
    public function getKind(): EventKind
    {
        return $this->kind;
    }

    /**
     * Sets the kind.
     *
     * @param EventKind $kind Training or match.
     */
    public function setKind(EventKind $kind): void
    {
        $this->kind = $kind;
    }

    /**
     * Returns the title.
     *
     * @return string|null The title.
     */
    public function getTitle(): ?string
    {
        return $this->title;
    }

    /**
     * Returns the date.
     *
     * @return string|null The date `YYYY-MM-DD`.
     */
    public function getDate(): ?string
    {
        return $this->date;
    }

    /**
     * Returns the start time.
     *
     * @return string|null The time `HH:MM`.
     */
    public function getStartTime(): ?string
    {
        return $this->startTime;
    }

    /**
     * Returns the end time.
     *
     * @return string|null The time `HH:MM`.
     */
    public function getEndTime(): ?string
    {
        return $this->endTime;
    }

    /**
     * Returns the place.
     *
     * @return string|null The place.
     */
    public function getLocation(): ?string
    {
        return $this->location;
    }

    /**
     * Returns the description.
     *
     * @return string|null The description.
     */
    public function getDescription(): ?string
    {
        return $this->description;
    }

    /**
     * Returns the opponent.
     *
     * @return string|null The opponent (matches).
     */
    public function getOpponent(): ?string
    {
        return $this->opponent;
    }

    /**
     * Tells whether it is a home game.
     *
     * @return bool|null True for home, false for away, null for a training.
     */
    public function isHome(): ?bool
    {
        return $this->home;
    }

    /**
     * Returns the maximum number of participants.
     *
     * @return int|null The number, or null for unlimited.
     */
    public function getMaxParticipants(): ?int
    {
        return $this->maxParticipants;
    }

    /**
     * Returns the registration deadline.
     *
     * @return string|null The deadline `YYYY-MM-DD HH:MM`.
     */
    public function getDeadline(): ?string
    {
        return $this->deadline;
    }

    /**
     * Sets the registration deadline.
     *
     * @param string|null $deadline The deadline `YYYY-MM-DD HH:MM`.
     */
    public function setDeadline(?string $deadline): void
    {
        $this->deadline = $deadline;
    }

    /**
     * Returns the id of the series.
     *
     * @return string|null The id (UUID), or null for a single event.
     */
    public function getSeriesId(): ?string
    {
        return $this->seriesId;
    }

    /**
     * Sets the id of the series.
     *
     * @param string|null $seriesId The id (UUID).
     */
    public function setSeriesId(?string $seriesId): void
    {
        $this->seriesId = $seriesId;
    }

    /**
     * Returns the status.
     *
     * @return string The status.
     */
    public function getStatus(): string
    {
        return $this->status;
    }

    /**
     * Sets the status.
     *
     * @param string $status {@see self::STATUS_PLANNED} or {@see self::STATUS_CANCELLED}.
     */
    public function setStatus(string $status): void
    {
        $this->status = $status === self::STATUS_CANCELLED ? self::STATUS_CANCELLED : self::STATUS_PLANNED;
    }

    /**
     * Returns the coach that created the event.
     *
     * @return string|null The id (UUID).
     */
    public function getCreatedBy(): ?string
    {
        return $this->createdBy;
    }

    /**
     * Sets the coach that created the event.
     *
     * @param string|null $createdBy The id (UUID).
     */
    public function setCreatedBy(?string $createdBy): void
    {
        $this->createdBy = $createdBy;
    }

    /**
     * Tells whether members are reminded of an event of a group. Trainings and matches follow the setting of the team.
     *
     * @return bool True when the reminder is switched on.
     */
    public function hasReminder(): bool
    {
        return $this->reminder;
    }

    /**
     * Returns when the event was stored.
     *
     * @return string|null `YYYY-MM-DD HH:MM:SS`, null as long as the event is not stored.
     */
    public function getCreatedAt(): ?string
    {
        return $this->createdAt;
    }

    /**
     * Sets when the event was stored; done by the data access.
     *
     * @param string|null $createdAt `YYYY-MM-DD HH:MM:SS`.
     */
    public function setCreatedAt(?string $createdAt): void
    {
        $this->createdAt = $createdAt;
    }

    /**
     * Returns the start as a point in time (local time).
     *
     * @return DateTimeImmutable|null The start, or null when date or time are missing or invalid.
     */
    public function getStart(): ?DateTimeImmutable
    {
        if ($this->date === null || $this->startTime === null) {
            return null;
        }
        $start = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $this->date . ' ' . $this->startTime);

        return $start === false ? null : $start;
    }

    /**
     * Tells whether the event lies in the past: its day is before today.
     *
     * @param DateTimeImmutable|null $today The reference day; defaults to today.
     *
     * @return bool True for a past event.
     */
    public function isPast(?DateTimeImmutable $today = null): bool
    {
        $today = ($today ?? new DateTimeImmutable('today'))->format('Y-m-d');

        return $this->date !== null && $this->date < $today;
    }

    /**
     * Returns the default registration deadline: 24 hours before the start.
     *
     * @return string|null The deadline `YYYY-MM-DD HH:MM`, or null when the start is not known.
     */
    public function defaultDeadline(): ?string
    {
        return $this->getStart()?->sub(new DateInterval('PT24H'))->format('Y-m-d H:i');
    }

    /**
     * Returns a copy of the event for another day, with the deadline moved by the same distance.
     *
     * @param int $days Number of days to move.
     *
     * @return static The copy without id.
     */
    public function movedByDays(int $days): static
    {
        $copy     = clone $this;
        $copy->id = null;
        $shift    = new DateInterval('P' . $days . 'D');
        if ($this->date !== null) {
            $copy->date = (new DateTimeImmutable($this->date))->add($shift)->format('Y-m-d');
        }
        if ($this->deadline !== null) {
            $deadline = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $this->deadline);
            if ($deadline !== false) {
                $copy->deadline = $deadline->add($shift)->format('Y-m-d H:i');
            }
        }

        return $copy;
    }

    /**
     * Takes over the values of a payload; fields that are missing stay as they are.
     *
     * @param array<string, mixed> $data Payload with `title`, `date`, `startTime`, `endTime`, `location`,
     *                                   `description`, `opponent`, `home`, `maxParticipants` and `deadline`.
     */
    public function fillFromArray(array $data): void
    {
        $text = static function (mixed $value): ?string {
            if (!is_string($value) && !is_int($value)) {
                return null;
            }
            $value = trim((string) $value);

            return $value === '' ? null : $value;
        };
        foreach (['title', 'location', 'description', 'opponent'] as $field) {
            if (array_key_exists($field, $data)) {
                $this->{$field} = $text($data[$field]);
            }
        }
        if (array_key_exists('date', $data)) {
            $this->date = $text($data['date']);
        }
        foreach (['startTime' => 'start', 'endTime' => 'end'] as $field => $unused) {
            if (array_key_exists($field, $data)) {
                $value        = $text($data[$field]);
                $this->{$field} = $value !== null && preg_match('/^\d{2}:\d{2}:\d{2}$/', $value) === 1 ? substr($value, 0, 5) : $value;
            }
        }
        if (array_key_exists('home', $data)) {
            $this->home = is_bool($data['home']) ? $data['home'] : (in_array($data['home'], [1, '1', 'true'], true)
                ? true
                : (in_array($data['home'], [0, '0', 'false'], true) ? false : null));
        }
        if (array_key_exists('maxParticipants', $data)) {
            $this->rawMax          = $text($data['maxParticipants']);
            $this->maxParticipants = $this->rawMax !== null && ctype_digit($this->rawMax) ? (int) $this->rawMax : null;
        }
        if (array_key_exists('reminder', $data)) {
            $this->reminder = in_array($data['reminder'], [true, 1, '1', 'true'], true);
        }
        if (array_key_exists('deadline', $data)) {
            $value          = $text($data['deadline']);
            $this->deadline = $value === null ? null : str_replace('T', ' ', $value);
        }
    }

    /**
     * Checks all rules.
     *
     * @param bool                   $isNew Whether the date must not lie in the past (a new event of a group, a moved date).
     * @param DateTimeImmutable|null $today The reference day; defaults to today.
     *
     * @return array<int, array{field: string, message: string}> The violated rules; empty when valid.
     */
    public function validate(bool $isNew, ?DateTimeImmutable $today = null): array
    {
        $errors = [];
        $add    = static function (string $field, string $message) use (&$errors): void {
            $errors[] = ['field' => $field, 'message' => $message];
        };
        $time = static fn (?string $value): bool => $value !== null && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) === 1;

        $dateOk = false;
        if ($this->date === null) {
            $add('date', 'Bitte Datum erfassen');
        } elseif (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $this->date, $m) !== 1 || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            $add('date', 'Bitte gültiges Datum eingeben (JJJJ-MM-TT)');
        } elseif ($isNew && $this->isPast($today)) {
            $add('date', 'Das Datum darf nicht in der Vergangenheit liegen');
        } else {
            $dateOk = true;
        }

        $startOk = $time($this->startTime);
        $endOk   = $time($this->endTime);
        if (!$startOk) {
            $add('startTime', $this->startTime === null ? 'Bitte Startzeit erfassen' : 'Bitte gültige Startzeit eingeben (HH:MM)');
        }
        if (!$endOk) {
            $add('endTime', $this->endTime === null ? 'Bitte Endzeit erfassen' : 'Bitte gültige Endzeit eingeben (HH:MM)');
        }
        if ($startOk && $endOk && $this->endTime <= $this->startTime) {
            $add('endTime', 'Die Endzeit muss nach der Startzeit liegen');
        }

        if ($this->location === null) {
            $add('location', 'Bitte Ort erfassen');
        } elseif (mb_strlen($this->location) > 150) {
            $add('location', 'Der Ort darf höchstens 150 Zeichen lang sein');
        }
        if ($this->kind === EventKind::EVENT && $this->title === null) {
            $add('title', 'Bitte Titel erfassen');
        }
        if ($this->title !== null && mb_strlen($this->title) > 100) {
            $add('title', 'Der Titel darf höchstens 100 Zeichen lang sein');
        }

        if ($this->kind === EventKind::MATCH) {
            if ($this->opponent === null) {
                $add('opponent', 'Bitte Gegner erfassen');
            } elseif (mb_strlen($this->opponent) > 100) {
                $add('opponent', 'Der Gegner darf höchstens 100 Zeichen lang sein');
            }
            if ($this->home === null) {
                $add('home', 'Bitte Heim oder Auswärts wählen');
            }
        }

        if ($this->rawMax !== null && ($this->maxParticipants === null || $this->maxParticipants < 1)) {
            $add('maxParticipants', 'Bitte eine ganze Zahl ab 1 eingeben oder das Feld leer lassen');
        }

        if ($this->deadline !== null) {
            $deadline = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $this->deadline);
            $start    = $dateOk && $startOk ? $this->getStart() : null;
            if ($deadline === false) {
                $add('deadline', 'Bitte gültigen Anmeldeschluss eingeben (JJJJ-MM-TT HH:MM)');
            } elseif ($start !== null && $deadline >= $start) {
                $add('deadline', 'Der Anmeldeschluss muss vor dem Beginn liegen');
            }
        }

        return $errors;
    }

    /**
     * Returns the attributes for the JSON API.
     *
     * @return array<string, mixed> The attributes.
     */
    public function toArray(): array
    {
        return [
            'id'              => $this->id,
            'teamId'          => $this->teamId,
            'kind'             => $this->kind->value,
            'kindLabel'        => $this->kind->label(),
            'title'           => $this->title,
            'date'            => $this->date,
            'startTime'       => $this->startTime,
            'endTime'         => $this->endTime,
            'location'        => $this->location,
            'description'     => $this->description,
            'opponent'        => $this->opponent,
            'home'            => $this->home,
            'maxParticipants' => $this->maxParticipants,
            'deadline'        => $this->deadline,
            'seriesId'        => $this->seriesId,
            'status'          => $this->status,
            'past'            => $this->isPast(),
            'reminder'        => $this->reminder,
        ];
    }

    /**
     * Builds an event from a database row.
     *
     * @param array<string, mixed> $row The row (ids as hex, see {@see \Clubhuesli\Dao\TeamEventDao}).
     *
     * @return static The event.
     */
    public static function fromRow(array $row): static
    {
        $event = new static();
        $event->id              = (string) $row['id'];
        $event->teamId          = (string) $row['team_id'];
        $event->kind            = EventKind::from((string) $row['kind']);
        $event->title           = $row['title'] === null ? null : (string) $row['title'];
        $event->date            = (string) $row['event_date'];
        $event->startTime       = substr((string) $row['start_time'], 0, 5);
        $event->endTime         = substr((string) $row['end_time'], 0, 5);
        $event->location        = (string) $row['location'];
        $event->description     = $row['description'] === null ? null : (string) $row['description'];
        $event->opponent        = $row['opponent'] === null ? null : (string) $row['opponent'];
        $event->home            = $row['home'] === null ? null : (bool) $row['home'];
        $event->maxParticipants = $row['max_participants'] === null ? null : (int) $row['max_participants'];
        $event->deadline        = $row['deadline'] === null ? null : substr((string) $row['deadline'], 0, 16);
        $event->seriesId        = $row['series_id'] === null ? null : (string) $row['series_id'];
        $event->status          = (string) $row['status'];
        $event->createdBy       = $row['created_by'] === null ? null : (string) $row['created_by'];

        $event->reminder        = (bool) ($row['reminder'] ?? false);
        $event->createdAt       = isset($row['created_at']) ? (string) $row['created_at'] : null;

        return $event;
    }
}
