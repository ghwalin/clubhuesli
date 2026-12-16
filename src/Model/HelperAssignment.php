<?php

declare(strict_types=1);

namespace Clubhuesli\Model;

use Clubhuesli\Uuid;
use Clubhuesli\Validation\ValidationException;
use DateInterval;
use DateTimeImmutable;

/**
 * One place in a shift (Einsatz): a copy of an assignment type taken when the event was generated. Later changes of the
 * assignment type or the event type do not reach it. Times are local times (Europe/Zurich) as `YYYY-MM-DD HH:MM`.
 */
class HelperAssignment
{
    /** @var string|null Id (UUIDv7), null until stored. */
    private ?string $id = null;

    /** @var string|null Assignment type it was copied from (origin only). */
    private ?string $assignmentTypeId = null;

    /** @var string Label (copy). */
    private string $label = '';

    /** @var string Local start `YYYY-MM-DD HH:MM`. */
    private string $startAt = '';

    /** @var string Local end `YYYY-MM-DD HH:MM`. */
    private string $endAt = '';

    /** @var string|null Description (copy). */
    private ?string $description = null;

    /** @var string|null Info URL (copy). */
    private ?string $infoUrl = null;

    /** @var int|null Minimum age (copy). */
    private ?int $minimumAge = null;

    /** @var array<int, string> Group requirement (copy), one of them is enough. */
    private array $groupIds = [];

    /** @var string|null Registered helper (person id); null = open. */
    private ?string $helperId = null;

    /** @var string|null Player who gets the credit. */
    private ?string $creditedPersonId = null;

    /** @var string|null Name of the substitute. */
    private ?string $substituteName = null;

    /** @var string|null Phone of the substitute. */
    private ?string $substitutePhone = null;

    /** @var bool Helper confirmed the age warning. */
    private bool $ageConfirmed = false;

    /** @var bool Helper confirmed the requirements of the substitute. */
    private bool $substituteConfirmed = false;

    /** @var HelperAssignmentStatus Status. */
    private HelperAssignmentStatus $status = HelperAssignmentStatus::OPEN;

    /** @var string|null Remark. */
    private ?string $remark = null;

    /** @var string|null UTC time of the registration `YYYY-MM-DD HH:MM:SS`. */
    private ?string $signedUpAt = null;

    /**
     * Copies an assignment type into an assignment of a shift.
     *
     * @param HelperAssignmentType $type       The assignment type.
     * @param string               $shiftStart Local start of the shift `YYYY-MM-DD HH:MM`.
     *
     * @return self The open assignment.
     */
    public static function copyOf(HelperAssignmentType $type, string $shiftStart): self
    {
        $start = (new DateTimeImmutable($shiftStart))->add(self::minutes((int) $type->getStartOffsetMinutes()));
        $end   = $start->add(self::minutes((int) round((float) $type->getDurationHours() * 60)));

        $assignment                   = new self();
        $assignment->id               = Uuid::generate();
        $assignment->assignmentTypeId = $type->getId();
        $assignment->label            = (string) $type->getLabel();
        $assignment->startAt          = $start->format('Y-m-d H:i');
        $assignment->endAt            = $end->format('Y-m-d H:i');
        $assignment->description      = $type->getDescription();
        $assignment->infoUrl          = $type->getInfoUrl();
        $assignment->minimumAge       = $type->getMinimumAge();
        $assignment->groupIds         = $type->getGroupIds();

        return $assignment;
    }

    /**
     * Makes an open copy of this assignment for another shift, moved by the difference of the shift starts.
     *
     * @param string $fromShiftStart Local start of the shift the assignment belongs to.
     * @param string $toShiftStart   Local start of the shift that receives the copy.
     *
     * @return self The open copy without helper, credit or remark.
     */
    public function copyToShift(string $fromShiftStart, string $toShiftStart): self
    {
        $copy                   = new self();
        $copy->id               = Uuid::generate();
        $copy->assignmentTypeId = $this->assignmentTypeId;
        $copy->label            = $this->label;
        $copy->description      = $this->description;
        $copy->infoUrl          = $this->infoUrl;
        $copy->minimumAge       = $this->minimumAge;
        $copy->groupIds         = $this->groupIds;
        $offset                 = (new DateTimeImmutable($this->startAt))->getTimestamp() - (new DateTimeImmutable($fromShiftStart))->getTimestamp();
        $length                 = (new DateTimeImmutable($this->endAt))->getTimestamp() - (new DateTimeImmutable($this->startAt))->getTimestamp();
        $start                  = (new DateTimeImmutable($toShiftStart))->modify(sprintf('%+d seconds', $offset));
        $copy->startAt          = $start->format('Y-m-d H:i');
        $copy->endAt            = $start->modify(sprintf('%+d seconds', $length))->format('Y-m-d H:i');

        return $copy;
    }

