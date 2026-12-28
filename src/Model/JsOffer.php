<?php

declare(strict_types=1);

namespace Clubhuesli\Model;

use Clubhuesli\Validation\ValidationException;
use Clubhuesli\Validation\Validator;
use DateTimeImmutable;

/**
 * An offer of «Jugend+Sport» in one season: its courses are teams of the club. The registration
 * itself happens in the national database (NDS); this object holds the data and the state.
 */
final class JsOffer
{
    /** The offer is being prepared. */
    public const PREPARATION = 'preparation';

    /** The offer is registered in the NDS. */
    public const REGISTERED = 'registered';

    /** The offer is settled (story «J+S Abschluss»). */
    public const CLOSED = 'closed';

    /** The user groups (Nutzergruppen) of the NDS. */
    public const USER_GROUPS = [1, 2, 3, 4, 5];

    /** Durations in minutes the NDS accepts for a training day. */
    private const TRAINING_DAY = [240, 300];

    /**
     * Returns the durations the NDS accepts, for sports of art. 1 par. 1 J+S-V-BASPO (team sports such as
     * floorball); user group 2 is by definition a sport of par. 2 (BASPO, «Import der Anwesenheitskontrolle», 11.09.2023).
     *
     * @param int    $userGroup The user group.
     * @param string $type      `training`, `match` or `training_day`.
     *
     * @return array<int, int>|null The minutes; an empty list when no duration is given; null when the activity is not possible.
     */
    public static function durations(int $userGroup, string $type): ?array
    {
        if ($type === 'training_day') {
            return self::TRAINING_DAY;
        }
        $long = [60, 90, 120, 150, 180, 210, 240, 270, 300];
        if ($type === 'match') {
            return match ($userGroup) {
                2 => $long,
                4, 5 => null,
                default => [],
            };
        }

        return match ($userGroup) {
            2 => $long,
            5 => [45, 60, 75, 90],
            default => [60, 75, 90],
        };
    }

    /** An offer should be registered this many days before it starts. */
    public const REGISTRATION_LEAD_DAYS = 30;

    public ?string $id = null;
    public string $name = '';
    public int $seasonId = 0;
    public string $startDate = '';
    public string $endDate = '';
    public int $userGroup = 1;
    public ?string $offerNumber = null;
    public string $status = self::PREPARATION;
    /** Moment of the registration in UTC (`YYYY-MM-DD HH:MM:SS`). */
    public ?string $registeredAt = null;
    public ?string $registeredBy = null;
    /** Moment the offer was closed, in UTC (`YYYY-MM-DD HH:MM:SS`). */
    public ?string $closedAt = null;
    public ?string $closedBy = null;
    /** @var array<int, string> Ids of the teams that are the courses. */
    public array $teamIds = [];

    /**
     * Takes over the values a form sends and validates them. Status and registration are not part of it.
     *
     * @param array<string, mixed> $data Payload with `name`, `seasonId`, `startDate`, `endDate`, `userGroup` and `teamIds`.
     *
     * @throws ValidationException When a value is missing or invalid.
     */
    public function fillFromArray(array $data): void
    {
        $text = static fn (string $key): ?string => is_scalar($data[$key] ?? null) ? (string) $data[$key] : null;

        $this->name     = Validator::requireText($text('name'), 'name', 2, 100, 'Bitte eine Bezeichnung erfassen (2 – 100 Zeichen)');
        $this->seasonId = (int) ($text('seasonId') ?? 0);
        foreach (['startDate' => 'Beginn', 'endDate' => 'Ende'] as $key => $label) {
            $date = Validator::optionalDate($text($key), $key);
            if ($date === null) {
                throw new ValidationException($key, "Bitte {$label} erfassen");
            }
            $this->{$key} = $date;
        }
        if ($this->endDate < $this->startDate) {
            throw new ValidationException('endDate', 'Das Ende liegt vor dem Beginn');
        }
        $this->userGroup = (int) ($text('userGroup') ?? 0);
        if (!in_array($this->userGroup, self::USER_GROUPS, true)) {
            throw new ValidationException('userGroup', 'Bitte eine Nutzergruppe wählen');
        }
        $teams         = is_array($data['teamIds'] ?? null) ? $data['teamIds'] : [];
        $this->teamIds = array_values(array_unique(array_map('strtolower', array_filter($teams, 'is_string'))));
        if ($this->teamIds === []) {
            throw new ValidationException('teamIds', 'Bitte mindestens ein Team als Kurs wählen');
        }
    }

    /**
     * Tells whether the registration is overdue: still in preparation and less than 30 days before the start.
     *
     * @param DateTimeImmutable|null $today Reference date; defaults to today.
     *
     * @return bool True when the offer is urgent.
     */
    public function isUrgent(?DateTimeImmutable $today = null): bool
    {
        $limit = ($today ?? new DateTimeImmutable('today'))->modify('+' . self::REGISTRATION_LEAD_DAYS . ' days');

        return $this->status === self::PREPARATION && $this->startDate < $limit->format('Y-m-d');
    }
}
