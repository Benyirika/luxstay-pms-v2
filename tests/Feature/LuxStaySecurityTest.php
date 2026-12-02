<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LuxStaySecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'recepcion', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'housekeeping', 'guard_name' => 'web']);
    }
    public function test_csrf_protection_blocks_post_without_token(): void
    {
        $this->expectException(\Illuminate\Session\TokenMismatchException::class);

        app()->detectEnvironment(fn () => 'production');

        try {
            $request = \Illuminate\Http\Request::create('/login', 'POST', [
                'email'    => 'admin@luxstay.com',
                'password' => 'LuxStay2026!',
            ]);
            $request->setLaravelSession($this->app['session']->driver());

            $middleware = app(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
            $middleware->handle($request, fn () => response('OK'));
        } finally {
            app()->detectEnvironment(fn () => 'testing');
        }
    }

    public function test_brute_force_login_triggers_429_too_many_requests(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', [
                'email'    => 'fuerzabruta@luxstay.com',
                'password' => 'ClaveIncorrecta123',
            ])->assertStatus(302);
        }

        $this->post('/login', [
            'email'    => 'fuerzabruta@luxstay.com',
            'password' => 'ClaveIncorrecta123',
        ])->assertStatus(429);
    }

    public function test_mobile_device_is_blocked_for_admin_and_reception(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);

        $admin = User::create([
            'name'      => 'Admin Prueba Móvil',
            'email'     => 'admin.test@luxstay.com',
            'password'  => Hash::make('LuxStay2026!'),
            'is_active' => true,
        ]);
        $admin->assignRole('admin');

        $response = $this->withHeaders([
            'User-Agent' => 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 Mobile Safari/537.36',
        ])->post('/login', [
            'email'    => 'admin.test@luxstay.com',
            'password' => 'LuxStay2026!',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_discontinued_arequipa_credentials_are_rejected(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);

        $response = $this->post('/login', [
            'email'    => 'recepcion.arequipa@luxstay.com',
            'password' => 'LuxStay2026!',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_rbac_prevents_housekeeping_from_accessing_admin_or_reception(): void
    {
        $hk = User::create([
            'name'      => 'Housekeeping Prueba',
            'email'     => 'hk.test@luxstay.com',
            'password'  => Hash::make('LuxStay2026!'),
            'is_active' => true,
        ]);
        $hk->assignRole('housekeeping');

        $this->actingAs($hk)->get('/admin/dashboard')->assertStatus(403);
        $this->actingAs($hk)->get('/recepcion')->assertStatus(403);
        $this->actingAs($hk)->get('/housekeeping')->assertStatus(200);
    }

    public function test_logout_invalidates_session_and_sets_no_cache_headers(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);

        $admin = User::create([
            'name'      => 'Admin NoCache',
            'email'     => 'admin.nocache@luxstay.com',
            'password'  => Hash::make('LuxStay2026!'),
            'is_active' => true,
        ]);
        $admin->assignRole('admin');

        $dashResponse = $this->actingAs($admin)->get('/admin/dashboard');
        $dashResponse->assertStatus(200);
        $cacheHeader = $dashResponse->headers->get('Cache-Control', '');
        $this->assertStringContainsString('no-store', $cacheHeader);

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        $this->get('/admin/dashboard')->assertRedirect('/login');
    }

    public function test_malicious_payload_in_public_complaint_is_rejected_with_validation_errors(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);

        $response = $this->postJson('/libro-reclamaciones', [
            'full_name'       => '',
            'document_number' => "' OR '1'='1",
            'email'           => 'no-es-correo',
            'description'     => '<script>alert(1)</script>',
        ]);

        $response->assertStatus(422);
    }
}