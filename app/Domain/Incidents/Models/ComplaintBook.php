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
        'consumer_email', 'consumer_phone', 'consumer_address', 'is_minor', 'guardian_name',
        'guardian_address', 'guardian_phone', 'guardian_email', 'record_type',
        'contracted_good_type', 'contracted_good_description', 'claimed_amount_pen',
        'detail', 'consumer_request', 'hotel_response', 'status', 'response_deadline_at', 'answered_at'
    ];

    protected $casts = [
        'is_minor'             => 'boolean',
        'claimed_amount_pen'   => 'decimal:2',
        'response_deadline_at' => 'datetime',
        'answered_at'          => 'datetime',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}