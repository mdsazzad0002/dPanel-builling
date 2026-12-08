<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Something on a dPanel server that the staff decided to keep without selling it.
 *
 * @property int $id
 * @property int $server_id
 * @property string $kind account, website or package
 * @property string $ref
 */
#[Fillable(['kind', 'ref'])]
class ServerKeptItem extends Model {}
