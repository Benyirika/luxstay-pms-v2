<?php

namespace App\Domain\Incidents\Models;

use Illuminate\Database\Eloquent\Model;

class DamageCatalog extends Model
{
    protected $fillable = ['item_name', 'suggested_penalty_pen', 'allow_custom_amount'];

    protected $casts = [
        'suggested_penalty_pen' => 'decimal:2',
        'allow_custom_amount' => 'boolean',
    ];
}