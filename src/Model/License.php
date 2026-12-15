<?php

declare(strict_types=1);

namespace Clubhuesli\Model;

/**
 * The licence a player needs from the association when captured. «Keine Lizenz» is an answer of its own;
 * a player of whom nothing is known has no value at all («nicht angegeben»).
 */
enum License: string
{
    case NEW_LICENSE = 'neue_lizenz';
    case TRANSFER    = 'transfer';
    case DOUBLE      = 'doppelte_spielberechtigung';
    case NONE        = 'keine_lizenz';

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
        };
    }

    /**
     * Tells whether the office has to apply for something at the association.
     *
     * @return bool True for everything except «Keine Lizenz».
     */
    public function needsApplication(): bool
    {
        return $this !== self::NONE;
    }
}
