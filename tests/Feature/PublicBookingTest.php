<?php

namespace Tests\Feature;

use App\Domain\Hotel\Models\ExtraService;
use App\Domain\Reservations\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PublicBookingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedLuxStay();
    }

    public function test_home_redirects_to_public_booking(): void
    {
        $this->get('/')->assertRedirect('/reservar');
        $this->get('/reservar')->assertOk()->assertSee('LuxStay');
    }

    #[DataProvider('invalidResumeSteps')]
    public function test_invalid_resume_step_returns_404(string $step): void
    {
        $this->get('/reservar?resume_step='.urlencode($step))->assertNotFound();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidResumeSteps(): array
    {
        return ['six' => ['6'], 'zero' => ['0'], 'negative' => ['-1'], 'text' => ['abc'], 'decimal' => ['2.5'], 'empty' => ['']];
    }

    public function test_valid_resume_step_renders_wizard_that_falls_back_to_step_one(): void
    {
        foreach (['1', '2', '3', '4', '5'] as $step) {
            $this->get("/reservar?resume_step={$step}")->assertOk();
        }

        // El escáner de integridad (Alpine) limpia la URL y regresa al Paso 1 cuando no hay progreso válido.
        $this->get('/reservar?resume_step=4')
            ->assertOk()
            ->assertSee('window.history.replaceState', false)
            ->assertSee('this.step = 1;', false);
    }

    public function test_client_registers_and_is_logged_in_with_cliente_role(): void
    {
        $this->post('/cliente/registro', [
            'name' => 'María Quispe', 'document_type' => 'DNI', 'document_number' => '70123456',
            'nationality' => 'Peruana', 'email' => 'Maria.Quispe@example.com',
            'password' => 'Secreta123', 'password_confirmation' => 'Secreta123',
        ])->assertRedirect('/reservar');

        $user = User::where('email', 'maria.quispe@example.com')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->hasRole('cliente'));
    }

    public function test_client_registration_validates_dni_format(): void
    {
        $this->post('/cliente/registro', [
            'name' => 'Juan Pérez', 'document_type' => 'DNI', 'document_number' => '1234',
            'nationality' => 'Peruana', 'email' => 'juan@example.com',
            'password' => 'Secreta123', 'password_confirmation' => 'Secreta123',
        ])->assertSessionHasErrors('document_number');

        $this->assertGuest();
    }

    public function test_client_login_success_and_failure(): void
    {
        $client = User::create([
            'name' => 'Cliente Web', 'email' => 'cliente@example.com',
            'password' => Hash::make('Secreta123'), 'is_active' => true,
        ]);
        $client->assignRole('cliente');

        $this->post('/cliente/login', ['email' => 'cliente@example.com', 'password' => 'mala'])
            ->assertSessionHasErrors('client_auth');
        $this->assertGuest();

        $this->post('/cliente/login', ['email' => 'cliente@example.com', 'password' => 'Secreta123'])
            ->assertRedirect('/reservar');
        $this->assertAuthenticatedAs($client);
    }

    public function test_google_redirect_requires_configuration(): void
    {
        config(['services.google.client_id' => null]);

        $this->from('/reservar')->get('/auth/google')
            ->assertRedirect('/reservar')
            ->assertSessionHasErrors('client_auth');
    }

    public function test_google_redirect_goes_to_google_when_configured(): void
    {
        config([
            'services.google.client_id'     => 'test-client-id',
            'services.google.client_secret' => 'test-secret',
            'services.google.redirect'      => 'http://localhost/auth/google/callback',
        ]);

        $response = $this->get('/auth/google');

        $response->assertRedirect();
        $this->assertStringStartsWith('https://accounts.google.com/', $response->headers->get('Location'));
    }

    public function test_google_callback_creates_client_with_google_id(): void
    {
        $googleUser = (new SocialiteUser())->map(['id' => 'g-123', 'name' => 'Ana Google', 'email' => 'ana@gmail.com']);
        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('user')->andReturn($googleUser);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $this->get('/auth/google/callback')->assertRedirect('/reservar');

        $user = User::where('email', 'ana@gmail.com')->firstOrFail();
        $this->assertSame('g-123', $user->google_id);
        $this->assertTrue($user->hasRole('cliente'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_guest_cannot_submit_pre_reservation(): void
    {
        $this->post('/reservar', $this->preReservationPayload())->assertSessionHasErrors('error');
        $this->assertSame(0, Reservation::count());
    }

    public function test_logged_client_creates_pending_pre_reservation_with_clamped_extras(): void
    {
        $client = $this->registeredClient();
        $breakfast = ExtraService::where('name', 'Desayuno Buffet Andino')->firstOrFail();
        $lateCheckout = ExtraService::where('name', 'like', 'Late Check-out%')->firstOrFail();
        $lateCheckout->update(['limit_type' => 'fixed', 'max_quantity' => 1]);

        $this->actingAs($client)
            ->post('/reservar', $this->preReservationPayload([
                'room_type_id' => $this->roomType('matrimonial')->id,
                'adults_count' => 2,
                'children_count' => 1,
                'extras' => [$breakfast->id => 2, $lateCheckout->id => 3],
            ]))
            ->assertRedirect('/reservar?clear_draft=1')
            ->assertSessionHasNoErrors();

        $reservation = Reservation::with('extraServices')->sole();
        $this->assertSame('pending_confirmation', $reservation->status);
        $this->assertSame('web', $reservation->source);
        $this->assertSame('16:00', $reservation->check_out_at->format('H:i'));
        $this->assertSame(1, (int) $reservation->extraServices->firstWhere('id', $lateCheckout->id)->pivot->quantity);
        $this->assertSame('480.00', $reservation->room_subtotal_pen);

        $this->get('/reservar')->assertOk()->assertSee($reservation->code);
    }

    public function test_pre_reservation_rejects_more_adults_than_room_capacity(): void
    {
        $this->actingAs($this->registeredClient())
            ->post('/reservar', $this->preReservationPayload([
                'room_type_id' => $this->roomType('simple')->id,
                'adults_count' => 2,
            ]))
            ->assertSessionHasErrors('error');

        $this->assertSame(0, Reservation::count());
    }

    public function test_pre_reservation_rejects_more_than_one_child(): void
    {
        $this->actingAs($this->registeredClient())
            ->post('/reservar', $this->preReservationPayload(['children_count' => 2]))
            ->assertSessionHasErrors('children_count');

        $this->assertSame(0, Reservation::count());
    }

    private function registeredClient(): User
    {
        $client = User::create([
            'name' => 'Cliente Reserva', 'email' => 'reserva@example.com', 'document_number' => '71234567',
            'password' => Hash::make('Secreta123'), 'is_active' => true,
        ]);
        $client->assignRole('cliente');

        return $client;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function preReservationPayload(array $overrides = []): array
    {
        return array_merge([
            'branch_id'       => $this->branch('PIS')->id,
            'room_type_id'    => $this->roomType('doble-twin')->id,
            'check_in_at'     => now()->addDays(3)->toDateString(),
            'check_out_at'    => now()->addDays(5)->toDateString(),
            'adults_count'    => 1,
            'children_count'  => 0,
            'document_type'   => 'DNI',
            'document_number' => '71234567',
            'full_name'       => 'Cliente Reserva',
            'nationality'     => 'Peruana',
            'phone_prefix'    => '+51',
            'phone_number'    => '987654321',
            'email'           => 'reserva@example.com',
        ], $overrides);
    }
}
