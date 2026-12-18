<?php

namespace App\Http\Requests\Api\V1\Auth;

use App\Enums\ClientApp;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TenantLoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:191'],
            'password' => ['required', 'string'],
            'client_app' => ['nullable', 'string', Rule::in(array_column(ClientApp::cases(), 'value'))],
            'restaurant_id' => ['nullable', 'integer', 'min:1'],
            'device_name' => ['nullable', 'string', 'max:120'],
            'app_version' => ['nullable', 'string', 'max:32'],
        ];
    }
}
