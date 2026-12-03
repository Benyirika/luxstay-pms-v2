<?php

namespace Tests\Feature;

use App\Domain\Incidents\Models\ComplaintBook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ComplaintsBookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedLuxStay();
    }

    public function test_public_complaints_book_loads_without_exposing_the_staff_tray(): void
    {
        ComplaintBook::create($this->storedComplaint(['consumer_name' => 'Nombre Confidencial']));

        $this->get('/libro-reclamaciones')->assertOk()->assertDontSee('Nombre Confidencial');

        $this->actingAs($this->staff('recepcion.cusco@luxstay.com'))
            ->get('/libro-reclamaciones')->assertOk()->assertSee('Nombre Confidencial');
    }

    public function test_adult_claim_is_registered_with_all_indecopi_fields_and_fifteen_business_day_deadline(): void
    {
        // Lunes 7 de diciembre de 2026, 10:00 (Lima)
        $this->travelTo(Carbon::parse('2026-12-07 10:00:00', 'America/Lima'));

        $this->post('/libro-reclamaciones', $this->payload())->assertSessionHasNoErrors();

        $complaint = ComplaintBook::sole();
        $this->assertStringStartsWith('HR-CUS-2026-', $complaint->tracking_code);
        $this->assertSame('reclamo', $complaint->record_type);
        $this->assertSame('Av. La Cultura 1020, Wanchaq, Cusco', $complaint->consumer_address);
        $this->assertSame('servicio', $complaint->contracted_good_type);
        $this->assertSame('Hospedaje 2 noches Doble Twin', $complaint->contracted_good_description);
        $this->assertSame('150.00', $complaint->claimed_amount_pen);
        $this->assertFalse($complaint->is_minor);
        $this->assertSame('pending', $complaint->status);
        $this->assertSame('2026-12-28 10:00', $complaint->response_deadline_at->format('Y-m-d H:i'));
    }

    public function test_minor_complaint_requires_guardian_data(): void
    {
        $this->post('/libro-reclamaciones', $this->payload(['record_type' => 'queja', 'is_minor' => 1]))
            ->assertSessionHasErrors(['guardian_name', 'guardian_address', 'guardian_phone', 'guardian_email']);

        $this->assertSame(0, ComplaintBook::count());
    }

    public function test_minor_complaint_with_guardian_is_registered(): void
    {
        $this->post('/libro-reclamaciones', $this->payload([
            'record_type'      => 'queja',
            'is_minor'         => 1,
            'guardian_name'    => 'Rosa Mamani',
            'guardian_address' => 'Jr. Puno 210, Cusco',
            'guardian_phone'   => '984111222',
            'guardian_email'   => 'rosa@example.com',
        ]))->assertSessionHasNoErrors();

        $complaint = ComplaintBook::sole();
        $this->assertSame('queja', $complaint->record_type);
        $this->assertTrue($complaint->is_minor);
        $this->assertSame('Rosa Mamani', $complaint->guardian_name);
        $this->assertSame('rosa@example.com', $complaint->guardian_email);
    }

    public function test_reception_of_the_branch_replies_officially(): void
    {
        $complaint = ComplaintBook::create($this->storedComplaint());

        $this->actingAs($this->staff('recepcion.pisac@luxstay.com'))
            ->patch("/libro-reclamaciones/{$complaint->id}/responder", ['hotel_response' => 'Respuesta desde otra sede'])
            ->assertForbidden();
        $this->assertSame('pending', $complaint->fresh()->status);

        $this->actingAs($this->staff('recepcion.cusco@luxstay.com'))
            ->patch("/libro-reclamaciones/{$complaint->id}/responder", ['hotel_response' => 'Se reembolsó la noche afectada y se revisó la calefacción.'])
            ->assertSessionHasNoErrors();

        $complaint->refresh();
        $this->assertSame('answered', $complaint->status);
        $this->assertNotNull($complaint->answered_at);
    }

    public function test_guest_and_housekeeping_cannot_reply(): void
    {
        $complaint = ComplaintBook::create($this->storedComplaint());

        $this->patch("/libro-reclamaciones/{$complaint->id}/responder", ['hotel_response' => 'Intento anónimo'])
            ->assertRedirect('/login');
        $this->actingAs($this->staff('hk.cusco@luxstay.com'))
            ->patch("/libro-reclamaciones/{$complaint->id}/responder", ['hotel_response' => 'Intento housekeeping'])
            ->assertForbidden();

        $this->assertSame('pending', $complaint->fresh()->status);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'branch_id'                   => $this->branch('CUS')->id,
            'consumer_name'               => 'Carlos Huamán',
            'consumer_document'           => '45678912',
            'consumer_email'              => 'carlos@example.com',
            'consumer_phone'              => '984555666',
            'consumer_address'            => 'Av. La Cultura 1020, Wanchaq, Cusco',
            'record_type'                 => 'reclamo',
            'contracted_good_type'        => 'servicio',
            'contracted_good_description' => 'Hospedaje 2 noches Doble Twin',
            'claimed_amount_pen'          => 150,
            'detail'                      => 'La calefacción no funcionó durante la noche del 5 de diciembre.',
            'consumer_request'            => 'Reembolso de una noche',
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function storedComplaint(array $overrides = []): array
    {
        return array_merge([
            'tracking_code'        => 'HR-CUS-2026-TEST1',
            'branch_id'            => $this->branch('CUS')->id,
            'consumer_name'        => 'Carlos Huamán',
            'consumer_document'    => '45678912',
            'consumer_email'       => 'carlos@example.com',
            'consumer_phone'       => '984555666',
            'record_type'          => 'reclamo',
            'detail'               => 'Detalle de prueba del reclamo registrado.',
            'consumer_request'     => 'Reembolso',
            'status'               => 'pending',
            'response_deadline_at' => now()->addWeeks(3),
        ], $overrides);
    }
}
