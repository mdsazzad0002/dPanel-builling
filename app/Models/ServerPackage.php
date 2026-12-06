<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A package as it was on the dPanel server at the last sync. A bandwidth of 0
 * is unlimited there; 0 websites or databases means none.
 *
 * @property int $id
 * @property int $server_id
 * @property string $slug
 * @property string $name
 * @property int $storage_mb
 * @property int $websites
 * @property int $databases
 * @property int $mailboxes
 * @property int $bandwidth_gb
 */
#[Fillable(['slug', 'name', 'storage_mb', 'websites', 'databases', 'mailboxes', 'bandwidth_gb'])]
class ServerPackage extends Model {}
