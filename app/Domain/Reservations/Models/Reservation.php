<?php

namespace App\Domain\Reservations\Models;

use App\Domain\Finance\Models\ReservationPayment;
use App\Domain\Hotel\Models\Branch;
use App\Domain\Hotel\Models\ExtraService;
use App\Domain\Hotel\Models\Room;
use App\Domain\Hotel\Models\RoomType;
use App\Domain\Incidents\Models\RoomChangeLog;
use App\Domain\Incidents\Models\RoomDamage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Reservation extends Model
{
    use LogsActivity;

    protected $fillable = [
        'code', 'branch_id', 'room_type_id', 'room_id', 'primary_guest_id', 'created_by',
        'source', 'check_in_at', 'check_out_at', 'actual_check_in_at', 'actual_check_out_at',
        'adults_count', 'children_count', 'status', 'room_subtotal_pen', 'extras_total_pen',
        'damages_total_pen', 'penalty_amount_pen', 'refund_amount_pen', 'grand_total_pen',
        'paid_total_pen', 'checkout_blocked_by_damage', 'cancellation_reason', 'cancelled_at'
    ];

    protected $casts = [
        'check_in_at' => 'datetime',
        'check_out_at' => 'datetime',
        'actual_check_in_at' => 'datetime',
        'actual_check_out_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'room_subtotal_pen' => 'decimal:2',
        'extras_total_pen' => 'decimal:2',
        'damages_total_pen' => 'decimal:2',
        'penalty_amount_pen' => 'decimal:2',
        'refund_amount_pen' => 'decimal:2',
        'grand_total_pen' => 'decimal:2',
        'paid_total_pen' => 'decimal:2',
        'checkout_blocked_by_damage' => 'boolean',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['room_id', 'status', 'grand_total_pen', 'paid_total_pen', 'checkout_blocked_by_damage'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function primaryGuest(): BelongsTo
    {
        return $this->belongsTo(Guest::class, 'primary_guest_id');
    }

    public function guests(): BelongsToMany
    {
        return $this->belongsToMany(Guest::class, 'reservation_guests')
            ->withPivot(['role', 'entered_at', 'exited_at'])
            ->withTimestamps();
    }

    public function extraServices(): BelongsToMany
    {
        return $this->belongsToMany(ExtraService::class, 'reservation_extra_services')
            ->withPivot(['id', 'quantity', 'unit_price_pen', 'subtotal_pen', 'added_stage', 'added_by'])
            ->withTimestamps();
    }

    public function payments(): HasMany
    {
        return $this->hasMany(ReservationPayment::class);
    }

    public function damages(): HasMany
    {
        return $this->hasMany(RoomDamage::class);
    }

    public function roomChangeLogs(): HasMany
    {
        return $this->hasMany(RoomChangeLog::class);
    }

    public function pendingBalancePen(): float
    {
        return max(0, (float) $this->grand_total_pen - (float) $this->paid_total_pen);
    }
}