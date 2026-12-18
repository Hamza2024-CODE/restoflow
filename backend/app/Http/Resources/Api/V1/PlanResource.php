<?php

namespace App\Http\Resources\Api\V1;

use App\Support\CurrencyFormatter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PlanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $locale = app()->getLocale();

        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'description' => $this->description,
            'price_monthly_minor' => $this->price_monthly_minor,
            'price_yearly_minor' => $this->price_yearly_minor,
            'price_monthly_formatted' => CurrencyFormatter::formatMinor($this->price_monthly_minor, $this->currency_code, 2, $locale),
            'price_yearly_formatted' => CurrencyFormatter::formatMinor($this->price_yearly_minor, $this->currency_code, 2, $locale),
            'currency_code' => $this->currency_code,
            'trial_days' => $this->trial_days,
            'quotas' => [
                'max_menus' => $this->max_menus,
                'max_products' => $this->max_products,
                'max_staff' => $this->max_staff,
                'max_tables' => $this->max_tables,
            ],
            'features' => $this->features,
            'is_featured' => $this->is_featured,
        ];
    }
}
