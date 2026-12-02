<?php

namespace App\Domain\Hotel\Models;

use Illuminate\Database\Eloquent\Model;

class ExtraService extends Model
{
    protected $fillable = ['name', 'category', 'price_pen', 'limit_type', 'max_quantity', 'is_active'];

    protected $casts = [
        'price_pen'    => 'decimal:2',
        'max_quantity' => 'integer',
        'is_active'    => 'boolean',
    ];

    public function maxAllowedFor(int $nights = 1, int $guests = 1): int
    {
        $nights = max(1, $nights);
        $guests = max(1, $guests);
        $base = max(1, (int) ($this->max_quantity ?: 1));

        return match ($this->limit_type) {
            'per_night'       => $base * $nights,
            'per_guest_night' => $base * $nights * $guests,
            default           => $base,
        };
    }

    public function limitDescription(): string
    {
        $base = max(1, (int) ($this->max_quantity ?: 1));

        return match ($this->limit_type) {
            'per_night'       => "Máx. {$base} por noche de estadía",
            'per_guest_night' => "Máx. {$base} por huésped/noche",
            default           => "Máx. {$base} por reserva",
        };
    }
}