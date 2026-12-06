<?php

namespace App\Services\Provisioning;

use RuntimeException;

/**
 * The system a service runs on (dPanel, Proxmox) could not be reached, or
 * refused a request. Nothing was changed here, so doing it again is safe.
 */
class ProvisioningException extends RuntimeException
{
    /**
     * @param  int|null  $status  the HTTP status, or null when the server did not answer
     * @param  bool  $fromPanel  the panel itself answered, not a proxy in front of it
     */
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
