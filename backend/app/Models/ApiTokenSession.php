<?php

namespace App\Models;

use App\Enums\ClientApp;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laravel\Sanctum\PersonalAccessToken;

class ApiTokenSession extends Model
{
    protected $fillable = [
        'token_id',
        'user_id',
        'restaurant_id',
        'client_app',
        'device_name',
        'app_version',
        'ip_address',
        'mfa_verified',
        'last_active_at',
        'revoked_at',
    ];

    protected function casts(): array
    {
        return [
            'client_app' => ClientApp::class,
            'mfa_verified' => 'boolean',
            'last_active_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function token(): BelongsTo
    {
        return $this->belongsTo(PersonalAccessToken::class, 'token_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }
}
