<?php

namespace App\Domain\Incidents\Models;

use App\Domain\Hotel\Models\Branch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ComplaintBook extends Model
{
    protected $table = 'complaints_book';

    protected $fillable = [
        'tracking_code', 'branch_id', 'reservation_id', 'consumer_name', 'consumer_document',
        'consumer_email', 'consumer_phone', 'record_type', 'detail', 'consumer_request',
        'hotel_response', 'status', 'answered_at'
    ];

    protected $casts = ['answered_at' => 'datetime'];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}