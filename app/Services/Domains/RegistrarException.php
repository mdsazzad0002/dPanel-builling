<?php

namespace App\Services\Domains;

use RuntimeException;

/** Never put credentials or an auth code in the message: the staff see it and it is logged. */
class RegistrarException extends RuntimeException
{
    /** @param bool $refused the registrar said no and did nothing; otherwise it may have worked */
    public function __construct(string $message, public readonly bool $refused = false)
    {
        parent::__construct($message);
    }
}
