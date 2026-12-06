<?php

namespace App\Enums;

enum DomainStatus: string
{
    /** Paid; the registrar or the staff still have to register it. */
    case Pending = 'pending';
    /** On its way from another registrar, which can take a week. */
    case Transferring = 'transferring';
    case Active = 'active';
    case Expired = 'expired';
    /** Not with us: moved away, given up, or never registered. */
    case Closed = 'closed';
}
