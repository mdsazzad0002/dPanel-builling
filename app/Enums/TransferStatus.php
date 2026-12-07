<?php

namespace App\Enums;

enum TransferStatus: string
{
    /** The websites are being copied. */
    case Running = 'running';
    /** It stopped; the staff can try again or cancel. */
    case Failed = 'failed';
    /** Copied; the service still uses the old server until the staff confirm. */
    case Review = 'review';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    /** @return list<self> the service is still between two servers */
    public static function open(): array
    {
        return [self::Running, self::Failed, self::Review];
    }
}
