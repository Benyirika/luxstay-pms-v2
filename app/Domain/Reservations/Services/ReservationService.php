<?php

namespace App\Domain\Reservations\Services;

use App\Domain\Hotel\Models\ExtraService;
use App\Domain\Hotel\Models\Room;
use App\Domain\Hotel\Models\RoomType;
use App\Domain\Reservations\Models\Guest;
use App\Domain\Reservations\Models\Reservation;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class ReservationService
{
    public function validateCapacityAndGuests(RoomType $roomType, int $adults, int $children, array $guestDocs, Carbon $checkIn, Carbon $checkOut): void
    {
        if ($adults < 1 || $adults > $roomType->max_adults) {
            throw new InvalidArgumentException("La habitación {$roomType->name} admite máximo {$roomType->max_adults} adulto(s).");
        }

        if ($children > $roomType->max_children) {
            throw new InvalidArgumentException("Solo se permite adicionar máximo {$roomType->max_children} niño por habitación.");
        }

        // Verificar lista negra y cruce de fechas para cualquier documento
        foreach ($guestDocs as $doc) {
            $guest = Guest::where('document_type', $doc['document_type'])
                ->where('document_number', $doc['document_number'])
                ->first();

            if ($guest && $guest->is_blacklisted) {
                throw new InvalidArgumentException("Alerta de Seguridad: El huésped {$guest->full_name} ({$guest->document_number}) figura en Lista Negra: {$guest->blacklist_reason}");
            }

            if ($guest) {
                $overlapping = $guest->reservations()
                    ->whereIn('status', ['pending_confirmation', 'confirmed', 'checked_in'])
                    ->where(function ($q) use ($checkIn, $checkOut) {
                        $q->where('check_in_at', '<', $checkOut)
                          ->where('check_out_at', '>', $checkIn);
                    })
                    ->exists();

                if ($overlapping) {
                    throw new InvalidArgumentException("El documento {$doc['document_number']} ya tiene una reserva activa en ese rango de fechas.");
                }
            }
        }
    }

    public function addExtraService(Reservation $reservation, int $extraServiceId, int $quantity, string $stage, ?int $userId = null): Reservation
    {
        return DB::transaction(function () use ($reservation, $extraServiceId, $quantity, $stage, $userId) {
            $service = ExtraService::findOrFail($extraServiceId);

            $nights = max(1, (int) $reservation->check_in_at->copy()->startOfDay()->diffInDays($reservation->check_out_at->copy()->startOfDay()));
            $totalGuests = max(1, (int) $reservation->adults_count + (int) $reservation->children_count);
            $maxAllowed = $service->maxAllowedFor($nights, $totalGuests);

            $alreadyOrdered = (int) DB::table('reservation_extra_services')
                ->where('reservation_id', $reservation->id)
                ->where('extra_service_id', $service->id)
                ->sum('quantity');

            if (($alreadyOrdered + $quantity) > $maxAllowed) {
                $remaining = max(0, $maxAllowed - $alreadyOrdered);
                throw new InvalidArgumentException(
                    "Límite excedido para '{$service->name}' ({$service->limitDescription()}): esta reserva de {$nights} noche(s) permite máximo {$maxAllowed} unidad(es) en total (ya tiene {$alreadyOrdered}, solo puedes agregar {$remaining} más)."
                );
            }

            $subtotal = round((float) $service->price_pen * $quantity, 2);

            $reservation->extraServices()->attach($service->id, [
                'quantity'       => $quantity,
                'unit_price_pen' => $service->price_pen,
                'subtotal_pen'   => $subtotal,
                'added_stage'    => $stage,
                'added_by'       => $userId,
            ]);

            $this->recalculateTotals($reservation);

            return $reservation->fresh();
        });
    }

    public function recalculateTotals(Reservation $reservation): void
    {
        $extrasTotal = (float) DB::table('reservation_extra_services')
            ->where('reservation_id', $reservation->id)
            ->sum('subtotal_pen');

        $damagesTotal = (float) $reservation->damages()->sum('penalty_amount_pen');
        $hasUnresolvedDamages = $reservation->damages()->where('resolution_status', 'pending')->exists();

        $grandTotal = round((float) $reservation->room_subtotal_pen + $extrasTotal + $damagesTotal, 2);

        $reservation->update([
            'extras_total_pen'           => round($extrasTotal, 2),
            'damages_total_pen'          => round($damagesTotal, 2),
            'grand_total_pen'            => $grandTotal,
            'checkout_blocked_by_damage' => $hasUnresolvedDamages,
        ]);
    }

    public function checkIn(Reservation $reservation, int $roomId): Reservation
    {
        if (!in_array($reservation->status, ['pending_confirmation', 'confirmed'], true)) {
            throw new InvalidArgumentException("No es posible realizar Check-in: la reserva {$reservation->code} está en estado '{$reservation->status}'.");
        }

        return DB::transaction(function () use ($reservation, $roomId) {
            $room = Room::where('branch_id', $reservation->branch_id)
                ->where('room_type_id', $reservation->room_type_id)
                ->findOrFail($roomId);

            if ($room->status !== 'available') {
                throw new InvalidArgumentException("La habitación {$room->room_number} no está disponible (Estado: {$room->status}).");
            }

            $now = now();
            $room->update(['status' => 'occupied']);

            $reservation->update([
                'room_id'            => $room->id,
                'status'             => 'checked_in',
                'actual_check_in_at' => $now,
            ]);

            DB::table('reservation_guests')
                ->where('reservation_id', $reservation->id)
                ->whereNull('entered_at')
                ->update(['entered_at' => $now]);

            return $reservation->fresh();
        });
    }

    public function checkOut(Reservation $reservation): Reservation
    {
        if ($reservation->status !== 'checked_in') {
            throw new InvalidArgumentException("No es posible realizar Check-out: la reserva {$reservation->code} no tiene un huésped alojado (estado '{$reservation->status}').");
        }

        return DB::transaction(function () use ($reservation) {
            $this->recalculateTotals($reservation);
            $reservation->refresh();

            if ($reservation->checkout_blocked_by_damage) {
                throw new InvalidArgumentException('CHECK-OUT BLOQUEADO: Existen destrozos pendientes de pago o de firma de Acta de Cargo.');
            }

            if ($reservation->pendingBalancePen() > 0.01) {
                throw new InvalidArgumentException('CHECK-OUT BLOQUEADO: El huésped mantiene un saldo pendiente de S/ ' . number_format($reservation->pendingBalancePen(), 2));
            }

            $now = now();
            $reservation->update([
                'status'              => 'checked_out',
                'actual_check_out_at' => $now,
            ]);

            DB::table('reservation_guests')
                ->where('reservation_id', $reservation->id)
                ->whereNull('exited_at')
                ->update(['exited_at' => $now]);

            if ($reservation->room) {
                $reservation->room->update(['status' => 'dirty']);
            }

            return $reservation->fresh();
        });
    }

    public function generateUniqueCode(): string
    {
        return 'LUX-' . now()->format('Y') . '-' . strtoupper(Str::random(6));
    }
}