<?php

declare(strict_types=1);

namespace Clubhuesli\Model;

/**
 * The licence a player needs from the association when captured. «Keine Lizenz» is an answer of its own;
 * a player of whom nothing is known has no value at all («nicht angegeben»).
 */
enum License: string
{
    case NEW_LICENSE = 'new_license';
    case TRANSFER    = 'transfer';
    case DOUBLE      = 'double_eligibility';
    case NONE        = 'no_license';
    case ACTIVE      = 'active';

    /**
     * Returns the German label shown in the user interface and in mails.
     *
     * @return string The label.
     */
    public function label(): string
    {
        return match ($this) {
            self::NEW_LICENSE => 'Neue Lizenz',
            self::TRANSFER    => 'Transfer',
            self::DOUBLE      => 'Doppelte Spielberechtigung',
            self::NONE        => 'Keine Lizenz',
            self::ACTIVE      => 'Lizenz aktiv',
        };
    }

    /**
     * Tells whether the office has to apply for something at the association.
     *
     * @return bool True for everything except «Keine Lizenz» and «Lizenz aktiv».
     */
    public function needsApplication(): bool
    {
        return $this !== self::NONE && $this !== self::ACTIVE;
    }
}
