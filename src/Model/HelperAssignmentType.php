<?php

declare(strict_types=1);

namespace Clubhuesli\Model;

use Clubhuesli\Uuid;
use Clubhuesli\Validation\ValidationException;
use Clubhuesli\Validation\Validator;

/**
 * Template of a single helper task (Einsatzart), e.g. «Spielsekretär» or «Kuchenbuffet»: when it starts relative to
 * the start of the shift, how long it lasts, a description and who may take it (groups, minimum age).
 *
 * The groups are a hard requirement (one of them is enough), the minimum age only a warning.
 */
class HelperAssignmentType
{
    /** Lowest accepted minimum age in years. */
    public const MIN_AGE_FROM = 6;

    /** Highest accepted minimum age in years. */
    public const MIN_AGE_TO = 99;

    /** Maximum length of the description text. */
    public const DESCRIPTION_MAX = 500;

    /** @var string|null Id (UUIDv7), null as long as the type is not stored. */
    private ?string $id = null;

    /** @var string|null Unique label. */
    private ?string $label = null;

    /** @var int|null Start in minutes against the start of the shift; negative means before. */
    private ?int $startOffsetMinutes = null;

    /** @var float|null Duration in hours, greater than 0, one decimal. */
    private ?float $durationHours = null;

    /** @var string|null Plain description text. */
    private ?string $description = null;

    /** @var string|null Link to further information. */
    private ?string $infoUrl = null;

    /** @var int|null Minimum age in years; null means no check. */
    private ?int $minimumAge = null;

    /** @var array<int, string> Ids of the groups of which a person must belong to at least one. */
    private array $groupIds = [];