    /**
     * Moves start and end by a number of minutes (when the shift or the date of the event changes).
     *
     * @param int $minutes Minutes, negative = earlier.
     */
    public function move(int $minutes): void
    {
        $this->startAt = (new DateTimeImmutable($this->startAt))->modify(sprintf('%+d minutes', $minutes))->format('Y-m-d H:i');
        $this->endAt   = (new DateTimeImmutable($this->endAt))->modify(sprintf('%+d minutes', $minutes))->format('Y-m-d H:i');
    }

    /**
     * Overrides the times of this one assignment.
     *
     * @param string $startAt Local start `YYYY-MM-DD HH:MM`.
     * @param string $endAt   Local end `YYYY-MM-DD HH:MM`.
     *
     * @throws ValidationException When a value is no date-time or the end is not after the start.
     */
    public function setTimes(string $startAt, string $endAt): void
    {
        $format = static function (string $field, string $value): string {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i', trim(str_replace('T', ' ', $value)));
            if ($date === false || $date->format('Y-m-d H:i') !== trim(str_replace('T', ' ', $value))) {
                throw new ValidationException($field, 'Bitte Datum und Zeit angeben (JJJJ-MM-TT HH:MM)');
            }

            return $date->format('Y-m-d H:i');
        };
        $errors = [];
        $start  = $end = '';
        try {
            $start = $format('startAt', $startAt);
        } catch (ValidationException $exception) {
            array_push($errors, ...$exception->getErrors());
        }
        try {
            $end = $format('endAt', $endAt);
        } catch (ValidationException $exception) {
            array_push($errors, ...$exception->getErrors());
        }
        if ($errors === [] && $end <= $start) {
            $errors[] = ['field' => 'endAt', 'message' => 'Die Endzeit muss nach der Startzeit liegen'];
        }
        if ($errors !== []) {
            throw ValidationException::fromErrors($errors);
        }
        $this->startAt = $start;
        $this->endAt   = $end;
    }

    /**
     * Rebuilds an assignment from stored values.
     *
     * @param array<string, mixed> $values The attributes as {@see self::toStorage()} returns them.
     *
     * @return self The assignment.
     */
    public static function fromStorage(array $values): self
    {
        $assignment                      = new self();
        $assignment->id                  = (string) $values['id'];
        $assignment->assignmentTypeId    = $values['assignmentTypeId'] === null ? null : (string) $values['assignmentTypeId'];
        $assignment->label               = (string) $values['label'];
        $assignment->startAt             = (string) $values['startAt'];
        $assignment->endAt               = (string) $values['endAt'];
        $assignment->description         = $values['description'] === null ? null : (string) $values['description'];
        $assignment->infoUrl             = $values['infoUrl'] === null ? null : (string) $values['infoUrl'];
        $assignment->minimumAge          = $values['minimumAge'] === null ? null : (int) $values['minimumAge'];
        $assignment->groupIds            = array_values($values['groupIds']);
        $assignment->helperId            = $values['helperId'] === null ? null : (string) $values['helperId'];
        $assignment->creditedPersonId    = $values['creditedPersonId'] === null ? null : (string) $values['creditedPersonId'];
        $assignment->substituteName      = $values['substituteName'] === null ? null : (string) $values['substituteName'];
        $assignment->substitutePhone     = $values['substitutePhone'] === null ? null : (string) $values['substitutePhone'];
        $assignment->ageConfirmed        = (bool) $values['ageConfirmed'];
        $assignment->substituteConfirmed = (bool) $values['substituteConfirmed'];
        $assignment->status              = HelperAssignmentStatus::from((string) $values['status']);
        $assignment->remark              = $values['remark'] === null ? null : (string) $values['remark'];
        $assignment->signedUpAt          = $values['signedUpAt'] === null ? null : (string) $values['signedUpAt'];

        return $assignment;
    }

    /**
     * Returns all attributes for the storage.
     *
     * @return array<string, mixed> The attributes.
     */
    public function toStorage(): array
    {
        return [
            'id'                  => $this->id,
            'assignmentTypeId'    => $this->assignmentTypeId,
            'label'               => $this->label,
            'startAt'             => $this->startAt,
            'endAt'               => $this->endAt,
            'description'         => $this->description,
            'infoUrl'             => $this->infoUrl,
            'minimumAge'          => $this->minimumAge,
            'groupIds'            => $this->groupIds,
            'helperId'            => $this->helperId,
            'creditedPersonId'    => $this->creditedPersonId,
            'substituteName'      => $this->substituteName,
            'substitutePhone'     => $this->substitutePhone,
            'ageConfirmed'        => $this->ageConfirmed,
            'substituteConfirmed' => $this->substituteConfirmed,
            'status'              => $this->status->value,
            'remark'              => $this->remark,
            'signedUpAt'          => $this->signedUpAt,
        ];
    }

