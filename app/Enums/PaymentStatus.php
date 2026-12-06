<?php

namespace App\Enums;

enum PaymentStatus: string
{
    /** Started at a gateway; nothing is certain yet. */
    case Pending = 'pending';
    /** Staff must decide. */
    case Review = 'review';
    case Completed = 'completed';
    case Failed = 'failed';
}
