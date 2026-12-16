<?php

declare(strict_types=1);

namespace Clubhuesli\Model;

/**
 * Status of a single helper assignment (Einsatz).
 */
enum HelperAssignmentStatus: string
{
    case OPEN = 'offen';
    case REGISTERED = 'angemeldet';
    case DONE = 'geleistet';
    case NO_SHOW = 'nicht_erschienen';
}
