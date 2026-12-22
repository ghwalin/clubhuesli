<?php

declare(strict_types=1);

namespace Clubhuesli\Model;

/**
 * Status of a helper event (Anlass): a cancelled event stays visible but its assignments are locked.
 */
enum HelperEventStatus: string
{
    case ACTIVE = 'active';
    case CANCELLED = 'cancelled';
}
