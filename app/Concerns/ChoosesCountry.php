<?php

namespace App\Concerns;

use App\Support\Countries;
use Illuminate\Http\Request;

trait ChoosesCountry
{
    /** What is chosen in the order form now, else where the customer was billed before. The tax depends on it. */
    protected function country(Request $request): ?string
    {
        $chosen = $request->query('country');

        return is_string($chosen) && in_array($chosen, Countries::codes(), true) ? $chosen : $request->user()?->profile?->country;
    }
}
