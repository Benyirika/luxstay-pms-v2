<?php

namespace App\Domain\Hotel\Models;

use App\Domain\Reservations\Models\Reservation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RoomType extends Model
{
    protected $fillable = [
        'name', 'slug', 'description', 'max_adults', 'max_children', 'base_price_pen', 'image_path'
    ];

    protected $casts = [
        'max_adults' => 'integer',
        'max_children' => 'integer',
        'base_price_pen' => 'decimal:2',
    ];

    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class);
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }
}