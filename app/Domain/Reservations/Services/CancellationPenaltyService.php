<?php

namespace App\Domain\Reservations\Services;

use App\Domain\Reservations\Models\Reservation;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class CancellationPenaltyService
{
    public function previewCancellation(Reservation $reservation, ?Carbon $atTime = null): array
    {
        $now = $atTime ?? now();
        $hoursUntilCheckIn = $now->diffInMinutes($reservation->check_in_at, false) / 60;

        if ($hoursUntilCheckIn >= 24) {
            $penaltyPercent = 0;
        } elseif ($hoursUntilCheckIn > 1) {
            // Incluye tramo < 24h y <= 12h hasta > 1h
            $penaltyPercent = 50;
        } else {
            // <= 1 hora o fecha ya vencida (No-Show)
            $penaltyPercent = 100;
        }

        $total = (float) $reservation->grand_total_pen;
        $paid = (float) $reservation->paid_total_pen;
        $penaltyAmount = round($total * ($penaltyPercent / 100), 2);
        $refundAmount = $paid > $penaltyAmount ? round($paid - $penaltyAmount, 2) : 0.00;
        $owedBalance = $penaltyAmount > $paid ? round($penaltyAmount - $paid, 2) : 0.00;

        return [
            'hours_until_checkin' => round($hoursUntilCheckIn, 2),
            'penalty_percent'     => $penaltyPercent,
            'penalty_amount_pen'  => $penaltyAmount,
            'refund_amount_pen'   => $refundAmount,
            'owed_balance_pen'    => $owedBalance,
        ];
    }

    public function executeCancellation(Reservation $reservation, string $reason, bool $isNoShow = false): Reservation
    {
        return DB::transaction(function () use ($reservation, $reason, $isNoShow) {
            $calc = $isNoShow
                ? $this->previewCancellation($reservation, $reservation->check_in_at)
                : $this->previewCancellation($reservation);

            $reservation->update([
                'status'              => $isNoShow ? 'no_show' : 'cancelled',
                'penalty_amount_pen'  => $calc['penalty_amount_pen'],
                'refund_amount_pen'   => $calc['refund_amount_pen'],
                'cancellation_reason' => $reason,
                'cancelled_at'        => now(),
            ]);

            if ($reservation->room && in_array($reservation->room->status, ['occupied', 'available'], true)) {
                $reservation->room->update(['status' => 'available']);
            }

            return $reservation->fresh();
        });
    }
}