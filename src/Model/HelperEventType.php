<?php

declare(strict_types=1);

namespace Clubhuesli\Model;

use Clubhuesli\Uuid;
use Clubhuesli\Validation\ValidationException;
use Clubhuesli\Validation\Validator;

/**
 * Template of a whole helper event (Anlassart), e.g. «Heimspiel NLB»: which assignment types (Einsatzarten) belong to
 * it and how many of each. The quantity is the target staffing; there is no separate minimum.
 *
 * The template is copied when an event is captured, later changes do not reach existing events.
 */
class HelperEventType
{
    /** Highest accepted quantity of one position. */
    public const QUANTITY_MAX = 99;

    /** @var string|null Id (UUIDv7), null as long as the type is not stored. */
    private ?string $id = null;

    /** @var string|null Unique label. */
    private ?string $label = null;

    /** @var ActivationStatus Status; new types are active. */
    private ActivationStatus $status = ActivationStatus::ACTIVE;

    /** @var array<int, array{assignmentTypeId: string, quantity: int}> Positions, each assignment type at most once. */
    private array $positions = [];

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
            throw new ValidationException('id', 'Ungültige Anlassart-Id');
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
     * Returns the positions.
     *
     * @return array<int, array{assignmentTypeId: string, quantity: int}> Assignment type and quantity.
     */
    public function getPositions(): array
    {
        return $this->positions;
    }

    /**
     * Sets the positions.
     *
     * @param array<int, mixed> $positions List of `assignmentTypeId` and `quantity`.
     *
     * @throws ValidationException When the list is empty, an assignment type occurs twice or a quantity is below 1.
     */
    public function setPositions(array $positions): void
    {
        $result = [];
        foreach ($positions as $position) {
            $id       = is_array($position) && is_string($position['assignmentTypeId'] ?? null) ? $position['assignmentTypeId'] : '';
            $quantity = is_array($position) ? ($position['quantity'] ?? null) : null;
            if (!Uuid::isValid($id)) {
                throw new ValidationException('positions', 'Bitte eine gültige Einsatzart wählen');
            }
            if (is_string($quantity) && preg_match('/^-?\d+$/', trim($quantity)) === 1) {
                $quantity = (int) trim($quantity);
            }
            if (!is_int($quantity) || $quantity < 1 || $quantity > self::QUANTITY_MAX) {
                throw new ValidationException('positions', 'Die Anzahl muss mindestens 1 sein');
            }
            $id = strtolower($id);
            if (isset($result[$id])) {
                throw new ValidationException(
                    'positions',
                    'Die Einsatzart ist dieser Anlassart bereits zugeordnet; bitte die Anzahl ändern'
                );
            }
            $result[$id] = ['assignmentTypeId' => $id, 'quantity' => $quantity];
        }
        if ($result === []) {
            throw new ValidationException('positions', 'Eine Anlassart braucht mindestens einen Einsatz');
        }
        $this->positions = array_values($result);
    }

    /**
     * Returns the total number of assignments the template generates.
     *
     * @return int The sum of the quantities.
     */
    public function getTotalQuantity(): int
    {
        return array_sum(array_column($this->positions, 'quantity'));
    }

    /**
     * Builds a type from an API payload; every invalid or missing field is reported at once.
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
        $text = static fn (string $key): ?string => is_scalar($data[$key] ?? null) ? (string) $data[$key] : null;

        $apply(static fn () => $type->setLabel($text('label')));
        $apply(static fn () => $type->setStatus($text('status')));
        $apply(static fn () => $type->setPositions(is_array($data['positions'] ?? null) ? $data['positions'] : []));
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
            'id'            => $this->getId(),
            'label'         => $this->getLabel(),
            'status'        => $this->getStatus()->value,
            'positions'     => $this->getPositions(),
            'totalQuantity' => $this->getTotalQuantity(),
        ];
    }
}
