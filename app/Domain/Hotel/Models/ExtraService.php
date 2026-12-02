<?php

namespace App\Domain\Hotel\Models;

use Illuminate\Database\Eloquent\Model;

class ExtraService extends Model
{
    protected $fillable = ['name', 'category', 'price_pen', 'is_active'];

    protected $casts = [
        'price_pen' => 'decimal:2',
        'is_active' => 'boolean',
    ];
}