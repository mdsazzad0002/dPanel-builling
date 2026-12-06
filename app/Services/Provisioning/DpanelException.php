<?php

namespace App\Services\Provisioning;

use RuntimeException;

/** dPanel could not be reached, or refused a request. */
class DpanelException extends RuntimeException
{
    /** @param int|null $status the HTTP status, or null when the server did not answer */
    public function __construct(string $message, public readonly ?int $status = null, public readonly bool $fromPanel = false)
    {
        parent::__construct($message);
    }

    /** Nothing usable answered: no connection, or a gateway error instead of the panel. */
    public function isUnreachable(): bool
    {
        return $this->status === null || ($this->status >= 500 && ! $this->fromPanel);
    }
}
