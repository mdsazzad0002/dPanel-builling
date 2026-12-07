<?php

namespace App\Enums;

enum RefundTo: string
{
    /** Their balance with us, for a next invoice. */
    case Credit = 'credit';
    /** The gateway sends it back the way it came. */
    case Gateway = 'gateway';
    /** The staff sent it themselves; here it is only written down. */
    case Outside = 'outside';
}
