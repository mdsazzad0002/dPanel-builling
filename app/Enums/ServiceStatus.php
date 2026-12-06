<?php

namespace App\Enums;

enum ServiceStatus: string
{
    /** Paid; the account is being made. */
    case Pending = 'pending';
    /** Making the account did not work; the staff must look. */
    case Failed = 'failed';
    case Active = 'active';
    case Suspended = 'suspended';
    case Terminated = 'terminated';
}
