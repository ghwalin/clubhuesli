<?php

declare(strict_types=1);

namespace Clubhuesli\Model;

/**
 * Status of a single helper assignment (Einsatz).
 */
enum HelperAssignmentStatus: string
{
    case OPEN = 'open';
    case REGISTERED = 'signed_up';
    case DONE = 'completed';
    case NO_SHOW = 'no_show';
}
