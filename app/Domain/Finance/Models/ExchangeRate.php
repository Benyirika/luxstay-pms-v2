<?php

namespace App\Domain\Finance\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class ExchangeRate extends Model
{
    use LogsActivity;

    protected $fillable = [
        'currency', 'buy_rate', 'sell_rate', 'source',
        'sunat_buy_ref', 'sunat_sell_ref', 'justification',
        'status', 'effective_date', 'updated_by'
    ];

    protected $casts = [
        'buy_rate'       => 'decimal:4',
        'sell_rate'      => 'decimal:4',
        'sunat_buy_ref'  => 'decimal:4',
        'sunat_sell_ref' => 'decimal:4',
        'effective_date' => 'date',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['currency', 'buy_rate', 'sell_rate', 'status', 'justification'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}