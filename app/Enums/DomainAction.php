<?php

namespace App\Enums;

enum DomainAction: string
{
    case Register = 'register';
    case Transfer = 'transfer';
    case Renew = 'renew';

    public function label(): string
    {
        return match ($this) {
            self::Register => 'Registration',
            self::Transfer => 'Transfer',
            self::Renew => 'Renewal',
        };
    }
}
