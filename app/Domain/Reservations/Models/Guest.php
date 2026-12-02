<?php

namespace App\Domain\Reservations\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Guest extends Model
{
    protected $fillable = [
        'document_type', 'document_number', 'full_name', 'nationality', 'birth_date',
        'phone', 'email', 'origin_city', 'destination_city', 'vehicle_plate',
        'id_scan_private_path', 'is_blacklisted', 'blacklist_reason'
    ];

    protected $casts = [
        'birth_date' => 'date',
        'is_blacklisted' => 'boolean',
    ];

    public function reservations(): BelongsToMany
    {
        return $this->belongsToMany(Reservation::class, 'reservation_guests')
            ->withPivot(['role', 'entered_at', 'exited_at'])
            ->withTimestamps();
    }
}