<?php

namespace App\Enums;

enum OrderItemKind: string
{
    case New = 'new';
    /** Another plan for a service that exists. */
    case Upgrade = 'upgrade';
    /** One more cycle of a service that exists. */
    case Renewal = 'renewal';
}
