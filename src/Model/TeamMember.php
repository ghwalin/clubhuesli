<?php

declare(strict_types=1);

namespace Clubhuesli\Model;

use Clubhuesli\Validation\ValidationException;
use Clubhuesli\Validation\Validator;
use DateTimeImmutable;

/**
 * A team member: player or coach. Whether somebody acts as a player or as a
 * coach is decided per group membership, so a person who does both still has a
 * single record.
 *
 * Compared with a plain natural person a team member has a mandatory birth
 * date, a social security (AHV) and a J+S number, and – while a minor – a photo
 * consent and links to the persons holding custody.
 */
class TeamMember extends NaturalPerson
{
    /** Values of the sex, as the national sports database (NDS) knows them. */
    public const SEXES = ['m', 'w'];

    /** Values of the nationality (NDS). */
    public const NATIONALITIES = ['CH', 'FL', 'Andere'];

    /** Values of the mother tongue (NDS). */
    public const MOTHER_TONGUES = ['DE', 'FR', 'IT', 'Andere'];


    /** @var string|null `m` or `w`. */
    private ?string $sex = null;

    /** @var string|null Nationality, see {@see self::NATIONALITIES}. */
    private ?string $nationality = null;

    /** @var string|null Mother tongue, see {@see self::MOTHER_TONGUES}. */
    private ?string $motherTongue = null;

    /** @var string|null Swiss social security number, format `756.XXXX.XXXX.XX`. */
    private ?string $ahvNumber = null;

    /** @var string|null J+S number. */
    private ?string $jsNumber = null;

    /** @var string|null Licence number of the association; optional. */
    private ?string $licenseNumber = null;

    /** @var bool Consent to publish photos; only for minors, default no. */
    private bool $photoConsent = false;

    /** @var License|null Licence of a player; null = nicht angegeben. */
    private ?License $license = null;

    /** @var string|null Id of the person who stated the licence when capturing. */
    private ?string $licenseStatedBy = null;

    /** @var string|null Moment (`Y-m-d H:i:s`) the licence was stated. */
    private ?string $licenseStatedAt = null;

    /** @var string|null Moment (`Y-m-d H:i:s`) the office marked the application as done; null = open. */
    private ?string $licenseAppliedAt = null;

    /** @var string|null Id of the person who marked it as done. */
    private ?string $licenseAppliedBy = null;

    /** @var array<string, true> Guardians to store unconfirmed, keyed by id. */
    private array $unconfirmedGuardians = [];

    /** @var array<string, NaturalPerson> Persons holding custody, keyed by their id. */
    private array $guardians = [];

    /**
     * A minor team member linked to at least one guardian needs no e-mail
     * address of its own: group e-mails go to the guardians.
     *
     * {@inheritDoc}
     */
    public function isEmailRequired(): bool
    {
        return !($this->isMinor() && $this->getGuardians() !== []);
    }

    /**
     * Sets the birth date, which is mandatory for team members.
     *
     * @param DateTimeImmutable|string|null $birthDate Birth date or a `YYYY-MM-DD` string.
     *
     * @throws ValidationException When the date is missing, invalid or in the future.
     */
    public function setBirthDate(DateTimeImmutable|string|null $birthDate): void
    {
        if ($birthDate === null || $birthDate === '') {
            throw new ValidationException('birthDate', 'Geburtsdatum ist für Teammitglieder erforderlich');
        }
        parent::setBirthDate($birthDate);
    }

    /**
     * @return string|null Geschlecht, or null when unknown.
     */
    public function getSex(): ?string
    {
        return $this->sex;
    }

    /**
     * @param string|null $sex One of {@see self::SEXES}; empty for unknown.
     *
     * @throws ValidationException When the value is not in the list.
     */
    public function setSex(?string $sex): void
    {
        $this->sex = self::choice($sex, self::SEXES, 'sex');
    }

    /**
     * @return string|null Nationalität, or null when unknown.
     */
    public function getNationality(): ?string
    {
        return $this->nationality;
    }

