<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Something the automation did for an invoice: a reminder, a suspension.
 *
 * @property int $id
 * @property int $invoice_id
 * @property string $kind
 * @property CarbonImmutable|null $created_at
 */
#[Fillable(['kind'])]
class InvoiceNotice extends Model
{
    public const UPDATED_AT = null;
}
