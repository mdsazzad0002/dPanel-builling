<?php

namespace App\Enums;

/** Both have two decimals; amounts are stored in paisa and cents. */
enum Currency: string
{
    case BDT = 'BDT';
    case USD = 'USD';
}
