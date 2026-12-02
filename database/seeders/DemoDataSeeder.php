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
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DemoDataSeeder extends Seeder
{
    private function calculateIndecopiDeadline(Carbon $createdAt): Carbon
    {
        $cursor = $createdAt->copy();
        $businessDaysAdded = 0;

        while ($businessDaysAdded < 15) {
            $cursor->addDay();
            if (!$cursor->isWeekend()) {
                $businessDaysAdded++;
            }
        }

        return $cursor;
    }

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
                    'created_at'       => $checkIn,
                    'updated_at'       => $checkIn,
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
        // 2. 6 REGISTROS EN EL LIBRO DE RECLAMACIONES (INDECOPI + Fechas Escalonadas)
        // =====================================================================
        $complaintsSample = [
            // 0: Hace 18 días calendario (~13 días hábiles transcurridos -> quedan ~2 días hábiles en ROJO crítico)
            [
                'record_type'                 => 'reclamo',
                'consumer_name'               => 'Sophie Laurent',
                'consumer_document'           => 'FR8945120',
                'consumer_email'              => 'sophie.laurent@travel.fr',
                'consumer_phone'              => '+33612457890',
                'consumer_address'            => '14 Rue de Rivoli, París, Francia',
                'is_minor'                    => false,
                'contracted_good_type'        => 'servicio',
                'contracted_good_description' => 'Hospedaje 2 noches en Doble Twin',
                'claimed_amount_pen'          => 440.00,
                'detail'                      => 'El agua caliente tardó 15 minutos en salir durante la mañana en la habitación.',
                'consumer_request'            => 'Solicito revisión técnica inmediata y cortesía de desayuno.',
                'status'                      => 'pending',
                'hotel_response'              => null,
                'days_ago'                    => 18,
            ],
            // 1: Respondido
            [
                'record_type'                 => 'queja',
                'consumer_name'               => 'Carlos Mendoza Quispe',
                'consumer_document'           => '45891230',
                'consumer_email'              => 'carlos.mendoza@correo.pe',
                'consumer_phone'              => '984112233',
                'consumer_address'            => 'Av. La Cultura 1420, Wanchaq, Cusco',
                'is_minor'                    => false,
                'contracted_good_type'        => 'servicio',
                'contracted_good_description' => 'Traslado privado estación Ollantaytambo',
                'claimed_amount_pen'          => 120.00,
                'detail'                      => 'Demora de 20 minutos en el traslado contratado desde la estación ferroviaria.',
                'consumer_request'            => 'Mayor puntualidad del transporte tercerizado y devolución parcial.',
                'status'                      => 'answered',
                'hotel_response'              => 'Pedimos disculpas por la demora ocasionada por tráfico ferroviario. Se reembolsó el 100% del traslado.',
                'days_ago'                    => 14,
            ],
            // 2: Respondido
            [
                'record_type'                 => 'reclamo',
                'consumer_name'               => 'Hannah Müller',
                'consumer_document'           => 'DE4451289',
                'consumer_email'              => 'hannah.mueller@berlin.de',
                'consumer_phone'              => '+491701234567',
                'consumer_address'            => 'Torstrasse 88, Berlín, Alemania',
                'is_minor'                    => false,
                'contracted_good_type'        => 'producto',
                'contracted_good_description' => 'Consumo de Minibar en habitación',
                'claimed_amount_pen'          => 65.00,
                'detail'                      => 'Cargo duplicado por servicio de minibar al momento del pre-check-out.',
                'consumer_request'            => 'Anulación inmediata del cobro duplicado.',
                'status'                      => 'answered',
                'hotel_response'              => 'Verificado en caja: se extornó el cargo duplicado y se envió el comprobante rectificado a su correo.',
                'days_ago'                    => 9,
            ],
            // 3: Hace 11 días calendario (~8 días hábiles transcurridos -> quedan ~7 días hábiles en ÁMBAR)
            [
                'record_type'                 => 'queja',
                'consumer_name'               => 'Valeria Rojas Huamán',
                'consumer_document'           => '71234589',
                'consumer_email'              => 'valeria.rojas@gmail.com',
                'consumer_phone'              => '951223344',
                'consumer_address'            => 'Calle Los Sauces 215, San Isidro, Lima',
                'is_minor'                    => false,
                'contracted_good_type'        => 'servicio',
                'contracted_good_description' => 'Estadía en Triple Familiar',
                'claimed_amount_pen'          => 0.00,
                'detail'                      => 'Ruido proveniente del pasillo en horas de descanso nocturno.',
                'consumer_request'            => 'Reforzar control de silencio después de las 10:00 PM.',
                'status'                      => 'pending',
                'hotel_response'              => null,
                'days_ago'                    => 11,
            ],
            // 4: Hace 2 días calendario (quedan ~13 días hábiles en VERDE)
            [
                'record_type'                 => 'reclamo',
                'consumer_name'               => 'Hiroshi Takahashi',
                'consumer_document'           => 'JP9985412',
                'consumer_email'              => 'h.takahashi@tokyo.jp',
                'consumer_phone'              => '+819012345678',
                'consumer_address'            => 'Shibuya-ku 2-21-1, Tokio, Japón',
                'is_minor'                    => false,
                'contracted_good_type'        => 'servicio',
                'contracted_good_description' => 'Servicio de Internet Wi-Fi en Suite',
                'claimed_amount_pen'          => 150.00,
                'detail'                      => 'Señal Wi-Fi intermitente en el tercer piso del ala colonial.',
                'consumer_request'            => 'Estabilizar conectividad para videollamadas.',
                'status'                      => 'pending',
                'hotel_response'              => null,
                'days_ago'                    => 2,
            ],
            // 5: Respondido (Consumidor menor de edad con representante legal)
            [
                'record_type'                 => 'consulta',
                'consumer_name'               => 'Mateo Castillo Paredes',
                'consumer_document'           => '78945612',
                'consumer_email'              => 'andrea.castillo@cusco.pe',
                'consumer_phone'              => '963852741',
                'consumer_address'            => 'Urb. Magisterio 2da Etapa D-14, Cusco',
                'is_minor'                    => true,
                'guardian_name'               => 'Andrea Castillo Paredes',
                'guardian_address'            => 'Urb. Magisterio 2da Etapa D-14, Cusco',
                'guardian_phone'              => '963852741',
                'guardian_email'              => 'andrea.castillo@cusco.pe',
                'contracted_good_type'        => 'servicio',
                'contracted_good_description' => 'Desayuno Buffet Andino',
                'claimed_amount_pen'          => 0.00,
                'detail'                      => 'Falta de opciones sin gluten en el buffet de desayuno.',
                'consumer_request'            => 'Incluir variedad sin gluten en carta matutina.',
                'status'                      => 'answered',
                'hotel_response'              => 'Nuestro chef incorporó pan y cereales certificados sin gluten en las 3 sedes de LuxStay.',
                'days_ago'                    => 5,
            ],
        ];

        foreach ($complaintsSample as $i => $c) {
            $branch = $branches[$i % $branches->count()];
            $linkedRes = $createdReservations[$i] ?? null;
            $createdAt = now()->subDays($c['days_ago'])->subHours($i * 2);
            $deadline = $this->calculateIndecopiDeadline($createdAt);

            $complaint = new ComplaintBook([
                'tracking_code'               => 'LR-2026-' . str_pad((string) ($i + 101), 4, '0', STR_PAD_LEFT),
                'branch_id'                   => $branch->id,
                'reservation_id'              => $linkedRes?->id,
                'consumer_name'               => $c['consumer_name'],
                'consumer_document'           => $c['consumer_document'],
                'consumer_email'              => $c['consumer_email'],
                'consumer_phone'              => $c['consumer_phone'],
                'consumer_address'            => $c['consumer_address'],
                'is_minor'                    => $c['is_minor'],
                'guardian_name'               => $c['guardian_name'] ?? null,
                'guardian_address'            => $c['guardian_address'] ?? null,
                'guardian_phone'              => $c['guardian_phone'] ?? null,
                'guardian_email'              => $c['guardian_email'] ?? null,
                'record_type'                 => $c['record_type'],
                'contracted_good_type'        => $c['contracted_good_type'],
                'contracted_good_description' => $c['contracted_good_description'],
                'claimed_amount_pen'          => $c['claimed_amount_pen'],
                'detail'                      => $c['detail'],
                'consumer_request'            => $c['consumer_request'],
                'hotel_response'              => $c['hotel_response'],
                'status'                      => $c['status'],
                'response_deadline_at'        => $deadline,
                'answered_at'                 => $c['status'] === 'answered' ? (clone $createdAt)->addDays(2) : null,
            ]);
            $complaint->created_at = $createdAt;
            $complaint->updated_at = $createdAt;
            $complaint->save();
        }

        // =====================================================================
        // 3. 6 REPORTES DE HOUSEKEEPING Y OBJETOS PERDIDOS (Avería marca habitación en ROJO)
        // =====================================================================
        $hkSamples = [
            ['lost_and_found', '[DEMO] Cargador original Apple MacBook Pro 96W USB-C olvidado junto a la mesa de noche. Guardado en custodia de recepción.', 'dirty'],
            ['lost_and_found', '[DEMO] Pasaporte canadiense a nombre de Claire Dubois y porta-documentos azul hallados en caja fuerte abierta.', 'available'],
            ['lost_and_found', '[DEMO] Cámara compacta Sony RX100 con estuche negro encontrada debajo de la cama tras check-out.', 'dirty'],
            ['maintenance_issue', '[DEMO] Fuga leve en llave mezcladora del lavabo; habitación bloqueada en ROJO hasta reparar falla.', 'blocked'],
            ['supply_request', '[DEMO] Reposición completa de kit de amenidades andinas, toallas de cuerpo y batas para suite.', 'dirty'],
            ['cleaning_done', '[DEMO] Limpieza profunda y desinfección vaporizada completada en alfombra lateral.', 'available'],
        ];

        foreach ($hkSamples as $i => $hk) {
            $branch = $branches[$i % $branches->count()];
            $room = Room::where('branch_id', $branch->id)->where('status', 'available')->first()
                ?? Room::where('branch_id', $branch->id)->first();

            if ($room && in_array($hk[2], ['dirty', 'blocked']) && $room->status === 'available') {
                $room->update(['status' => $hk[2]]);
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

        $this->command->info('¡30 registros de prueba generados exitosamente: 18 reservas, 6 reclamaciones INDECOPI con plazos escalonados y 6 reportes Housekeeping / Lost & Found!');
    }
}