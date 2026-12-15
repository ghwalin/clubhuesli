<?php

declare(strict_types=1);

namespace Clubhuesli\Model;

/**
 * Kind of an event: training or match of a team, or an event of any group.
 */
enum EventKind: string
{
    case TRAINING = 'training';
    case MATCH    = 'match';
    /** An event of any group (e.g. general assembly), created by admin or Geschäftsstelle. */
    case ANLASS   = 'anlass';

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
            self::ANLASS   => 'Anlass',
        };
    }
}
