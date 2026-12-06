<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A package as it was on the dPanel server at the last sync. A bandwidth of 0
 * is unlimited there; 0 websites or databases means none.
 *
 * On a Proxmox server the staff make the packages here: then `cpu_cores` and
 * `memory_mb` are set, `storage_mb` is the disk, and the hosting counts are 0.
 *
 * @property int $id
 * @property int $server_id
 * @property string $slug
 * @property string $name
 * @property int|null $cpu_cores
 * @property int|null $memory_mb
 * @property int $storage_mb
 * @property int $websites
 * @property int $databases
 * @property int $mailboxes
 * @property int $bandwidth_gb
 */
#[Fillable(['slug', 'name', 'cpu_cores', 'memory_mb', 'storage_mb', 'websites', 'databases', 'mailboxes', 'bandwidth_gb'])]
class ServerPackage extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['cpu_cores' => 'integer', 'memory_mb' => 'integer', 'storage_mb' => 'integer', 'bandwidth_gb' => 'integer'];
    }

    /** @return BelongsTo<Server, $this> */
    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }
}
