<?php

namespace App\Domain\Finance\Services;

use App\Domain\Finance\Models\ExchangeRate;
use App\Domain\Finance\Models\ReservationPayment;
use App\Domain\Reservations\Models\Reservation;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PaymentCurrencyService
{
    public function getRateForDate(string $currency, ?string $date = null): ?ExchangeRate
    {
        if ($currency === 'PEN') {
            return null;
        }

        $targetDate = $date ?? now()->toDateString();

        return ExchangeRate::where('currency', $currency)
            ->where('status', 'approved')
            ->whereDate('effective_date', '<=', $targetDate)
            ->orderByDesc('effective_date')
            ->orderByDesc('id')
            ->firstOrFail();
    }

    /**
     * Calcula la conversión favorable al hotel:
     * - Si el cliente paga en USD/EUR, el hotel COMPRA esa divisa (buy_rate, tasa baja).
     * - Si el cliente pide vuelto en USD/EUR, el hotel VENDE esa divisa (sell_rate, tasa alta).
     */
    public function calculatePaymentBreakdown(
        string $currency,
        float $amountOriginal,
        ?float $cashTendered = null,
        ?string $changeCurrency = null
    ): array {
        if ($currency === 'PEN') {
            $change = ($cashTendered !== null && $cashTendered > $amountOriginal)
                ? round($cashTendered - $amountOriginal, 2)
                : 0.00;

            return [
                'exchange_rate_used' => 1.0000,
                'amount_pen'         => round($amountOriginal, 2),
                'change_currency'    => $change > 0 ? 'PEN' : null,
                'change_amount'      => $change,
            ];
        }

        $rate = $this->getRateForDate($currency);
        $buyRate = (float) $rate->buy_rate;
        $sellRate = (float) $rate->sell_rate;

        $amountPen = round($amountOriginal * $buyRate, 2);
        $changeAmount = 0.00;
        $finalChangeCurrency = null;

        if ($cashTendered !== null && $cashTendered > $amountOriginal) {
            $surplusForeign = $cashTendered - $amountOriginal;
            $finalChangeCurrency = $changeCurrency ?? $currency;

            if ($finalChangeCurrency === $currency) {
                $changeAmount = round($surplusForeign, 2);
            } else {
                $changeAmount = round($surplusForeign * $buyRate, 2);
            }
        }

        return [
            'exchange_rate_used' => $buyRate,
            'sell_rate_ref'      => $sellRate,
            'amount_pen'         => $amountPen,
            'change_currency'    => $changeAmount > 0 ? $finalChangeCurrency : null,
            'change_amount'      => $changeAmount,
        ];
    }

    /**
     * Registra un pago a partir del monto entregado por el cliente y calcula vuelto automático si excede el saldo pendiente.
     */
    public function registerPayment(Reservation $reservation, array $data, int $userId): ReservationPayment
    {
        return DB::transaction(function () use ($reservation, $data, $userId) {
            $existingPayments = $reservation->payments()->orderBy('payer_slot')->get();

            if ($existingPayments->count() >= 3) {
                throw new InvalidArgumentException('Regla de negocio: No se aceptan más de 3 pagos diferentes por reserva.');
            }

            if ($existingPayments->isNotEmpty()) {
                $allowedMethods = $existingPayments->pluck('payment_method')->unique()->all();
                $allowedCurrencies = $existingPayments->pluck('currency')->unique()->all();

                $remainingSlots = 3 - $existingPayments->count();
                if ($remainingSlots === 1 && !in_array($data['payment_method'], $allowedMethods, true)) {
                    throw new InvalidArgumentException('Al finalizar el pago debe respetarse el método de pago elegido al inicio.');
                }
                if ($remainingSlots === 1 && !in_array($data['currency'], $allowedCurrencies, true)) {
                    throw new InvalidArgumentException('Al finalizar el pago debe respetarse la moneda elegida al inicio.');
                }
            }

            $currency = $data['currency'];
            $deliveredOriginal = round((float) $data['amount_original'], 2);
            $pendingPen = max(0.00, round((float) $reservation->grand_total_pen - (float) $reservation->paid_total_pen, 2));

            if ($pendingPen <= 0) {
                throw new InvalidArgumentException('Esta reserva ya no tiene saldo pendiente por cobrar.');
            }

            $rateUsed = 1.0000;
            if ($currency !== 'PEN') {
                $rate = $this->getRateForDate($currency);
                $rateUsed = (float) $rate->buy_rate;
            }

            $deliveredPen = round($deliveredOriginal * $rateUsed, 2);

            // Determinar si hay vuelto (cuando el cliente entrega más dinero que el saldo pendiente)
            $surplusPen = max(0.00, round($deliveredPen - $pendingPen, 2));
            $appliedPen = $surplusPen > 0 ? $pendingPen : $deliveredPen;
            $appliedOriginal = $currency === 'PEN'
                ? $appliedPen
                : round($appliedPen / $rateUsed, 2);

            $changeCurrency = null;
            $changeAmount = 0.00;

            if ($surplusPen > 0) {
                $targetChangeCurr = $data['change_currency'] ?? 'PEN';
                $changeCurrency = $targetChangeCurr;

                if ($targetChangeCurr === 'PEN') {
                    $changeAmount = $surplusPen;
                } else {
                    // Si pide vuelto en moneda extranjera, el hotel vende divisa al sell_rate
                    $sellRateObj = $this->getRateForDate($targetChangeCurr);
                    $sellRate = (float) $sellRateObj->sell_rate;
                    $changeAmount = round($surplusPen / $sellRate, 2);
                }
            }

            $nextSlot = $existingPayments->count() + 1;
            $newPaidTotal = round((float) $reservation->paid_total_pen + $appliedPen, 2);

            $payment = ReservationPayment::create([
                'reservation_id'     => $reservation->id,
                'payer_slot'         => $nextSlot,
                'payer_name'         => !empty($data['payer_name']) ? $data['payer_name'] : $reservation->primaryGuest->full_name,
                'payment_method'     => $data['payment_method'],
                'currency'           => $currency,
                'amount_original'    => $appliedOriginal,
                'cash_tendered'      => $deliveredOriginal,
                'change_currency'    => $changeCurrency,
                'change_amount'      => $changeAmount,
                'exchange_rate_used' => $rateUsed,
                'amount_pen'         => $appliedPen,
                'is_advance'         => $newPaidTotal < (float) $reservation->grand_total_pen,
                'reference_code'     => $data['reference_code'] ?? null,
                'received_by'        => $userId,
            ]);

            $reservation->update(['paid_total_pen' => $newPaidTotal]);

            return $payment;
        });
    }
}