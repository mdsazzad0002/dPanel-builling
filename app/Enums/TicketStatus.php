<?php

namespace App\Enums;

enum TicketStatus: string
{
    /** Waits for the staff. */
    case Open = 'open';
    /** Waits for the customer. */
    case Answered = 'answered';
    case Closed = 'closed';
}
