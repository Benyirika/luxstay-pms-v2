<?php

namespace Tests\Feature;

use App\Domain\Hotel\Models\ExtraService;
use App\Domain\Incidents\Models\RoomChangeLog;
use App\Domain\Incidents\Models\RoomDamage;
use App\Domain\Reservations\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReceptionOperationsTest extends TestCase
{
    use RefreshDatabase;

    private User $reception;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedLuxStay();
        Storage::fake('local');
        $this->reception = $this->staff('recepcion.cusco@luxstay.com');
    }

    public function test_reception_dashboard_and_reservation_pages_load(): void
    {
        $reservation = $this->makeReservation($this->branch('CUS'), $this->roomType('simple'));

        $this->actingAs($this->reception)->get('/recepcion')->assertOk();
        $this->get('/reservas')->assertOk()->assertSee($reservation->code);
        $this->get('/reservas/nueva')->assertOk();
        $this->get("/reservas/{$reservation->id}")->assertOk()->assertSee($reservation->code);
    }

    public function test_reception_confirms_web_pre_reservation_with_room_of_its_branch(): void
    {
        $type = $this->roomType('doble-twin');
        $reservation = $this->makeReservation($this->branch('CUS'), $type, ['status' => 'pending_confirmation', 'source' => 'web']);
        $foreignRoom = $this->availableRoom($this->branch('PIS'), $type);
        $room = $this->availableRoom($this->branch('CUS'), $type);

        $this->actingAs($this->reception)
            ->post("/reservas/{$reservation->id}/confirmar", ['room_id' => $foreignRoom->id])
            ->assertSessionHasErrors('room_id');
        $this->assertSame('pending_confirmation', $reservation->fresh()->status);

        $this->post("/reservas/{$reservation->id}/confirmar", ['room_id' => $room->id])->assertSessionHasNoErrors();

        $reservation->refresh();
        $this->assertSame('confirmed', $reservation->status);
        $this->assertSame($room->id, $reservation->room_id);

        $this->post("/reservas/{$reservation->id}/confirmar")->assertSessionHasErrors('error');
    }

    public function test_walk_in_reservation_with_id_scan_and_two_payers_in_pen_and_usd(): void
    {
        $type = $this->roomType('doble-twin');

        $response = $this->actingAs($this->reception)->post('/reservas', [
            'branch_id'       => $this->branch('CUS')->id,
            'room_type_id'    => $type->id,
            'check_in_at'     => now()->toDateString(),
            'check_out_at'    => now()->addDays(2)->toDateString(),
            'adults_count'    => 2,
            'children_count'  => 1,
            'primary'         => [
                'document_type' => 'PASAPORTE', 'document_number' => 'X1234567', 'full_name' => 'John Smith',
                'nationality' => 'Estadounidense', 'birth_date' => '1985-03-15', 'phone' => '+1 5551234',
                'email' => 'john@example.com', 'origin_city' => 'Lima', 'destination_city' => 'Puno',
                'vehicle_plate' => 'ABC-123',
            ],
            'primary_id_scan' => UploadedFile::fake()->image('pasaporte.jpg', 1600, 1000),
            'companions'      => [
                ['role' => 'companion', 'document_type' => 'PASAPORTE', 'document_number' => 'X7654321', 'full_name' => 'Jane Smith', 'nationality' => 'Estadounidense'],
                ['role' => 'child', 'document_type' => 'PASAPORTE', 'document_number' => 'X5555555', 'full_name' => 'Tim Smith', 'nationality' => 'Estadounidense'],
            ],
            'payments'        => [
                ['payer_name' => 'John Smith', 'payment_method' => 'cash', 'currency' => 'PEN', 'amount_original' => 100],
                ['payer_name' => 'Jane Smith', 'payment_method' => 'cash', 'currency' => 'USD', 'amount_original' => 50],
            ],
        ]);

        $response->assertSessionHasNoErrors();
        $reservation = Reservation::with(['payments', 'guests', 'primaryGuest'])->sole();
        $response->assertRedirect("/reservas/{$reservation->id}");

        $this->assertSame('confirmed', $reservation->status);
        $this->assertSame('14:00', $reservation->check_in_at->format('H:i'));
        $this->assertSame('11:00', $reservation->check_out_at->format('H:i'));
        $this->assertSame('440.00', $reservation->grand_total_pen);
        $this->assertCount(3, $reservation->guests);
        $this->assertSame(['PEN', 'USD'], $reservation->payments->pluck('currency')->all());
        $this->assertSame('185.00', $reservation->payments->last()->amount_pen, 'USD 50 x compra 3.70');
        $this->assertSame('285.00', $reservation->paid_total_pen);
        Storage::disk('local')->assertExists($reservation->primaryGuest->id_scan_private_path);
    }

    public function test_reception_cannot_register_walk_in_for_another_branch(): void
    {
        $this->actingAs($this->reception)->post('/reservas', [
            'branch_id' => $this->branch('OLL')->id, 'room_type_id' => $this->roomType('simple')->id,
            'check_in_at' => now()->toDateString(), 'check_out_at' => now()->addDay()->toDateString(),
            'adults_count' => 1, 'children_count' => 0,
            'primary' => [
                'document_type' => 'DNI', 'document_number' => '40404040', 'full_name' => 'Otro Sede',
                'nationality' => 'Peruana', 'birth_date' => '1980-01-01', 'origin_city' => 'Lima', 'destination_city' => 'Cusco',
            ],
            'primary_id_scan' => UploadedFile::fake()->image('dni.jpg'),
        ])->assertSessionHasErrors('branch_id');

        $this->assertSame(0, Reservation::count());
    }

    public function test_full_stay_lifecycle_room_change_extras_payments_damage_and_checkout(): void
    {
        $branch = $this->branch('CUS');
        $type = $this->roomType('doble-twin');
        $reservation = $this->makeReservation($branch, $type, [
            'check_in_at' => now()->setTime(14, 0),
            'check_out_at' => now()->addDays(2)->setTime(11, 0),
        ]);
        $firstRoom = $this->availableRoom($branch, $type);
        $secondRoom = $this->availableRoom($branch, $type, [$firstRoom->id]);
        $breakfast = ExtraService::where('name', 'Desayuno Buffet Andino')->firstOrFail();

        $this->actingAs($this->reception);

        // Check-in
        $this->post("/reservas/{$reservation->id}/check-in", ['room_id' => $firstRoom->id])->assertSessionHasNoErrors();
        $this->assertSame('checked_in', $reservation->fresh()->status);
        $this->assertSame('occupied', $firstRoom->fresh()->status);

        // Cambio de habitaciÃ³n con bitÃ¡cora
        $this->post("/reservas/{$reservation->id}/cambiar-habitacion", [
            'new_room_id' => $secondRoom->id, 'reason' => 'Ducha sin agua caliente',
        ])->assertSessionHasNoErrors();
        $this->assertSame($secondRoom->id, $reservation->fresh()->room_id);
        $this->assertSame('maintenance', $firstRoom->fresh()->status);
        $this->assertSame('occupied', $secondRoom->fresh()->status);
        $this->assertSame(1, RoomChangeLog::where('reservation_id', $reservation->id)->count());

        // Servicio extra durante la estadÃ­a
        $this->post("/reservas/{$reservation->id}/extras", ['extra_service_id' => $breakfast->id, 'quantity' => 2])
            ->assertSessionHasNoErrors();
        $this->assertSame('510.00', $reservation->fresh()->grand_total_pen);

        // Pagos: 2 pagadores (PEN + USD)
        $this->post("/reservas/{$reservation->id}/pagos", ['payment_method' => 'cash', 'currency' => 'PEN', 'amount_original' => 300])
            ->assertSessionHasNoErrors();
        $this->post("/reservas/{$reservation->id}/pagos", ['payment_method' => 'cash', 'currency' => 'USD', 'amount_original' => 50])
            ->assertSessionHasNoErrors();
        $this->assertSame('485.00', $reservation->fresh()->paid_total_pen);

        // Destrozo: bloquea el check-out
        $this->post("/reservas/{$reservation->id}/destrozos", [
            'description' => 'Vidrio de mampara roto', 'staff_note' => 'Verificado por supervisor de turno',
            'penalty_amount_pen' => 100,
        ])->assertSessionHasNoErrors();
        $this->assertTrue($reservation->fresh()->checkout_blocked_by_damage);

        $this->post("/reservas/{$reservation->id}/check-out")->assertSessionHasErrors('error');
        $this->assertSame('checked_in', $reservation->fresh()->status);

        // Firma de Acta de Cargo: levanta el bloqueo por destrozo, pero el saldo sigue pendiente
        $damage = RoomDamage::where('reservation_id', $reservation->id)->sole();
        $this->post("/destrozos/{$damage->id}/firmar-acta", ['signature_base64' => 'data:image/png;base64,'.base64_encode('firma')])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Acta firmada. El check-out permanecerá bloqueado hasta saldar el pago del cargo por daño.');
        $this->assertSame('signed_act', $damage->fresh()->resolution_status);
        $this->assertFalse($reservation->fresh()->checkout_blocked_by_damage);

        $this->post("/reservas/{$reservation->id}/check-out")->assertSessionHasErrors('error');

        // Tercer pagador salda la cuenta con vuelto
        $this->post("/reservas/{$reservation->id}/pagos", ['payment_method' => 'cash', 'currency' => 'PEN', 'amount_original' => 200])
            ->assertSessionHas('change_alert', 'PEN 75.00');
        $this->assertSame(0.0, $reservation->fresh()->pendingBalancePen());

        // Check-out: habitaciÃ³n pasa a Sucia
        $this->post("/reservas/{$reservation->id}/check-out")->assertSessionHasNoErrors();
        $this->assertSame('checked_out', $reservation->fresh()->status);
        $this->assertSame('dirty', $secondRoom->fresh()->status);

        // Ficha policial PDF
        $pdf = $this->get("/reservas/{$reservation->id}/ficha-policial-pdf");
        $pdf->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_payments_in_eur_and_usd_are_limited_to_three_payers(): void
    {
        $reservation = $this->makeReservation($this->branch('CUS'), $this->roomType('suite'));

        $this->actingAs($this->reception);
        $this->post("/reservas/{$reservation->id}/pagos", ['payment_method' => 'card', 'currency' => 'EUR', 'amount_original' => 20])
            ->assertSessionHasNoErrors();
        $this->post("/reservas/{$reservation->id}/pagos", ['payment_method' => 'card', 'currency' => 'USD', 'amount_original' => 10])
            ->assertSessionHasNoErrors();
        $this->post("/reservas/{$reservation->id}/pagos", ['payment_method' => 'card', 'currency' => 'USD', 'amount_original' => 10])
            ->assertSessionHasNoErrors();

        $reservation->refresh();
        $this->assertSame(['80.00', '37.00', '37.00'], $reservation->payments()->orderBy('payer_slot')->pluck('amount_pen')->all());

        $this->post("/reservas/{$reservation->id}/pagos", ['payment_method' => 'card', 'currency' => 'USD', 'amount_original' => 10])
            ->assertSessionHasErrors('error');
        $this->assertSame(3, $reservation->payments()->count());
    }

    #[DataProvider('cancellationTiers')]
    public function test_cancellation_applies_staggered_penalty(int $minutesBeforeCheckIn, string $expectedPenalty, string $expectedRefund): void
    {
        $this->freezeSecond();
        $reservation = $this->makeReservation($this->branch('CUS'), $this->roomType('doble-twin'), [
            'check_in_at'    => now()->addMinutes($minutesBeforeCheckIn),
            'check_out_at'   => now()->addMinutes($minutesBeforeCheckIn)->addDays(2),
            'paid_total_pen' => 440,
        ]);

        $this->actingAs($this->reception)
            ->post("/reservas/{$reservation->id}/cancelar", ['cancellation_reason' => 'Cambio de planes del huÃ©sped'])
            ->assertSessionHasNoErrors();

        $reservation->refresh();
        $this->assertSame('cancelled', $reservation->status);
        $this->assertSame($expectedPenalty, $reservation->penalty_amount_pen);
        $this->assertSame($expectedRefund, $reservation->refund_amount_pen);
    }

    /**
     * Total S/ 440 pagado al 100 %.
     *
     * @return array<string, array{int, string, string}>
     */
    public static function cancellationTiers(): array
    {
        return [
            '48 h antes: sin penalidad, reembolso 100 %' => [48 * 60, '0.00', '440.00'],
            'exactamente 24 h: sin penalidad'             => [24 * 60, '0.00', '440.00'],
            '5 h antes: penalidad 50 %'                   => [5 * 60, '220.00', '220.00'],
            '61 min antes: penalidad 50 %'                => [61, '220.00', '220.00'],
            'exactamente 1 h: penalidad 100 %'            => [60, '440.00', '0.00'],
            '30 min antes: penalidad 100 %'               => [30, '440.00', '0.00'],
        ];
    }

    public function test_closed_or_in_house_reservations_cannot_be_cancelled_and_state_transitions_are_enforced(): void
    {
        $branch = $this->branch('CUS');
        $type = $this->roomType('simple');
        $checkedOut = $this->makeReservation($branch, $type, ['status' => 'checked_out']);
        $cancelled = $this->makeReservation($branch, $type, ['status' => 'cancelled']);
        $confirmed = $this->makeReservation($branch, $type, ['grand_total_pen' => 0]);
        $room = $this->availableRoom($branch, $type);

        $this->actingAs($this->reception);

        $this->post("/reservas/{$checkedOut->id}/cancelar", ['cancellation_reason' => 'Intento indebido'])->assertSessionHasErrors('error');
        $this->assertSame('checked_out', $checkedOut->fresh()->status);

        $this->post("/reservas/{$cancelled->id}/check-in", ['room_id' => $room->id])->assertSessionHasErrors('error');
        $this->assertSame('available', $room->fresh()->status);

        $this->post("/reservas/{$confirmed->id}/check-out")->assertSessionHasErrors('error');
        $this->assertSame('confirmed', $confirmed->fresh()->status);
    }

    public function test_reception_cannot_operate_reservations_of_another_branch(): void
    {
        $reservation = $this->makeReservation($this->branch('CUS'), $this->roomType('simple'));
        $pisacReception = $this->staff('recepcion.pisac@luxstay.com');

        $this->actingAs($pisacReception)->get("/reservas/{$reservation->id}")->assertForbidden();
        $this->post("/reservas/{$reservation->id}/pagos", ['payment_method' => 'cash', 'currency' => 'PEN', 'amount_original' => 10])
            ->assertForbidden();
        $this->post("/reservas/{$reservation->id}/cancelar", ['cancellation_reason' => 'Sede equivocada'])->assertForbidden();
        $this->assertSame('confirmed', $reservation->fresh()->status);
        $this->assertSame(0, $reservation->payments()->count());

        $this->actingAs($this->staff('admin@luxstay.com'))->get("/reservas/{$reservation->id}")->assertOk();
    }
}
