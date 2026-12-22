<?php

declare(strict_types=1);

namespace Clubhuesli\Model;

use Clubhuesli\Uuid;
use Clubhuesli\Validation\ValidationException;
use Clubhuesli\Validation\Validator;
use DateTimeImmutable;

/**
 * The assignment of a person to a group for exactly one season.
 *
 * Membership of the parent groups is derived from the child groups and not
 * stored (see {@see GroupHierarchy}).
 */
class Membership
{
    /** Highest accepted shirt number. */
    public const MAX_SHIRT_NUMBER = 999;

    /** @var int|null Id, null as long as the membership is not stored. */
    private ?int $id = null;

    /** @var int|null Id of the group. */
    private ?string $groupId = null;

    /** @var int|null Id of the person. */
    private ?string $personId = null;

    /** @var int|null Id of the season. */
    private ?int $seasonId = null;

    /** @var MembershipRole Role; outside of teams always {@see MembershipRole::MEMBER}. */
    private MembershipRole $role = MembershipRole::MEMBER;

    /** @var string|null Free-text function, e.g. head coach. */
    private ?string $function = null;

    /** @var int|null Shirt number; players in teams only. */
    private ?int $shirtNumber = null;

    /** @var DateTimeImmutable|null Day of the entry during the season; null means the start of the season. */
    private ?DateTimeImmutable $entryDate = null;

    /** @var DateTimeImmutable|null Day of the exit during the season. */
    private ?DateTimeImmutable $exitDate = null;

    /**
     * Returns the id.
     *
     * @return int|null The id, or null when not stored yet.
     */
    public function getId(): ?int
    {
        return $this->id;
    }

    /**
     * Sets the id.
     *
     * @param int|null $id The id.
     */
    public function setId(?int $id): void
    {
        $this->id = $id;
    }

    /**
     * Returns the group id.
     *
     * @return string|null The id of the group (UUID).
     */
    public function getGroupId(): ?string
    {
        return $this->groupId;
    }

    /**
     * Sets the group id.
     *
     * @param string|null $groupId The id of the group (UUID).
     *
     * @throws ValidationException When the id is not a UUID.
     */
    public function setGroupId(?string $groupId): void
    {
        if ($groupId !== null && !Uuid::isValid($groupId)) {
            throw new ValidationException('groupId', 'Ungültige Gruppen-Id');
        }
        $this->groupId = $groupId === null ? null : strtolower($groupId);
    }

    /**
     * Returns the person id.
     *
     * @return string|null The id of the person (UUID).
     */
    public function getPersonId(): ?string
    {
        return $this->personId;
    }

    /**
     * Sets the person id.
     *
     * @param string|null $personId The id of the person (UUID).
     *
     * @throws ValidationException When the id is not a UUID.
     */
    public function setPersonId(?string $personId): void
    {
        if ($personId !== null && !Uuid::isValid($personId)) {
            throw new ValidationException('personId', 'Ungültige Personen-Id');
        }
        $this->personId = $personId === null ? null : strtolower($personId);
    }

    /**
     * Returns the season id.
     *
     * @return int|null The id of the season.
     */
    public function getSeasonId(): ?int
    {
        return $this->seasonId;
    }

    /**
     * Sets the season id.
     *
     * @param int|null $seasonId The id of the season.
     */
    public function setSeasonId(?int $seasonId): void
    {
        $this->seasonId = $seasonId;
    }

    /**
     * Returns the role.
     *
     * @return MembershipRole The role.
     */
    public function getRole(): MembershipRole
    {
        return $this->role;
    }

    /**
     * Sets the role.
     *
     * @param MembershipRole|string|null $role Role or its value; null means member.
     *
     * @throws ValidationException When the value is unknown.
     */
    public function setRole(MembershipRole|string|null $role): void
    {
        if ($role === null || (is_string($role) && trim($role) === '')) {
            $role = MembershipRole::MEMBER;
        }
        if (is_string($role)) {
            $parsed = MembershipRole::tryFrom(strtoupper(trim($role)));
            if ($parsed === null) {
                throw new ValidationException('role', 'Unbekannte Rolle');
            }
            $role = $parsed;
        }
        $this->role = $role;
    }

    /**
     * Returns the function.
     *
     * @return string|null The function, or null when none is set.
     */
    public function getFunction(): ?string
    {
        return $this->function;
    }

