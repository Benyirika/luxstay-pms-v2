<?php

namespace Database\Seeders;

use App\Domain\Finance\Models\ExchangeRate;
use App\Domain\Finance\Models\ReservationPayment;
use App\Domain\Hotel\Models\Branch;
use App\Domain\Hotel\Models\ExtraService;
use App\Domain\Hotel\Models\Room;
use App\Domain\Hotel\Models\RoomType;
use App\Domain\Incidents\Models\ComplaintBook;
use App\Domain\Incidents\Models\HousekeepingReport;
use App\Domain\Reservations\Models\Guest;
use App\Domain\Reservations\Models\Reservation;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        $branches = Branch::with('rooms')->where('is_active', true)->get();
        $roomTypes = RoomType::all();
        $extras = ExtraService::all();
        $admin = User::role('admin')->first() ?? User::first();
        $reception = User::role('recepcion')->first() ?? $admin;
        $hkUser = User::role('housekeeping')->first() ?? $admin;

        if ($branches->isEmpty() || $roomTypes->isEmpty()) {
            $this->command->warn('Ejecuta primero DatabaseSeeder para tener sedes y habitaciones.');
            return;
        }

        // Limpiar registros DEMO- anteriores y liberar habitaciones
        $demoResIds = Reservation::where('code', 'like', 'DEMO-%')->pluck('id');
        if ($demoResIds->isNotEmpty()) {
            $roomIds = Reservation::whereIn('id', $demoResIds)->whereNotNull('room_id')->pluck('room_id');
            Room::whereIn('id', $roomIds)->update(['status' => 'available']);
            DB::table('reservation_guests')->whereIn('reservation_id', $demoResIds)->delete();
            DB::table('reservation_extra_services')->whereIn('reservation_id', $demoResIds)->delete();
            ReservationPayment::whereIn('reservation_id', $demoResIds)->delete();
            Reservation::whereIn('id', $demoResIds)->delete();
        }

        ComplaintBook::where('tracking_code', 'like', 'LR-2026-01%')->delete();
        HousekeepingReport::where('description', 'like', '%[DEMO]%')->delete();

        $usdRate = ExchangeRate::where('currency', 'USD')->where('status', 'approved')->latest('id')->first();
        $eurRate = ExchangeRate::where('currency', 'EUR')->where('status', 'approved')->latest('id')->first();
        $usdSell = $usdRate ? (float) $usdRate->sell_rate : 3.5560;
        $eurSell = $eurRate ? (float) $eurRate->sell_rate : 3.8819;

        $guestsData = [
            ['Carlos Mendoza Quispe', 'DNI', '45891230', 'Peruana', '984112233', 'carlos.mendoza@correo.pe'],
            ['Sophie Laurent', 'PASAPORTE', 'FR8945120', 'Francesa', '+33612457890', 'sophie.laurent@travel.fr'],
            ['Liam O’Connor', 'PASAPORTE', 'IE5541298', 'Irlandesa', '+35387123456', 'liam.oconnor@dublin.ie'],
            ['Valeria Rojas Huamán', 'DNI', '71234589', 'Peruana', '951223344', 'valeria.rojas@gmail.com'],
            ['Mateusz Kowalski', 'PASAPORTE', 'PL7741256', 'Polaca', '+48501234567', 'm.kowalski@warsaw.pl'],
            ['Camila Fernández Torres', 'DNI', '47851236', 'Peruana', '987654321', 'camila.ft@outlook.com'],
            ['Hiroshi Takahashi', 'PASAPORTE', 'JP9985412', 'Japonesa', '+819012345678', 'h.takahashi@tokyo.jp'],
            ['Elena Morales Vargas', 'CE', '002458963', 'Colombiana', '944556677', 'elena.morales@bogota.co'],
            ['Lucas Rossi', 'PASAPORTE', 'IT6632145', 'Italiana', '+393401234567', 'lucas.rossi@milano.it'],
            ['Andrea Castillo Paredes', 'DNI', '43219876', 'Peruana', '963852741', 'andrea.castillo@cusco.pe'],
            ['Hannah Müller', 'PASAPORTE', 'DE4451289', 'Alemana', '+491701234567', 'hannah.mueller@berlin.de'],
            ['Diego Salazar Flores', 'DNI', '74125896', 'Peruana', '912345678', 'diego.salazar@lima.pe'],
            ['Claire Dubois', 'PASAPORTE', 'CA3321987', 'Canadiense', '+15141234567', 'claire.dubois@montreal.ca'],
            ['Jorge Luis Mamani', 'DNI', '41258963', 'Peruana', '958741236', 'jorge.mamani@puno.pe'],
            ['Isabella Costa', 'PASAPORTE', 'BR8854123', 'Brasileña', '+5511987654321', 'isabella.costa@sp.br'],
            ['Sebastián Navarro', 'DNI', '48963214', 'Peruana', '974125896', 'sebastian.navarro@gmail.com'],
            ['Emma Lindqvist', 'PASAPORTE', 'SE7412589', 'Sueca', '+46701234567', 'emma.lindqvist@stockholm.se'],
            ['Rodrigo Villalobos', 'DNI', '45632178', 'Peruana', '985214763', 'rodrigo.villalobos@peru.com'],
        ];

        $statusesPlan = [
            'checked_in', 'checked_in', 'checked_in', 'checked_in', 'checked_in', 'checked_in',
            'checked_out', 'checked_out', 'checked_out', 'checked_out', 'checked_out',
            'pending_confirmation', 'pending_confirmation', 'pending_confirmation', 'pending_confirmation',
            'confirmed', 'confirmed', 'confirmed',
        ];

        $currenciesPlan = ['PEN', 'USD', 'EUR', 'PEN', 'USD', 'PEN', 'EUR', 'USD', 'PEN', 'USD', 'PEN', 'PEN', 'USD', 'PEN', 'EUR', 'PEN', 'USD', 'PEN'];

        $createdReservations = [];

        // =====================================================================
        // 1. 18 RESERVAS (6 checked_in, 5 checked_out, 4 pending_confirmation, 3 confirmed)
        // =====================================================================
        foreach ($statusesPlan as $idx => $status) {
            $gData = $guestsData[$idx];
            $branch = $branches[$idx % $branches->count()];
            $roomType = $roomTypes[$idx % $roomTypes->count()];
            $currency = $currenciesPlan[$idx];

            $guest = Guest::firstOrCreate(
                ['document_number' => $gData[2]],
                [
                    'document_type' => $gData[1],
                    'full_name'     => $gData[0],
                    'nationality'   => $gData[3],
                    'phone'         => $gData[4],
                    'email'         => $gData[5],
                ]
            );

            $nights = ($idx % 3) + 1;
            $adults = min($roomType->max_adults, ($idx % 2) + 1);
            $children = ($idx % 4 === 0) ? 1 : 0;

            if ($status === 'checked_out') {
                $checkIn = now()->subDays(4 + ($idx % 5))->setTime(14, 0);
                $checkOut = (clone $checkIn)->addDays($nights)->setTime(11, 0);
            } elseif ($status === 'checked_in') {
                $checkIn = now()->subDay()->setTime(14, 0);
                $checkOut = now()->addDays($nights)->setTime(11, 0);
            } else {
                $checkIn = now()->addDays(2 + ($idx % 6))->setTime(14, 0);
                $checkOut = (clone $checkIn)->addDays($nights)->setTime(11, 0);
            }

            $room = Room::where('branch_id', $branch->id)
                ->where('room_type_id', $roomType->id)
                ->where('status', 'available')
                ->first()
                ?? Room::where('branch_id', $branch->id)->where('status', 'available')->first();

            $roomSubtotal = round((float) $roomType->base_price_pen * $nights, 2);
            $extraItem = $extras->isNotEmpty() ? $extras[$idx % $extras->count()] : null;
            $extrasTotal = $extraItem ? round((float) $extraItem->price_pen, 2) : 0.00;
            $grandTotal = round($roomSubtotal + $extrasTotal, 2);

            $paidTotal = in_array($status, ['checked_in', 'checked_out'])
                ? $grandTotal
                : ($status === 'confirmed' ? round($grandTotal * 0.5, 2) : 0.00);

            $reservation = Reservation::create([
                'code'                       => 'DEMO-' . str_pad((string) ($idx + 1), 3, '0', STR_PAD_LEFT) . '-' . strtoupper(Str::random(4)),
                'branch_id'                  => $branch->id,
                'room_type_id'               => $roomType->id,
                'room_id'                    => ($status === 'pending_confirmation') ? null : $room?->id,
                'primary_guest_id'           => $guest->id,
                'created_by'                 => $reception?->id,
                'source'                     => ($status === 'pending_confirmation') ? 'web' : 'reception',
                'check_in_at'                => $checkIn,
                'check_out_at'               => $checkOut,
                'actual_check_in_at'         => in_array($status, ['checked_in', 'checked_out']) ? $checkIn : null,
                'actual_check_out_at'        => $status === 'checked_out' ? $checkOut : null,
                'adults_count'               => $adults,
                'children_count'             => $children,
                'status'                     => $status,
                'room_subtotal_pen'          => $roomSubtotal,
                'extras_total_pen'           => $extrasTotal,
                'damages_total_pen'          => 0.00,
                'penalty_amount_pen'         => 0.00,
                'refund_amount_pen'          => 0.00,
                'grand_total_pen'            => $grandTotal,
                'paid_total_pen'             => $paidTotal,
                'checkout_blocked_by_damage' => false,
            ]);

            $createdReservations[] = $reservation;

            DB::table('reservation_guests')->insert([
                'reservation_id' => $reservation->id,
                'guest_id'       => $guest->id,
                'role'           => 'primary',
                'entered_at'     => in_array($status, ['checked_in', 'checked_out']) ? $checkIn : null,
                'exited_at'      => $status === 'checked_out' ? $checkOut : null,
                'created_at'     => now(),
                'updated_at'     => now(),
            ]);

            if ($extraItem) {
                DB::table('reservation_extra_services')->insert([
                    'reservation_id'   => $reservation->id,
                    'extra_service_id' => $extraItem->id,
                    'quantity'         => 1,
                    'unit_price_pen'   => $extraItem->price_pen,
                    'subtotal_pen'     => $extraItem->price_pen,
                    'added_stage'      => 'booking',
                    'added_by'         => $reception?->id,
                    'created_at'       => now(),
                    'updated_at'       => now(),
                ]);
            }

            if ($status === 'checked_in' && $room) {
                $room->update(['status' => 'occupied']);
            }

            if ($paidTotal > 0) {
                $rateApplied = match ($currency) {
                    'USD'   => $usdSell,
                    'EUR'   => $eurSell,
                    default => 1.0000,
                };
                $amountOriginal = round($paidTotal / $rateApplied, 2);

                ReservationPayment::create([
                    'reservation_id'     => $reservation->id,
                    'payer_slot'         => 1,
                    'payer_name'         => $guest->full_name,
                    'payment_method'     => $idx % 2 === 0 ? 'card' : 'cash',
                    'currency'           => $currency,
                    'amount_original'    => $amountOriginal,
                    'cash_tendered'      => $idx % 2 === 0 ? null : $amountOriginal,
                    'change_currency'    => null,
                    'change_amount'      => 0.00,
                    'exchange_rate_used' => $rateApplied,
                    'amount_pen'         => $paidTotal,
                    'is_advance'         => $status === 'confirmed',
                    'reference_code'     => 'OP-' . rand(100000, 999999),
                    'received_by'        => $reception?->id,
                ]);
            }
        }

        // =====================================================================
        // 2. 6 REGISTROS EN EL LIBRO DE RECLAMACIONES (status: pending | answered)
        // =====================================================================
        $complaintsSample = [
            ['reclamo', 'Sophie Laurent', 'FR8945120', 'sophie.laurent@travel.fr', '+33612457890', 'El agua caliente tardó 15 minutos en salir durante la mañana en la habitación.', 'Solicito revisión técnica inmediata y cortesía de desayuno.', 'pending', null],
            ['queja', 'Carlos Mendoza Quispe', '45891230', 'carlos.mendoza@correo.pe', '984112233', 'Demora de 20 minutos en el traslado contratado desde la estación de Ollantaytambo.', 'Mayor puntualidad del transporte tercerizado.', 'answered', 'Pedimos disculpas por la demora ocasionada por tráfico ferroviario. Se reembolsó el 100% del traslado.'],
            ['reclamo', 'Hannah Müller', 'DE4451289', 'hannah.mueller@berlin.de', '+491701234567', 'Cargo duplicado por servicio de minibar al momento del pre-check-out.', 'Anulación inmediata del cobro duplicado.', 'answered', 'Verificado en caja: se extornó el cargo duplicado y se envió el comprobante rectificado a su correo.'],
            ['queja', 'Valeria Rojas Huamán', '71234589', 'valeria.rojas@gmail.com', '951223344', 'Ruido proveniente del pasillo en horas de descanso nocturno.', 'Reforzar control de silencio después de las 10:00 PM.', 'pending', null],
            ['reclamo', 'Hiroshi Takahashi', 'JP9985412', 'h.takahashi@tokyo.jp', '+819012345678', 'Señal Wi-Fi intermitente en el tercer piso del ala colonial.', 'Estabilizar conectividad para videollamadas.', 'pending', null],
            ['consulta', 'Andrea Castillo Paredes', '43219876', 'andrea.castillo@cusco.pe', '963852741', 'Falta de opciones sin gluten en el buffet de desayuno.', 'Incluir variedad sin gluten en carta matutina.', 'answered', 'Nuestro chef incorporó pan y cereales certificados sin gluten en las 3 sedes de LuxStay.'],
        ];

        foreach ($complaintsSample as $i => $c) {
            $branch = $branches[$i % $branches->count()];
            $linkedRes = $createdReservations[$i] ?? null;

            ComplaintBook::create([
                'tracking_code'     => 'LR-2026-' . str_pad((string) ($i + 101), 4, '0', STR_PAD_LEFT),
                'branch_id'         => $branch->id,
                'reservation_id'    => $linkedRes?->id,
                'consumer_name'     => $c[1],
                'consumer_document' => $c[2],
                'consumer_email'    => $c[3],
                'consumer_phone'    => $c[4],
                'record_type'       => $c[0],
                'detail'            => $c[5],
                'consumer_request'  => $c[6],
                'hotel_response'    => $c[8],
                'status'            => $c[7],
                'answered_at'       => $c[7] === 'answered' ? now()->subHours(4) : null,
            ]);
        }

        // =====================================================================
        // 3. 6 REPORTES DE HOUSEKEEPING Y OBJETOS PERDIDOS (LOST & FOUND)
        // =====================================================================
        $hkSamples = [
            ['lost_and_found', '[DEMO] Cargador original Apple MacBook Pro 96W USB-C olvidado junto a la mesa de noche. Guardado en custodia de recepción.', 'dirty'],
            ['lost_and_found', '[DEMO] Pasaporte canadiense a nombre de Claire Dubois y porta-documentos azul hallados en caja fuerte abierta.', 'available'],
            ['lost_and_found', '[DEMO] Cámara compacta Sony RX100 con estuche negro encontrada debajo de la cama tras check-out.', 'dirty'],
            ['maintenance_issue', '[DEMO] Fuga leve en llave mezcladora del lavabo; requiere ajuste de empaquetadura antes del próximo ingreso.', 'dirty'],
            ['supply_request', '[DEMO] Reposición completa de kit de amenidades andinas, toallas de cuerpo y batas para suite.', 'dirty'],
            ['cleaning_done', '[DEMO] Limpieza profunda y desinfección vaporizada completada en alfombra lateral.', 'available'],
        ];

        foreach ($hkSamples as $i => $hk) {
            $branch = $branches[$i % $branches->count()];
            $room = Room::where('branch_id', $branch->id)->where('status', 'available')->first()
                ?? Room::where('branch_id', $branch->id)->first();

            if ($room && $hk[2] === 'dirty' && $room->status === 'available') {
                $room->update(['status' => 'dirty']);
            }

            HousekeepingReport::create([
                'branch_id'          => $branch->id,
                'room_id'            => $room?->id,
                'type'               => $hk[0],
                'description'        => $hk[1],
                'photo_private_path' => null,
                'status'             => 'open',
                'reported_by'        => $hkUser?->id,
                'resolved_by'        => null,
            ]);
        }

        $this->command->info('¡30 registros de prueba generados exitosamente: 18 reservas, 6 reclamaciones y 6 reportes Housekeeping / Lost & Found!');
    }
}