<?php

declare(strict_types=1);

namespace Clubhuesli\Model;

/**
 * User roles of the accounts.
 *
 * A person without a role still has the basic access once it has a password or a
 * Microsoft link: it edits its own personal data and reads its group memberships.
 * The remaining roles of the permission concept (communication, member) arrive
 * with the stories that need them.
 */
enum Role: string
{
    case ADMIN  = 'admin';
    case OFFICE = 'office';
    case COACH  = 'coach';

    /**
     * Returns the German label shown in the user interface.
     *
     * @return string The label.
     */
    public function label(): string
    {
        return match ($this) {
            self::ADMIN  => 'Admin',
            self::OFFICE => 'Geschäftsstelle',
            self::COACH  => 'Coach',
        };
    }

    /**
     * Tells whether this role may read and write person master data.
     * A coach does not: it only captures persons (see {@see self::mayCapturePersons()}).
     *
     * @return bool True when the role manages persons.
     */
    public function mayManagePersons(): bool
    {
        return $this !== self::COACH;
    }

    /**
     * Tells whether this role may capture new persons and hand out their
     * invitation link. A coach may do so for the persons it captured itself.
     *
     * @return bool True when the role may capture persons.
     */
    public function mayCapturePersons(): bool
    {
        return true;
    }

    /**
     * Tells whether this role may see the social security number, which is
     * particularly sensitive and never shown to coaches.
     *
     * @return bool True when the role may see the AHV number.
     */
    public function maySeeAhvNumber(): bool
    {
        return $this === self::ADMIN || $this === self::OFFICE;
    }
}