    /**
     * Sets the function.
     *
     * @param string|null $function Free text, at most 100 characters.
     *
     * @throws ValidationException When the text is too long.
     */
    public function setFunction(?string $function): void
    {
        $this->function = Validator::optionalText($function, 'function', 1, 100, 'Die Funktion darf höchstens 100 Zeichen lang sein');
    }

    /**
     * Returns the shirt number.
     *
     * @return int|null The shirt number, or null when none is set.
     */
    public function getShirtNumber(): ?int
    {
        return $this->shirtNumber;
    }

    /**
     * Sets the shirt number. Uniqueness within a team is deliberately not checked.
     *
     * @param int|string|null $shirtNumber Whole number from 0 to 999, or null.
     *
     * @throws ValidationException When the value is not a whole number in range.
     */
    public function setShirtNumber(int|string|null $shirtNumber): void
    {
        if (is_string($shirtNumber)) {
            $shirtNumber = trim($shirtNumber) === '' ? null : $shirtNumber;
        }
        if ($shirtNumber === null) {
            $this->shirtNumber = null;

            return;
        }
        if (is_string($shirtNumber) && preg_match('/^\d{1,3}$/', $shirtNumber) !== 1) {
            throw new ValidationException('shirtNumber', 'Die Shirtnummer muss eine ganze Zahl von 0 bis 999 sein');
        }
        $number = (int) $shirtNumber;
        if ($number < 0 || $number > self::MAX_SHIRT_NUMBER) {
            throw new ValidationException('shirtNumber', 'Die Shirtnummer muss eine ganze Zahl von 0 bis 999 sein');
        }
        $this->shirtNumber = $number;
    }

    /**
     * Returns the entry date.
     *
     * @return DateTimeImmutable|null The entry date, or null when the membership starts with the season.
     */
    public function getEntryDate(): ?DateTimeImmutable
    {
        return $this->entryDate;
    }

    /**
     * Sets the entry date.
     *
     * @param DateTimeImmutable|string|null $entryDate Date or a `YYYY-MM-DD` string; null removes it.
     *
     * @throws ValidationException When the string is not a valid date.
     */
    public function setEntryDate(DateTimeImmutable|string|null $entryDate): void
    {
        if (is_string($entryDate)) {
            $normalised = Validator::optionalDate($entryDate, 'entryDate');
            $entryDate  = $normalised === null ? null : new DateTimeImmutable($normalised);
        }
        $this->entryDate = $entryDate?->setTime(0, 0);
    }

    /**
     * Returns the exit date.
     *
     * @return DateTimeImmutable|null The exit date, or null when the person has not left.
     */
    public function getExitDate(): ?DateTimeImmutable
    {
        return $this->exitDate;
    }

    /**
     * Sets the exit date.
     *
     * @param DateTimeImmutable|string|null $exitDate Date or a `YYYY-MM-DD` string; null removes it.
     *
     * @throws ValidationException When the date is invalid.
     */
    public function setExitDate(DateTimeImmutable|string|null $exitDate): void
    {
        if (is_string($exitDate)) {
            $normalised = Validator::optionalDate($exitDate, 'exitDate');
            $exitDate   = $normalised === null ? null : new DateTimeImmutable($normalised);
        }
        $this->exitDate = $exitDate?->setTime(0, 0);
    }

    /**
     * Tells whether the person is still a member on a day: the exit date is
     * empty or not passed yet.
     *
     * @param DateTimeImmutable|null $today The reference day; defaults to today.
     *
     * @return bool True when the person has not left before the day.
     */
    public function hasNotLeftOn(?DateTimeImmutable $today = null): bool
    {
        $day = ($today ?? new DateTimeImmutable('today'))->setTime(0, 0);

        return $this->getExitDate() === null || $this->getExitDate() >= $day;
    }

    /**
     * Tells whether the membership counts as active: its season is current or
     * in the future and the exit date is empty or not reached yet.
     *
     * @param Season                 $season The season of the membership.
     * @param DateTimeImmutable|null $today  The reference day; defaults to today.
     *
     * @return bool True when the membership is active.
     */
    public function isActive(Season $season, ?DateTimeImmutable $today = null): bool
    {
        return $season->isCurrentOrFuture($today) && $this->hasNotLeftOn($today);
    }

    /**
     * Tells whether the membership belongs to the current members of its group:
     * the season is the current one and the exit date is not reached.
     *
     * @param Season                 $season The season of the membership.
     * @param DateTimeImmutable|null $today  The reference day; defaults to today.
     *
     * @return bool True when the person is a current member.
     */
    public function isCurrent(Season $season, ?DateTimeImmutable $today = null): bool
    {
        return $season->isCurrent($today) && $this->hasNotLeftOn($today);
    }