    /**
     * @param string|null $nationality One of {@see self::NATIONALITIES}; empty for unknown.
     *
     * @throws ValidationException When the value is not in the list.
     */
    public function setNationality(?string $nationality): void
    {
        $this->nationality = self::choice($nationality, self::NATIONALITIES, 'nationality');
    }

    /**
     * @return string|null Muttersprache, or null when unknown.
     */
    public function getMotherTongue(): ?string
    {
        return $this->motherTongue;
    }

    /**
     * @param string|null $motherTongue One of {@see self::MOTHER_TONGUES}; empty for unknown.
     *
     * @throws ValidationException When the value is not in the list.
     */
    public function setMotherTongue(?string $motherTongue): void
    {
        $this->motherTongue = self::choice($motherTongue, self::MOTHER_TONGUES, 'motherTongue');
    }

    /**
     * @param array<int, string> $allowed The values.
     *
     * @throws ValidationException When the value is not one of them.
     */
    private static function choice(?string $value, array $allowed, string $field): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!in_array($value, $allowed, true)) {
            throw new ValidationException($field, 'Bitte einen Wert aus der Liste wählen');
        }

        return $value;
    }

    /**
     * Returns the social security number.
     *
     * @return string|null The AHV number, or null when none is known.
     */
    public function getAhvNumber(): ?string
    {
        return $this->ahvNumber;
    }

    /**
     * Sets the social security number.
     *
     * @param string|null $ahvNumber The AHV number in the format `756.XXXX.XXXX.XX`.
     *
     * @throws ValidationException When format or check digit is wrong.
     */
    public function setAhvNumber(?string $ahvNumber): void
    {
        $this->ahvNumber = Validator::optionalAhvNumber($ahvNumber);
    }

    /**
     * Returns the J+S number.
     *
     * @return string|null The J+S number, or null when none is known.
     */
    public function getJsNumber(): ?string
    {
        return $this->jsNumber;
    }

    /**
     * Sets the J+S number.
     *
     * @param string|null $jsNumber The J+S number.
     *
     * @throws ValidationException When the number is longer than 30 characters.
     */
    public function setJsNumber(?string $jsNumber): void
    {
        $this->jsNumber = Validator::optionalText($jsNumber, 'jsNumber', 1, 30, 'J+S-Nummer: maximal 30 Zeichen');
    }

    /**
     * Returns the licence number of the association.
     *
     * @return string|null The licence number, or null when none is known.
     */
    public function getLicenseNumber(): ?string
    {
        return $this->licenseNumber;
    }

    /**
     * Sets the licence number of the association. It is optional.
     *
     * @param string|null $licenseNumber The licence number.
     *
     * @throws ValidationException When the number is longer than 30 characters.
     */
    public function setLicenseNumber(?string $licenseNumber): void
    {
        $this->licenseNumber = Validator::optionalText($licenseNumber, 'licenseNumber', 1, 30, 'Lizenznummer: maximal 30 Zeichen');
    }

    /**
     * Tells whether photos of this team member may be published.
     *
     * @return bool True when consent was given.
     */
    public function hasPhotoConsent(): bool
    {
        return $this->photoConsent;
    }

    /**
     * Sets the photo consent. It may only be given for minors, so the birth
     * date has to be set first.
     *
     * @param bool $photoConsent True when consent was given.
     *
     * @throws ValidationException When consent is given for a team member of full age.
     */
    public function setPhotoConsent(bool $photoConsent): void
    {
        if ($photoConsent && !$this->isMinor()) {
            throw new ValidationException(
                'photoConsent',
                'Die Einwilligung Foto wird nur bei minderjährigen Teammitgliedern erfasst'
            );
        }
        $this->photoConsent = $photoConsent;
    }

    /**
     * Returns the licence of the player.
     *
     * @return License|null The licence, or null when it is not stated.
     */
    public function getLicense(): ?License
    {
        return $this->license;
    }

    /**
     * Sets the licence of the player.
     *
     * @param License|string|null $license The licence, its value or null for «nicht angegeben».
     *
     * @throws ValidationException When the value is unknown.
     */
    public function setLicense(License|string|null $license): void
    {
        if ($license instanceof License || $license === null) {
            $this->license = $license;

            return;
        }
        $license = trim($license);
        $this->license = $license === '' ? null : License::tryFrom($license);
        if ($license !== '' && $this->license === null) {
            throw new ValidationException('licenseType', 'Bitte eine gültige Lizenz wählen');
        }
    }

    /**
     * Restores who stated the licence, when, and who marked the application as done (from the database).
     *
     * @param string|null $statedBy  Id of the person who stated it.
     * @param string|null $statedAt  Moment it was stated.
     * @param string|null $appliedAt Moment the application was marked as done.
     * @param string|null $appliedBy Id of the person who marked it.
     */
    public function restoreLicenseHistory(?string $statedBy, ?string $statedAt, ?string $appliedAt, ?string $appliedBy): void
    {
        $this->licenseStatedBy  = $statedBy;
        $this->licenseStatedAt  = $statedAt;
        $this->licenseAppliedAt = $appliedAt;
        $this->licenseAppliedBy = $appliedBy;
    }

    /**
     * Records who stated the licence just now.
     *
     * @param string $personId Id of the person who captured this player.
     */
    public function stateLicenseBy(string $personId): void
    {
        $this->licenseStatedBy = $personId;
        $this->licenseStatedAt = date('Y-m-d H:i:s');
    }

    /**
     * Marks the application at the association as done.
     *
     * @param string $personId Id of the person who does so.
     */
    public function markLicenseApplied(string $personId): void
    {
        $this->licenseAppliedAt = date('Y-m-d H:i:s');
        $this->licenseAppliedBy = $personId;
    }

    /**
     * Forgets that an application was marked as done, because a new one is needed.
     */
    public function reopenLicenseApplication(): void
    {
        $this->licenseAppliedAt = null;
        $this->licenseAppliedBy = null;
    }

    /**
     * Copies the history of the licence (who, when, application done) from the stored player.
     *
     * @param self $other The stored player.
     */
    public function takeLicenseHistoryFrom(self $other): void
    {
        $this->restoreLicenseHistory(
            $other->licenseStatedBy,
            $other->licenseStatedAt,
            $other->licenseAppliedAt,
            $other->licenseAppliedBy
        );
    }

    /**
     * Returns the history of the licence.
     *
     * @return array{statedBy: string|null, statedAt: string|null, appliedAt: string|null, appliedBy: string|null}
     */
    public function getLicenseHistory(): array
    {
        return [
            'statedBy'  => $this->licenseStatedBy,
            'statedAt'  => $this->licenseStatedAt,
            'appliedAt' => $this->licenseAppliedAt,
            'appliedBy' => $this->licenseAppliedBy,
        ];
    }

    /**
     * Tells whether the office still has to apply for the licence.
     *
     * @return bool True for a licence that needs an application which is not marked as done.
     */
    public function isLicenseOpen(): bool
    {
        return $this->license?->needsApplication() === true && $this->licenseAppliedAt === null;
    }

    /**
     * Returns the persons holding custody.
     *
     * @return array<string, NaturalPerson> The guardians, keyed by their id.
     */
    public function getGuardians(): array
    {
        return $this->guardians;
    }

    /**
     * Replaces the persons holding custody.
     *
     * @param array<string, NaturalPerson> $guardians The guardians.
     *
     * @throws ValidationException When a guardian is not allowed.
     */
    public function setGuardians(array $guardians): void
    {
        $this->guardians = [];
        foreach ($guardians as $guardian) {
            $this->addGuardian($guardian);
        }
    }

    /**
     * Links a person holding custody. Guardians are only recorded for minor
     * team members and never point to the team member itself.
     *
     * @param NaturalPerson $guardian The guardian.
     *
     * @throws ValidationException When the team member is of full age, the guardian has no id or is the member itself.
     */
    public function addGuardian(NaturalPerson $guardian): void
    {
        if (!$this->isMinor()) {
            throw new ValidationException(
                'guardians',
                'Erziehungsberechtigte können nur bei minderjährigen Teammitgliedern erfasst werden'
            );
        }
        $guardianId = $guardian->getId();
        if ($guardianId === null) {
            throw new ValidationException('guardians', 'Erziehungsberechtigte müssen bereits erfasst sein');
        }
        if ($guardianId === $this->getId()) {
            throw new ValidationException('guardians', 'Eine Person kann nicht ihr eigener Erziehungsberechtigter sein');
        }
        $this->guardians[$guardianId] = $guardian;
    }

    /**
     * Marks a guardian that was linked by somebody who may not confirm it. Takes effect for new links only,
     * when the person is stored.
     *
     * @param string $guardianId Id of the guardian.
     */
    public function markGuardianUnconfirmed(string $guardianId): void
    {
        $this->unconfirmedGuardians[strtolower($guardianId)] = true;
    }

    /**
     * @return array<int, string> Ids marked with {@see self::markGuardianUnconfirmed()}.
     */
    public function getUnconfirmedGuardianMarks(): array
    {
        return array_keys($this->unconfirmedGuardians);
    }

    /**
     * Removes the link to a person holding custody.
     *
     * @param string $guardianId Id of the guardian.
     */
    public function removeGuardian(string $guardianId): void
    {
        unset($this->guardians[$guardianId]);
    }

    /**
     * {@inheritDoc}
     */
    public function fillFromArray(array $data): void
    {
        // The birth date is set by the parent first: photo consent and
        // guardians depend on whether the team member is a minor.
        parent::fillFromArray($data);
        $this->setAhvNumber(self::readString($data, 'ahvNumber'));
        $this->setSex(self::readString($data, 'sex'));
        $this->setNationality(self::readString($data, 'nationality'));
        $this->setMotherTongue(self::readString($data, 'motherTongue'));
        $this->setJsNumber(self::readString($data, 'jsNumber'));
        if (array_key_exists('licenseNumber', $data)) {
            $this->setLicenseNumber(self::readString($data, 'licenseNumber'));
        }
        $this->setPhotoConsent(self::readBool($data, 'photoConsent'));
        if (array_key_exists('licenseType', $data)) {
            $this->setLicense(is_string($data['licenseType']) ? $data['licenseType'] : null);
        }
    }

    /**
     * {@inheritDoc}
     */
    public function validate(): array
    {
        $errors = parent::validate();

        if ($this->getBirthDate() === null) {
            $errors[] = ['field' => 'birthDate', 'message' => 'Geburtsdatum ist für Teammitglieder erforderlich'];
        }
        if (!$this->isMinor() && $this->getGuardians() !== []) {
            $errors[] = [
                'field'   => 'guardians',
                'message' => 'Erziehungsberechtigte können nur bei minderjährigen Teammitgliedern erfasst werden',
            ];
        }
        if (!$this->isMinor() && $this->hasPhotoConsent()) {
            $errors[] = [
                'field'   => 'photoConsent',
                'message' => 'Die Einwilligung Foto wird nur bei minderjährigen Teammitgliedern erfasst',
            ];
        }

        return $errors;
    }

    /**
     * {@inheritDoc}
     */
    public function toArray(): array
    {
        $guardians = [];
        foreach ($this->getGuardians() as $guardian) {
            $guardians[] = [
                'id'          => $guardian->getId(),
                'displayName' => $guardian->getDisplayName(),
                'email'       => $guardian->getEmail(),
            ];
        }

        return array_merge(parent::toArray(), [
            'teamMember'   => true,
            'ahvNumber'    => $this->getAhvNumber(),
            'sex'          => $this->getSex(),
            'nationality'  => $this->getNationality(),
            'motherTongue' => $this->getMotherTongue(),
            'jsNumber'     => $this->getJsNumber(),
            'licenseNumber' => $this->getLicenseNumber(),
            'photoConsent' => $this->hasPhotoConsent(),
            'licenseType'       => $this->license?->value,
            'licenseTypeLabel'  => $this->license?->label() ?? 'nicht angegeben',
            'licenseAppliedAt' => $this->licenseAppliedAt,
            'guardians'    => $guardians,
        ]);
    }
}
