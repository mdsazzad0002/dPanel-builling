<?php

namespace App\Enums;

enum Availability: string
{
    case Available = 'available';
    case Taken = 'taken';
    /** Looks free, but only the staff can find out. It can be ordered. */
    case Likely = 'likely';
    /** The registrar did not say. It cannot be ordered now. */
    case Unknown = 'unknown';

    public function canBeOrdered(): bool
    {
        return $this === self::Available || $this === self::Likely;
    }
}
