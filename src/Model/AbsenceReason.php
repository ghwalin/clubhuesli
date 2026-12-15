<?php

declare(strict_types=1);

namespace Clubhuesli\Model;

/**
 * Reason of a cancellation. Sensitive (illness, injury): only the coaches of the team see it.
 */
enum AbsenceReason: string
{
    case SICK    = 'krank';
    case INJURED = 'verletzt';
    case WORK    = 'schule_arbeit';
    case HOLIDAY = 'ferien';
    case OTHER   = 'anderes';

    /**
     * Returns the German label.
     *
     * @return string The label.
     */
    public function label(): string
    {
        return match ($this) {
            self::SICK    => 'Krank',
            self::INJURED => 'Verletzt',
            self::WORK    => 'Schule/Arbeit',
            self::HOLIDAY => 'Ferien',
            self::OTHER   => 'Anderes',
        };
    }
}
