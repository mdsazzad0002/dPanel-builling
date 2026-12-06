<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * An email that the staff changed. Without a row, the text from the code is used.
 *
 * @property string $key
 * @property string $subject
 * @property string $body
 */
#[Fillable(['key', 'subject', 'body'])]
class EmailTemplate extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';
}
