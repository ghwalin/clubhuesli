<?php

declare(strict_types=1);

namespace Clubhuesli\Model;

/**
 * Status of a template of the helper assignments (assignment type, event type): inactive templates are
 * not offered for new use but stay in what was built with them.
 */
enum ActivationStatus: string
{
    case ACTIVE   = 'active';
    case INACTIVE = 'inactive';

    /**
     * Returns the German label shown in the user interface.
     *
     * @return string The label.
     */
    public function label(): string
    {
        return $this->value;
    }
}
