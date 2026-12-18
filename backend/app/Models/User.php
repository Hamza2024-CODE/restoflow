<?php

namespace App\Models;

use App\Enums\AccountScope;
use App\Enums\MembershipStatus;
use App\Enums\RoleScope;
use App\Enums\UserStatus;
use App\Models\Concerns\HasUuid;
use App\Support\TenantContext;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasUuid, Notifiable, SoftDeletes;

    protected $fillable = [
        'uuid',
        'name',
        'email',
        'phone',
        'password',
        'account_scope',
        'status',
        'locale',
        'mfa_enabled',
        'mfa_secret',
        'mfa_recovery_codes',
        'mfa_confirmed_at',
        'last_login_at',
        'last_login_ip',
        'failed_login_count',
        'locked_until',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'mfa_secret',
        'mfa_recovery_codes',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'account_scope' => AccountScope::class,
            'status' => UserStatus::class,
            'mfa_enabled' => 'boolean',
            'mfa_secret' => 'encrypted',
            'mfa_recovery_codes' => 'encrypted:array',
            'mfa_confirmed_at' => 'datetime',
            'last_login_at' => 'datetime',
            'locked_until' => 'datetime',
        ];
    }

    public function platformRoles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_platform_roles')
            ->withPivot(['assigned_by'])
            ->withTimestamps();
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(RestaurantMembership::class);
    }

    public function restaurants(): BelongsToMany
    {
        return $this->belongsToMany(Restaurant::class, 'restaurant_memberships')
            ->withPivot(['role_id', 'status', 'joined_at', 'custom_permissions'])
            ->withTimestamps();
    }

    public function tokenSessions(): HasMany
    {
        return $this->hasMany(ApiTokenSession::class);
    }

    public function isPlatformDeveloper(): bool
    {
        return $this->account_scope === AccountScope::PLATFORM_DEVELOPER;
    }

    public function isActive(): bool
    {
        if ($this->status !== UserStatus::ACTIVE) {
            return false;
        }

        if ($this->locked_until !== null && $this->locked_until->isFuture()) {
            return false;
        }

        return true;
    }

    public function hasPlatformPermission(string $permission): bool
    {
        if (! $this->isPlatformDeveloper()) {
            return false;
        }

        return $this->platformRoles()
            ->where('guard_scope', RoleScope::PLATFORM->value)
            ->whereHas('permissions', fn ($q) => $q->where('name', $permission))
            ->exists();
    }

    public function platformPermissionNames(): array
    {
        if (! $this->isPlatformDeveloper()) {
            return [];
        }

        return Permission::query()
            ->where('guard_scope', RoleScope::PLATFORM->value)
            ->whereHas('roles', fn ($q) => $q->whereIn('roles.id', $this->platformRoles()->pluck('roles.id')))
            ->pluck('name')
            ->all();
    }

    public function activeMembershipFor(Restaurant|int $restaurant): ?RestaurantMembership
    {
        $restaurantId = $restaurant instanceof Restaurant ? $restaurant->id : $restaurant;

        return $this->memberships()
            ->with(['role.permissions'])
            ->where('restaurant_id', $restaurantId)
            ->where('status', MembershipStatus::ACTIVE->value)
            ->first();
    }

    public function hasRestaurantPermission(Restaurant|int $restaurant, string $permission): bool
    {
        if ($this->isPlatformDeveloper()) {
            return false; // Developers use dedicated developer portal routes, never masquerading as tenant members without membership
        }

        $restaurantId = $restaurant instanceof Restaurant ? $restaurant->id : $restaurant;
        $context = app(TenantContext::class);

        if (
            $context->hasRestaurant()
            && (int) $context->restaurantId() === (int) $restaurantId
            && $context->membership() !== null
            && (int) $context->membership()->user_id === (int) $this->id
        ) {
            return $context->membership()->hasPermission($permission);
        }

        $membership = $this->activeMembershipFor($restaurantId);
        if (! $membership) {
            return false;
        }

        return $membership->hasPermission($permission);
    }
}
