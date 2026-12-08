<?php

namespace App\Enums;

enum InvoiceStatus: string
{
    case Unpaid = 'unpaid';
    case Paid = 'paid';
    /** All that was paid went back. */
    case Refunded = 'refunded';
    case Cancelled = 'cancelled';
}
