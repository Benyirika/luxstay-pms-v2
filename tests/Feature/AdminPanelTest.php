<?php

namespace Tests\Feature;

use App\Domain\Finance\Models\ExchangeRate;
use App\Domain\Finance\Services\PaymentCurrencyService;
use App\Domain\Hotel\Models\ExtraService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedLuxStay();
        $this->admin = $this->staff('admin@luxstay.com');
    }

    #[DataProvider('periods')]
    public function test_dashboard_shows_metrics_per_branch_and_global_charts(string $period): void
    {
        $response = $this->actingAs($this->admin)->get("/admin/dashboard?period={$period}");

        $response->assertOk();
        $branchStats = $response->viewData('branchStats');
        $this->assertSame(['CUS', 'PIS', 'OLL'], $branchStats->pluck('code')->all());
        $this->assertSame([24, 24, 24], $branchStats->pluck('total_rooms')->all());
        $this->assertSame(
            ['global', ...$branchStats->map(fn (array $stat) => 'branch_'.$stat['id'])->all()],
            array_keys($response->viewData('roomTypesByScope'))
        );
        $this->assertNotNull($response->viewData('currencyBreakdown'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function periods(): array
    {
        return ['day' => ['day'], 'week' => ['week'], 'month' => ['month'], 'year' => ['year']];
    }

    public function test_dashboard_filters_by_branch(): void
    {
        $branch = $this->branch('PIS');

        $this->actingAs($this->admin)
            ->get("/admin/dashboard?branch_id={$branch->id}")
            ->assertOk()
            ->assertViewHas('selectedBranch', fn ($selected) => $selected->id === $branch->id);
    }

    public function test_admin_lists_creates_and_suspends_users(): void
    {
        $this->actingAs($this->admin)->get('/admin/usuarios')->assertOk()->assertSee('recepcion.cusco@luxstay.com');

        $this->post('/admin/usuarios', [
            'name'      => 'Nueva Recepcionista Písac',
            'email'     => 'nueva.pisac@luxstay.com',
            'password'  => 'Clave123!',
            'role'      => 'recepcion',
            'branch_id' => $this->branch('PIS')->id,
        ])->assertSessionHasNoErrors();

        $created = User::where('email', 'nueva.pisac@luxstay.com')->firstOrFail();
        $this->assertTrue($created->hasRole('recepcion'));
        $this->assertSame($this->branch('PIS')->id, $created->branch_id);

        $this->patch("/admin/usuarios/{$created->id}/toggle")->assertSessionHasNoErrors();
        $this->assertFalse($created->fresh()->is_active);

        $this->patch("/admin/usuarios/{$created->id}/toggle");
        $this->assertTrue($created->fresh()->is_active);
    }

    public function test_reception_user_requires_a_branch(): void
    {
        $this->actingAs($this->admin)->post('/admin/usuarios', [
            'name'     => 'Sin Sede',
            'email'    => 'sin.sede@luxstay.com',
            'password' => 'Clave123!',
            'role'     => 'housekeeping',
        ])->assertSessionHasErrors('branch_id');

        $this->assertDatabaseMissing('users', ['email' => 'sin.sede@luxstay.com']);
    }

    public function test_admin_cannot_suspend_own_account(): void
    {
        $this->actingAs($this->admin)
            ->patch("/admin/usuarios/{$this->admin->id}/toggle")
            ->assertSessionHasErrors('error');

        $this->assertTrue($this->admin->fresh()->is_active);
    }

    public function test_rates_page_and_live_json_load_without_errors(): void
    {
        $this->actingAs($this->admin)->get('/admin/divisas')->assertOk();

        $this->getJson('/admin/divisas/live?force=1')
            ->assertOk()
            ->assertJsonPath('api_connected', true)
            ->assertJsonPath('USD.sunat_buy', 3.745)
            ->assertJsonStructure(['provider_name', 'USD' => ['proposed_buy', 'proposed_sell'], 'EUR' => ['proposed_buy', 'proposed_sell']]);
    }

    public function test_rate_approval_and_rejection_are_audited_and_only_approved_rates_apply(): void
    {
        $today = now()->toDateString();
        $base = [
            'currency' => 'USD', 'source' => 'sunat_api', 'sunat_buy_ref' => 3.745,
            'sunat_sell_ref' => 3.752, 'effective_date' => $today,
        ];

        $this->actingAs($this->admin)->post('/admin/divisas', $base + [
            'buy_rate' => 3.69, 'sell_rate' => 3.83, 'decision' => 'approved',
            'justification' => 'Ajuste diario según SUNAT con margen comercial.',
        ])->assertSessionHasNoErrors();

        $this->post('/admin/divisas', $base + [
            'buy_rate' => 3.20, 'sell_rate' => 4.50, 'decision' => 'rejected',
            'justification' => 'Propuesta fuera de rango de mercado, se rechaza.',
        ])->assertSessionHasNoErrors();

        $usdToday = ExchangeRate::where('currency', 'USD')->whereDate('effective_date', $today)->orderBy('id')->get();
        $this->assertCount(3, $usdToday, 'Debe permitir múltiples registros diarios por moneda (sin índice único).');

        $rejected = $usdToday->last();
        $this->assertSame('rejected', $rejected->status);
        $this->assertSame($this->admin->id, $rejected->updated_by);
        $this->assertSame('Propuesta fuera de rango de mercado, se rechaza.', $rejected->justification);

        $applied = app(PaymentCurrencyService::class)->getRateForDate('USD');
        $this->assertSame('3.6900', (string) $applied->buy_rate);
    }

    public function test_rate_rejects_sell_below_buy(): void
    {
        $this->actingAs($this->admin)->post('/admin/divisas', [
            'currency' => 'EUR', 'buy_rate' => 4.10, 'sell_rate' => 4.00, 'source' => 'manual',
            'decision' => 'approved', 'justification' => 'Prueba de validación inversa.',
            'effective_date' => now()->toDateString(),
        ])->assertSessionHasErrors('sell_rate');
    }

    public function test_extra_services_crud_and_soft_deactivation_when_used(): void
    {
        $this->actingAs($this->admin)->get('/admin/servicios-extra')->assertOk();

        $this->post('/admin/servicios-extra', [
            'name' => 'Tour Machu Picchu', 'category' => 'turismo', 'price_pen' => 650,
            'limit_type' => 'per_guest_night', 'max_quantity' => 1,
        ])->assertSessionHasNoErrors();

        $service = ExtraService::where('name', 'Tour Machu Picchu')->firstOrFail();
        $this->assertTrue($service->is_active);

        $this->put("/admin/servicios-extra/{$service->id}", [
            'name' => 'Tour Machu Picchu Full Day', 'category' => 'turismo', 'price_pen' => 700,
            'limit_type' => 'fixed', 'max_quantity' => 2, 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame('700.00', $service->fresh()->price_pen);

        $this->delete("/admin/servicios-extra/{$service->id}")->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('extra_services', ['id' => $service->id]);

        $used = ExtraService::where('name', 'Desayuno Buffet Andino')->firstOrFail();
        $reservation = $this->makeReservation($this->branch('CUS'), $this->roomType('simple'));
        DB::table('reservation_extra_services')->insert([
            'reservation_id' => $reservation->id, 'extra_service_id' => $used->id, 'quantity' => 1,
            'unit_price_pen' => 35, 'subtotal_pen' => 35, 'added_stage' => 'booking',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->delete("/admin/servicios-extra/{$used->id}")->assertSessionHasNoErrors();
        $this->assertFalse($used->fresh()->is_active);
    }

    public function test_non_admin_staff_cannot_reach_admin_panel(): void
    {
        $this->actingAs($this->staff('recepcion.cusco@luxstay.com'))->get('/admin/divisas')->assertForbidden();
        $this->actingAs($this->staff('hk.pisac@luxstay.com'))->get('/admin/usuarios')->assertForbidden();
    }
}
