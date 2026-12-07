<?php

namespace App\Http\Requests\Settings;

use App\Concerns\BillingDetailsRules;
use Illuminate\Foundation\Http\FormRequest;

class BillingDetailsRequest extends FormRequest
{
    use BillingDetailsRules;

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        return $this->billingRules();
    }
}
