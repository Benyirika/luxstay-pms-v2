<?php

namespace App\Domain\Incidents\Models;

use App\Domain\Hotel\Models\Room;
use App\Domain\Reservations\Models\Reservation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class RoomDamage extends Model
{
    use LogsActivity;

    protected $fillable = [
        'reservation_id', 'room_id', 'damage_catalog_id', 'description', 'staff_note',
        'penalty_amount_pen', 'evidence_private_path', 'resolution_status',
        'signed_act_private_path', 'resolved_at', 'reported_by'
    ];

    protected $casts = [
        'penalty_amount_pen' => 'decimal:2',
        'resolved_at' => 'datetime',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['resolution_status', 'penalty_amount_pen'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }
}