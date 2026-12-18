<?php

namespace App\Models\Concerns;

use App\Models\Restaurant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Scope;

class TenantIsolationScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(TenantContext::class);

        if ($context->hasRestaurant()) {
            $builder->where($model->qualifyColumn('restaurant_id'), $context->restaurantId());
        }
    }
}

trait BelongsToRestaurant
{
    public static function bootBelongsToRestaurant(): void
    {
        static::addGlobalScope(new TenantIsolationScope);

        static::creating(function (Model $model): void {
            $context = app(TenantContext::class);

            if (empty($model->restaurant_id) && $context->hasRestaurant()) {
                $model->restaurant_id = $context->restaurantId();
            }
        });
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }
}