    /**
     * Checks the membership against group, season and person.
     *
     * The role is normalised on the way: outside of teams it becomes
     * {@see MembershipRole::MEMBER}.
     *
     * @param Group          $group       The group.
     * @param Season         $season      The season.
     * @param AbstractPerson $person      The person.
     * @param bool           $checkPerson Whether to check that the person may join a team; only
     *                                    done when a membership is created, so that later
     *                                    corrections (e.g. an exit) stay possible.
     *
     * @return array<int, array{field: string, message: string}> The errors found; empty when valid.
     */
    public function validateAgainst(
        Group $group,
        Season $season,
        AbstractPerson $person,
        bool $checkPerson = true
    ): array {
        $errors = [];

        if ($group->isTeam()) {
            if ($checkPerson && !$person instanceof NaturalPerson) {
                return [['field' => 'personId', 'message' => 'Nur natürliche Personen können Mitglied eines Teams sein']];
            }
            if ($checkPerson && !$person instanceof TeamMember) {
                return [['field' => 'personId', 'message' => 'Nur Teammitglieder können einem Team zugeordnet werden']];
            }
            if ($this->getRole() === MembershipRole::MEMBER) {
                $errors[] = ['field' => 'role', 'message' => 'Bitte Rolle wählen (Spielerin oder Coach)'];
            }
        } else {
            $this->role = MembershipRole::MEMBER;
        }

        if ($this->getShirtNumber() !== null && $this->getRole() !== MembershipRole::PLAYER) {
            $errors[] = ['field' => 'shirtNumber', 'message' => 'Eine Shirtnummer gibt es nur bei Spielerinnen'];
        }

        $exitDate  = $this->getExitDate();
        $entryDate = $this->getEntryDate();
        if ($entryDate !== null && $exitDate !== null && $exitDate < $entryDate) {
            $errors[] = ['field' => 'exitDate', 'message' => 'Das Austrittsdatum darf nicht vor dem Eintrittsdatum liegen'];
        }

        return $errors;
    }

    /**
     * Returns warnings for dates outside of the season; they do not prevent saving.
     *
     * @param Season $season The season of the membership.
     *
     * @return array<int, string> The warnings; empty when the dates fit.
     */
    public function warnings(Season $season): array
    {
        $warnings = [];
        if ($this->getEntryDate() !== null && !$season->contains($this->getEntryDate())) {
            $warnings[] = 'Das Eintrittsdatum liegt ausserhalb der Saison ' . $season->getName();
        }
        if ($this->getExitDate() !== null && !$season->contains($this->getExitDate())) {
            $warnings[] = 'Das Austrittsdatum liegt ausserhalb der Saison ' . $season->getName();
        }

        return $warnings;
    }

    /**
     * Fills the editable attributes from an API payload.
     *
     * @param array<string, mixed> $data Payload with `role`, `function`, `shirtNumber`, `entryDate` and `exitDate`.
     *
     * @throws ValidationException When a value is invalid.
     */
    public function fillFromArray(array $data): void
    {
        $this->setRole(is_string($data['role'] ?? null) ? $data['role'] : null);
        $this->setFunction(is_string($data['function'] ?? null) ? $data['function'] : null);
        $shirt = $data['shirtNumber'] ?? null;
        $this->setShirtNumber(is_int($shirt) || is_string($shirt) ? $shirt : null);
        $this->setEntryDate(is_string($data['entryDate'] ?? null) ? $data['entryDate'] : null);
        $this->setExitDate(is_string($data['exitDate'] ?? null) ? $data['exitDate'] : null);
    }

    /**
     * Returns the attributes for the JSON API.
     *
     * @return array<string, mixed> The attributes.
     */
    public function toArray(): array
    {
        return [
            'id'          => $this->getId(),
            'groupId'     => $this->getGroupId(),
            'personId'    => $this->getPersonId(),
            'seasonId'    => $this->getSeasonId(),
            'role'        => $this->getRole()->value,
            'roleLabel'   => $this->getRole()->label(),
            'function'    => $this->getFunction(),
            'shirtNumber' => $this->getShirtNumber(),
            'entryDate'   => $this->getEntryDate()?->format('Y-m-d'),
            'exitDate'    => $this->getExitDate()?->format('Y-m-d'),
        ];
    }
}
