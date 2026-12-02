<?php

namespace App\Domain\Finance\Models;

use App\Domain\Reservations\Models\Reservation;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class ReservationPayment extends Model
{
    use LogsActivity;

    protected $fillable = [
        'reservation_id', 'payer_slot', 'payer_name', 'payment_method', 'currency',
        'amount_original', 'cash_tendered', 'change_currency', 'change_amount',
        'exchange_rate_used', 'amount_pen', 'is_advance', 'reference_code', 'received_by'
    ];

    protected $casts = [
        'amount_original' => 'decimal:2',
        'cash_tendered' => 'decimal:2',
        'change_amount' => 'decimal:2',
        'exchange_rate_used' => 'decimal:4',
        'amount_pen' => 'decimal:2',
        'is_advance' => 'boolean',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['payment_method', 'currency', 'amount_original', 'amount_pen'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}