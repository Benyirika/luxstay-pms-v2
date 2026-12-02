<?php

namespace App\Domain\Hotel\Models;

use App\Domain\Reservations\Models\Reservation;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Branch extends Model
{
    protected $fillable = ['code', 'name', 'city', 'address', 'phone', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }
    public function complaints(): HasMany
    {
        return $this->hasMany(\App\Domain\Incidents\Models\ComplaintBook::class);
    }
}