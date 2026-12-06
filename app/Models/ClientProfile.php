<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Billing details of a customer.
 *
 * @property int $id
 * @property int $user_id
 * @property string|null $company
 * @property string $phone
 * @property string $address
 * @property string $city
 * @property string|null $state
 * @property string|null $postcode
 * @property string $country ISO 3166-1 alpha-2
 * @property string|null $tax_number
 */
#[Fillable(['company', 'phone', 'address', 'city', 'state', 'postcode', 'country', 'tax_number'])]
class ClientProfile extends Model
{
    public const FIELDS = ['company', 'phone', 'address', 'city', 'state', 'postcode', 'country', 'tax_number'];
}
