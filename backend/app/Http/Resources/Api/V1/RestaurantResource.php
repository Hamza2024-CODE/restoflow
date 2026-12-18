<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RestaurantResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'slug' => $this->slug,
            'name' => $this->name,
            'translations' => $this->translations,
            'email' => $this->email,
            'phone' => $this->phone,
            'city' => $this->city,
            'country_code' => $this->country_code,
            'currency_code' => $this->currency_code,
            'currency_minor_unit' => $this->currency_minor_unit,
            'default_locale' => $this->default_locale,
            'timezone' => $this->timezone,
            'status' => $this->status?->value,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
