<?php

namespace App\Domain\Incidents\Models;

use App\Domain\Hotel\Models\Branch;
use App\Domain\Hotel\Models\Room;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HousekeepingReport extends Model
{
    protected $fillable = [
        'branch_id', 'room_id', 'type', 'description', 'photo_private_path',
        'status', 'reported_by', 'resolved_by'
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }
}