    /** @var ActivationStatus Status; new types are active. */
    private ActivationStatus $status = ActivationStatus::ACTIVE;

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
     * @param string|null $id The id (UUID in canonical text form).
     *
     * @throws ValidationException When the id is not a UUID.
     */
    public function setId(?string $id): void
    {
        if ($id !== null && !Uuid::isValid($id)) {
            throw new ValidationException('id', 'Ungültige Einsatzart-Id');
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
     * @param string|null $label The label, 1 to 100 characters.
     *
     * @throws ValidationException When the label is missing or too long.
     */
    public function setLabel(?string $label): void
    {
        $this->label = Validator::requireText($label, 'label', 1, 100, 'Bitte Bezeichnung erfassen (höchstens 100 Zeichen)');
    }

    /**
     * Returns the start offset.
     *
     * @return int|null Minutes against the start of the shift (negative = before).
     */
    public function getStartOffsetMinutes(): ?int
    {
        return $this->startOffsetMinutes;
    }

    /**
     * Sets the start offset.
     *
     * @param int|string|null $minutes Whole number of minutes; negative starts before the shift, 0 with it.
     *
     * @throws ValidationException When the value is missing or not a whole number.
     */
    public function setStartOffsetMinutes(int|string|null $minutes): void
    {
        if (is_string($minutes)) {
            $minutes = trim($minutes);
            $minutes = preg_match('/^-?\d+$/', $minutes) === 1 ? (int) $minutes : null;
        }
        if ($minutes === null || abs($minutes) > 24 * 60) {
            throw new ValidationException('startOffsetMinutes', 'Bitte den Startoffset in Minuten erfassen (ganze Zahl)');
        }
        $this->startOffsetMinutes = $minutes;
    }

    /**
     * Returns the duration.
     *
     * @return float|null Hours.
     */
    public function getDurationHours(): ?float
    {
        return $this->durationHours;
    }

    /**
     * Sets the duration.
     *
     * @param int|float|string|null $hours Hours, greater than 0, one decimal at most.
     *
     * @throws ValidationException When the value is missing, not positive or has more than one decimal.
     */
    public function setDurationHours(int|float|string|null $hours): void
    {
        if (is_string($hours)) {
            $hours = str_replace(',', '.', trim($hours));
            $hours = is_numeric($hours) ? (float) $hours : null;
        }
        if ($hours === null) {
            throw new ValidationException('durationHours', 'Bitte die Dauer in Stunden erfassen');
        }
        $hours = (float) $hours;
        if ($hours <= 0) {
            throw new ValidationException('durationHours', 'Die Dauer muss grösser als 0 sein');
        }
        if (abs($hours * 10 - round($hours * 10)) > 1e-9 || $hours > 24) {
            throw new ValidationException('durationHours', 'Die Dauer darf höchstens 24 Stunden haben und nur eine Dezimalstelle');
        }
        $this->durationHours = round($hours, 1);
    }

    /**
     * Returns the description.
     *
     * @return string|null The description text.
     */
    public function getDescription(): ?string
    {
        return $this->description;
    }

    /**
     * Sets the description.
     *
     * @param string|null $description Plain text, up to 500 characters; empty means none.
     *
     * @throws ValidationException When the text is too long.
     */
    public function setDescription(?string $description): void
    {
        $description = $description === null ? null : trim(str_replace("\r\n", "\n", $description));
        $description = $description === '' ? null : $description;
        if ($description !== null && mb_strlen($description) > self::DESCRIPTION_MAX) {
            throw new ValidationException('description', 'Die Beschreibung darf höchstens 500 Zeichen lang sein');
        }
        $this->description = $description;
    }

    /**
     * Returns the info URL.
     *
     * @return string|null The URL.
     */
    public function getInfoUrl(): ?string
    {
        return $this->infoUrl;
    }

    /**
     * Sets the info URL.
     *
     * @param string|null $url A valid http(s) URL up to 255 characters; empty means none.
     *
     * @throws ValidationException When the value is not a valid URL.
     */
    public function setInfoUrl(?string $url): void
    {
        $url = Validator::trimToNull($url);
        if ($url !== null) {
            $valid = mb_strlen($url) <= 255
                && filter_var($url, FILTER_VALIDATE_URL) !== false
                && in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true);
            if (!$valid) {
                throw new ValidationException('infoUrl', 'Bitte eine gültige URL angeben');
            }
        }
        $this->infoUrl = $url;
    }

    /**
     * Returns the minimum age.
     *
     * @return int|null Years, or null when no age is checked.
     */
    public function getMinimumAge(): ?int
    {
        return $this->minimumAge;
    }

    /**
     * Sets the minimum age.
     *
     * @param int|string|null $years Whole number of years from 6 to 99; empty means no check.
     *
     * @throws ValidationException When the value is outside of the range.
     */
    public function setMinimumAge(int|string|null $years): void
    {
        $message = 'Das Mindestalter muss zwischen 6 und 99 Jahren liegen';
        if (is_string($years)) {
            $years = trim($years);
            if ($years === '') {
                $years = null;
            } elseif (preg_match('/^\d+$/', $years) === 1) {
                $years = (int) $years;
            } else {
                throw new ValidationException('minimumAge', $message);
            }
        }
        if ($years !== null && ($years < self::MIN_AGE_FROM || $years > self::MIN_AGE_TO)) {
            throw new ValidationException('minimumAge', $message);
        }
        $this->minimumAge = $years;
    }

    /**
     * Returns the groups of the requirement.
     *
     * @return array<int, string> Group ids; empty means everybody may take the assignment.
     */
    public function getGroupIds(): array
    {
        return $this->groupIds;
    }

    /**
     * Sets the groups of the requirement.
     *
     * @param array<int, mixed> $groupIds Group ids; duplicates are ignored.
     *
     * @throws ValidationException When an id is not a UUID.
     */
    public function setGroupIds(array $groupIds): void
    {
        $unique = [];
        foreach ($groupIds as $groupId) {
            if (!is_string($groupId) || !Uuid::isValid($groupId)) {
                throw new ValidationException('groupIds', 'Ungültige Gruppe');
            }
            $unique[strtolower($groupId)] = true;
        }
        $this->groupIds = array_keys($unique);
    }

    /**
     * Returns the status.
     *
     * @return ActivationStatus The status.
     */
    public function getStatus(): ActivationStatus
    {
        return $this->status;
    }

    /**
     * Sets the status.
     *
     * @param ActivationStatus|string|null $status Status or its value; null means active.
     *
     * @throws ValidationException When the value is unknown.
     */
    public function setStatus(ActivationStatus|string|null $status): void
    {
        if ($status === null || $status === '') {
            $status = ActivationStatus::ACTIVE;
        }
        if (is_string($status)) {
            $parsed = ActivationStatus::tryFrom(strtolower(trim($status)));
            if ($parsed === null) {
                throw new ValidationException('status', 'Unbekannter Status');
            }
            $status = $parsed;
        }
        $this->status = $status;
    }

    /**
     * Tells whether the type is active.
     *
     * @return bool True when active.
     */
    public function isActive(): bool
    {
        return $this->status === ActivationStatus::ACTIVE;
    }

    /**
     * Builds a type from an API payload; every invalid or missing mandatory field is reported at once.
     *
     * @param array<string, mixed> $data Payload.
     *
     * @return static The type.
     *
     * @throws ValidationException When a value is invalid or a mandatory one is missing.
     */
    public static function fromArray(array $data): static
    {
        $type   = new static();
        $errors = [];
        $apply  = static function (callable $setter) use (&$errors): void {
            try {
                $setter();
            } catch (ValidationException $exception) {
                array_push($errors, ...$exception->getErrors());
            }
        };
        $text   = static fn (string $key): ?string => is_scalar($data[$key] ?? null) ? (string) $data[$key] : null;
        $number = static fn (string $key): int|float|string|null => is_int($data[$key] ?? null) || is_float($data[$key] ?? null)
            ? $data[$key]
            : $text($key);

        $apply(static fn () => $type->setLabel($text('label')));
        $apply(static fn () => $type->setStartOffsetMinutes(
            is_int($data['startOffsetMinutes'] ?? null) ? $data['startOffsetMinutes'] : $text('startOffsetMinutes')
        ));
        $apply(static fn () => $type->setDurationHours($number('durationHours')));
        $apply(static fn () => $type->setDescription($text('description')));
        $apply(static fn () => $type->setInfoUrl($text('infoUrl')));
        $apply(static fn () => $type->setMinimumAge(
            is_int($data['minimumAge'] ?? null) ? $data['minimumAge'] : $text('minimumAge')
        ));
        $apply(static fn () => $type->setGroupIds(is_array($data['groupIds'] ?? null) ? $data['groupIds'] : []));
        $apply(static fn () => $type->setStatus($text('status')));
        if ($errors !== []) {
            throw ValidationException::fromErrors($errors);
        }

        return $type;
    }

    /**
     * Returns the attributes for the JSON API.
     *
     * @return array<string, mixed> The attributes.
     */
    public function toArray(): array
    {
        return [
            'id'                 => $this->getId(),
            'label'              => $this->getLabel(),
            'startOffsetMinutes' => $this->getStartOffsetMinutes(),
            'durationHours'      => $this->getDurationHours(),
            'description'        => $this->getDescription(),
            'infoUrl'            => $this->getInfoUrl(),
            'minimumAge'         => $this->getMinimumAge(),
            'groupIds'           => $this->getGroupIds(),
            'status'             => $this->getStatus()->value,
        ];
    }
}
