<?php

namespace App\Models;

use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContactInquiry extends Model
{
    use HasUuid;

    protected $fillable = [
        'uuid',
        'name',
        'email',
        'phone',
        'restaurant_name',
        'subject',
        'message',
        'locale',
        'status',
        'admin_notes',
        'handled_by',
        'handled_at',
        'ip_address',
    ];

    protected function casts(): array
    {
        return [
            'handled_at' => 'datetime',
        ];
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
