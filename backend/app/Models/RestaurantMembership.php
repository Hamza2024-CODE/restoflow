<?php

namespace App\Models;

use App\Enums\MembershipStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RestaurantMembership extends Model
{
    protected $fillable = [
        'restaurant_id',
        'user_id',
        'role_id',
        'status',
        'pin_code_hash',
        'invited_by',
        'joined_at',
        'custom_permissions',
    ];

    protected $hidden = [
        'pin_code_hash',
    ];

    protected function casts(): array
    {
        return [
            'status' => MembershipStatus::class,
            'joined_at' => 'datetime',
            'custom_permissions' => 'array',
        ];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function effectivePermissionNames(): array
    {
        $rolePermissions = $this->role?->permissions->pluck('name')->all() ?? [];
        $grants = $this->custom_permissions['grant'] ?? [];
        $revokes = $this->custom_permissions['revoke'] ?? [];

        return array_values(array_diff(array_unique(array_merge($rolePermissions, $grants)), $revokes));
    }

    public function hasPermission(string $permission): bool
    {
        if ($this->status !== MembershipStatus::ACTIVE) {
            return false;
        }

        return in_array($permission, $this->effectivePermissionNames(), true);
    }
}
