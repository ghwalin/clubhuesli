<?php

declare(strict_types=1);

namespace Clubhuesli\Model;

/**
 * User roles of the accounts.
 *
 * A person without a role still has the basic access once it has a password or a
 * Microsoft link: it edits its own personal data and reads its group memberships.
 * A player is no role (it follows from the team membership of the season), and
 * neither are parents or friends: for the helper assignments they are plain
 * users with the basic access. Only the helper coordinator is a role of its own.
 */
enum Role: string
{
    case ADMIN  = 'admin';
    case OFFICE = 'office';
    case COACH  = 'coach';
    /**
     * Has the rights of a coach for every team, without being assigned to one. She is no member of these teams:
     * she is not listed in them, answers none of their events and gets no reminders.
     */
    case SPORTS_MANAGER = 'sports_manager';
    /** Manages the helper assignments club-wide; needs no team or person. */
    case HELPER_COORDINATOR = 'helper_coordinator';
    /** Reads contact details and group memberships of all persons, changes nothing. */
    case FINANCE = 'finance';
    /** Settles the club's activities with «Jugend+Sport»; may see the AHV number, logs in like admin and office. */
    case JS_COORDINATOR = 'js_coordinator';

    /** Writes to every group and marks e-mail addresses as invalid. */
    case COMMUNICATION = 'communication';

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
            self::SPORTS_MANAGER => 'Sportchefin',
            self::HELPER_COORDINATOR => 'Helferkoordinatorin',
            self::FINANCE => 'Finanzen',
            self::JS_COORDINATOR => 'J+S Koordination',
            self::COMMUNICATION => 'Kommunikation',
        };
    }

    /**
     * Tells whether this role may read and write person master data.
     * A coach does not: it only captures persons (see {@see self::mayCapturePersons()}).
     * The helper coordinator and the J+S coordinator do neither, finance only reads (see {@see self::mayReadContacts()}).
     *
     * @return bool True when the role manages persons.
     */
    public function mayManagePersons(): bool
    {
        return $this === self::ADMIN || $this === self::OFFICE;
    }

    /**
     * Tells whether this role may capture new persons and hand out their
     * invitation link. A coach may do so for the persons it captured itself.
     *
     * @return bool True when the role may capture persons.
     */
    public function mayCapturePersons(): bool
    {
        return $this === self::ADMIN || $this === self::OFFICE || $this === self::COACH || $this === self::SPORTS_MANAGER;
    }

    /**
     * Tells whether this role may read name, postal address, e-mail address and group
     * memberships of all persons, and nothing else. Admin and office see more anyway
     * (see {@see self::mayManagePersons()}).
     *
     * @return bool True for finance.
     */
    public function mayReadContacts(): bool
    {
        return $this === self::FINANCE;
    }

    /**
     * Tells whether this role manages the helper assignments (types, events, quotas,
     * callouts, sign-ups of others) and sees the names of the helpers. Admin has the
     * rights of the helper coordinator; the office has no special rights here.
     *
     * @return bool True for the admin and the helper coordinator.
     */
    public function mayManageHelpers(): bool
    {
        return $this === self::ADMIN || $this === self::HELPER_COORDINATOR;
    }

    /**
     * Tells whether this role may see the social security number, which is
     * particularly sensitive and never shown to coaches. The J+S coordinator needs it for the
     * registration with «Jugend+Sport»; it still has no access to the person endpoints.
     *
     * @return bool True when the role may see the AHV number.
     */
    public function maySeeAhvNumber(): bool
    {
        return $this === self::ADMIN || $this === self::OFFICE || $this === self::JS_COORDINATOR;
    }
}
