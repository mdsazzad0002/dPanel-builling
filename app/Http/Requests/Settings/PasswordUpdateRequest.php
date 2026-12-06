<?php

namespace App\Http\Requests\Settings;

use App\Concerns\ConfirmsIdentity;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class PasswordUpdateRequest extends FormRequest
{
    use ConfirmsIdentity;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...$this->identityRules($this, 'current_password'),
            'password' => $this->passwordRules(),
        ];
    }
}
