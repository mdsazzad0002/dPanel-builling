<?php

namespace App\Enums;

enum ServerType: string
{
    /** Shared hosting accounts on dPanel. */
    case Dpanel = 'dpanel';

    /** Virtual servers on a Proxmox VE node. */
    case Proxmox = 'proxmox';

    public function label(): string
    {
        return match ($this) {
            self::Dpanel => 'dPanel',
            self::Proxmox => 'Proxmox VE',
        };
    }
}
