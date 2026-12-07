<?php

namespace App\Enums;

enum RefundStatus: string
{
    /** Asked at the gateway; it is not certain whether it was done. */
    case Pending = 'pending';
    case Completed = 'completed';
    case Failed = 'failed';
}
