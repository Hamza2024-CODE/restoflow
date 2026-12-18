<?php

namespace App\Support;

use App\Models\Restaurant;
use App\Models\RestaurantMembership;

class TenantContext
{
    private ?Restaurant $restaurant = null;

    private ?RestaurantMembership $membership = null;

    private bool $strict = false;

    public function set(Restaurant $restaurant, ?RestaurantMembership $membership = null, bool $strict = true): void
    {
        $this->restaurant = $restaurant;
        $this->membership = $membership;
        $this->strict = $strict;
    }

    public function clear(): void
    {
        $this->restaurant = null;
        $this->membership = null;
        $this->strict = false;
    }

    public function restaurant(): ?Restaurant
    {
        return $this->restaurant;
    }

    public function restaurantId(): ?int
    {
        return $this->restaurant?->id;
    }

    public function membership(): ?RestaurantMembership
    {
        return $this->membership;
    }

    public function hasRestaurant(): bool
    {
        return $this->restaurant !== null;
    }

    public function isStrict(): bool
    {
        return $this->strict;
    }
}
