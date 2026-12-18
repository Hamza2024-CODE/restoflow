<?php

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use Illuminate\Database\Eloquent\Model;

class InvoiceSequence extends Model
{
    use BelongsToRestaurant;

    protected $fillable = [
        'restaurant_id',
        'document_type',
        'sequence_year',
        'prefix',
        'format_pattern',
        'next_number',
    ];
}