    /**
     * Returns the attributes for the JSON API.
     *
     * @return array<string, mixed> The attributes.
     */
    public function toArray(): array
    {
        $values = $this->toStorage();
        unset($values['signedUpAt']);

        return $values;
    }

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
     * @param string $id The id.
     */
    public function setId(string $id): void
    {
        $this->id = $id;
    }

    /**
     * Returns the start.
     *
     * @return string Local `YYYY-MM-DD HH:MM`.
     */
    public function getStartAt(): string
    {
        return $this->startAt;
    }

    /**
     * Returns the end.
     *
     * @return string Local `YYYY-MM-DD HH:MM`.
     */
    public function getEndAt(): string
    {
        return $this->endAt;
    }

    /**
     * Returns the label.
     *
     * @return string The label.
     */
    public function getLabel(): string
    {
        return $this->label;
    }

    /**
     * Returns the registered helper.
     *
     * @return string|null The person id, null when open.
     */
    public function getHelperId(): ?string
    {
        return $this->helperId;
    }

    /**
     * Tells whether somebody is registered.
     *
     * @return bool True when a helper is registered.
     */
    public function hasHelper(): bool
    {
        return $this->helperId !== null;
    }

    /**
     * Returns the status.
     *
     * @return HelperAssignmentStatus The status.
     */
    public function getStatus(): HelperAssignmentStatus
    {
        return $this->status;
    }

    /**
     * Returns all values for the registration of a helper.
     *
     * @return array<string, mixed> helperId, creditedPersonId, substituteName, substitutePhone, ageConfirmed,
     *                              substituteConfirmed, remark and signedUpAt.
     */
    public function registrationValues(): array
    {
        return array_intersect_key($this->toStorage(), array_flip([
            'helperId', 'creditedPersonId', 'substituteName', 'substitutePhone', 'ageConfirmed', 'substituteConfirmed', 'remark', 'signedUpAt',
        ]));
    }

    /**
     * Returns the person who gets the credit.
     *
     * @return string|null The person id.
     */
    public function getCreditedPersonId(): ?string
    {
        return $this->creditedPersonId;
    }

    /**
     * Sets the person who gets the credit.
     *
     * @param string|null $personId The person id; null means no credit.
     */
    public function setCreditedPersonId(?string $personId): void
    {
        $this->creditedPersonId = $personId;
    }

    /**
     * Sets the status of a taken assignment (registered, done, no-show).
     *
     * @param HelperAssignmentStatus $status The new status.
     */
    public function setStatus(HelperAssignmentStatus $status): void
    {
        $this->status = $status;
    }

    /**
     * Takes the registration back: the assignment is open again and carries nothing of the helper.
     */
    public function release(): void
    {
        $this->helperId            = null;
        $this->creditedPersonId    = null;
        $this->substituteName      = null;
        $this->substitutePhone     = null;
        $this->ageConfirmed        = false;
        $this->substituteConfirmed = false;
        $this->remark              = null;
        $this->signedUpAt          = null;
        $this->status              = HelperAssignmentStatus::OPEN;
    }

    /**
     * Returns the minimum age.
     *
     * @return int|null Years, null when none is required.
     */
    public function getMinimumAge(): ?int
    {
        return $this->minimumAge;
    }

    /**
     * Returns the group requirement.
     *
     * @return array<int, string> Group ids; empty means none.
     */
    public function getGroupIds(): array
    {
        return $this->groupIds;
    }

    /**
     * Returns the description.
     *
     * @return string|null The text.
     */
    public function getDescription(): ?string
    {
        return $this->description;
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
     * @param string|null $remark Text up to 500 characters; empty means none.
     *
     * @throws ValidationException When the text is too long.
     */
    public function setRemark(?string $remark): void
    {
        $remark = $remark === null ? null : trim($remark);
        $remark = $remark === '' ? null : $remark;
        if ($remark !== null && mb_strlen($remark) > 500) {
            throw new ValidationException('remark', 'Die Bemerkung darf höchstens 500 Zeichen lang sein');
        }
        $this->remark = $remark;
    }

    /**
     * Creates a date interval of minutes (negative values are subtracted by the caller's offset).
     *
     * @param int $minutes Minutes, may be negative.
     *
     * @return DateInterval The interval.
     */
    private static function minutes(int $minutes): DateInterval
    {
        $interval         = new DateInterval('PT' . abs($minutes) . 'M');
        $interval->invert = $minutes < 0 ? 1 : 0;

        return $interval;
    }
}
