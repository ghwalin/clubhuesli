<?php

declare(strict_types=1);

namespace Clubhuesli\Model;

/**
 * Reason of a cancellation. Sensitive (illness, injury): only the coaches of the team see it.
 */
enum AbsenceReason: string
{
    case SICK    = 'sick';
    case INJURED = 'injured';
    case WORK    = 'school_work';
    case HOLIDAY = 'vacation';
    case OTHER   = 'other';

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
