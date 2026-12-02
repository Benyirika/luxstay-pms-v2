<?php

namespace App\Domain\Incidents\Models;

use App\Domain\Hotel\Models\Room;
use App\Domain\Reservations\Models\Reservation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RoomChangeLog extends Model
{
    protected $fillable = ['reservation_id', 'from_room_id', 'to_room_id', 'reason', 'changed_by'];

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function fromRoom(): BelongsTo
    {
        return $this->belongsTo(Room::class, 'from_room_id');
    }

    public function toRoom(): BelongsTo
    {
        return $this->belongsTo(Room::class, 'to_room_id');
    }
}