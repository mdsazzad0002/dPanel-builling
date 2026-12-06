<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An address of a Proxmox server's pool. A virtual server gets one when it is
 * made and gives it back when it is deleted.
 *
 * @property int $id
 * @property int $server_id
 * @property string $address
 * @property int $prefix such as 24
 * @property string $gateway
 * @property int|null $service_id
 * @property-read Service|null $service
 */
#[Fillable(['address', 'prefix', 'gateway'])]
class IpAddress extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['prefix' => 'integer'];
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** How cloud-init wants it: ip=203.0.113.10/24,gw=203.0.113.1 */
    public function cloudInit(): string
    {
        return "ip={$this->address}/{$this->prefix},gw={$this->gateway}";
    }
}
