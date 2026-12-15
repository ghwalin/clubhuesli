<?php

declare(strict_types=1);

namespace Clubhuesli\Model;

/**
 * Kind of an event of a team.
 */
enum EventKind: string
{
    case TRAINING = 'training';
    case MATCH    = 'match';

    /**
     * Returns the German label.
     *
     * @return string The label.
     */
    public function label(): string
    {
        return match ($this) {
            self::TRAINING => 'Training',
            self::MATCH    => 'Match',
        };
    }
}
