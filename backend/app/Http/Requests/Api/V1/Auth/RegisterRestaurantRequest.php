<?php

namespace App\Http\Requests\Api\V1\Auth;

use App\Enums\SupportedLocale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisterRestaurantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'owner_name' => ['required', 'string', 'min:2', 'max:120'],
            'owner_email' => ['required', 'string', 'email:rfc', 'max:191', 'unique:users,email'],
            'owner_phone' => ['required', 'string', 'min:7', 'max:32'],
            'password' => ['required', 'string', 'confirmed', Password::min(10)->letters()->mixedCase()->numbers()],
            'restaurant_name' => ['required', 'string', 'min:2', 'max:160'],
            'restaurant_email' => ['nullable', 'string', 'email:rfc', 'max:191'],
            'restaurant_phone' => ['nullable', 'string', 'min:7', 'max:32'],
            'address_line' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'country_code' => ['nullable', 'string', 'size:2'],
            'currency_code' => ['nullable', 'string', 'size:3'],
            'locale' => ['nullable', 'string', Rule::in(SupportedLocale::values())],
            'plan_code' => ['nullable', 'string', 'exists:plans,code'],
            'billing_cycle' => ['nullable', 'string', Rule::in(['trial', 'monthly', 'yearly'])],
            'description' => ['nullable', 'string', 'max:500'],
        ];
    }
}
