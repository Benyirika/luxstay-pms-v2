<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StaffAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedLuxStay();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function operationalAccounts(): array
    {
        return [
            'admin'                     => ['admin@luxstay.com', '/admin/dashboard'],
            'recepcion cusco'           => ['recepcion.cusco@luxstay.com', '/recepcion'],
            'recepcion2 cusco'          => ['recepcion2.cusco@luxstay.com', '/recepcion'],
            'recepcion pisac'           => ['recepcion.pisac@luxstay.com', '/recepcion'],
            'recepcion2 pisac'          => ['recepcion2.pisac@luxstay.com', '/recepcion'],
            'recepcion ollantaytambo'   => ['recepcion.ollantaytambo@luxstay.com', '/recepcion'],
            'recepcion2 ollantaytambo'  => ['recepcion2.ollantaytambo@luxstay.com', '/recepcion'],
            'housekeeping cusco'        => ['hk.cusco@luxstay.com', '/housekeeping'],
            'housekeeping pisac'        => ['hk.pisac@luxstay.com', '/housekeeping'],
            'housekeeping ollantaytambo'=> ['hk.ollantaytambo@luxstay.com', '/housekeeping'],
        ];
    }

    #[DataProvider('operationalAccounts')]
    public function test_operational_account_logs_in_on_first_attempt_and_session_persists(string $email, string $home): void
    {
        $response = $this->withHeader('User-Agent', self::DESKTOP_UA)
            ->post('/login', ['email' => $email, 'password' => 'LuxStay2026!']);

        $response->assertRedirect($home);
        $response->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($this->staff($email));

        $this->get($home)->assertOk();
        $this->get('/login')->assertRedirect($home);
    }

    #[DataProvider('mobileBlockedCases')]
    public function test_admin_and_reception_are_blocked_on_mobile_devices(string $email, string $userAgent): void
    {
        $this->withHeader('User-Agent', $userAgent)
            ->post('/login', ['email' => $email, 'password' => 'LuxStay2026!'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function mobileBlockedCases(): array
    {
        return [
            'admin android'      => ['admin@luxstay.com', self::ANDROID_UA],
            'admin iphone'       => ['admin@luxstay.com', self::IPHONE_UA],
            'recepcion android'  => ['recepcion.pisac@luxstay.com', self::ANDROID_UA],
            'recepcion iphone'   => ['recepcion.ollantaytambo@luxstay.com', self::IPHONE_UA],
        ];
    }

    public function test_housekeeping_can_log_in_from_a_mobile_device(): void
    {
        $this->withHeader('User-Agent', self::ANDROID_UA)
            ->post('/login', ['email' => 'hk.cusco@luxstay.com', 'password' => 'LuxStay2026!'])
            ->assertRedirect('/housekeeping');

        $this->assertAuthenticatedAs($this->staff('hk.cusco@luxstay.com'));
        $this->get('/housekeeping')->assertOk();
    }

    public function test_arequipa_credentials_are_rejected_even_if_the_account_is_active(): void
    {
        $legacy = User::updateOrCreate(['email' => 'recepcion.arequipa@luxstay.com'], [
            'name'      => 'Recepción Arequipa (heredada)',
            'password'  => Hash::make('LuxStay2026!'),
            'is_active' => true,
            'branch_id' => $this->branch('CUS')->id,
        ]);
        $legacy->syncRoles(['recepcion']);

        $this->withHeader('User-Agent', self::DESKTOP_UA)
            ->post('/login', ['email' => 'Recepcion.AREQUIPA@luxstay.com', 'password' => 'LuxStay2026!'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_rejected_login_behind_https_proxy_redirects_back_over_https(): void
    {
        $this->withHeaders(['User-Agent' => self::DESKTOP_UA, 'X-Forwarded-Proto' => 'https', 'X-Forwarded-Port' => '443']);

        $this->get('/login')->assertOk();
        $response = $this->post('/login', ['email' => 'recepcion.arequipa@luxstay.com', 'password' => 'LuxStay2026!']);

        $response->assertSessionHasErrors('email');
        $this->assertStringStartsWith('https://', (string) $response->headers->get('Location'));
    }

    public function test_suspended_account_cannot_log_in(): void
    {
        $this->staff('recepcion2.cusco@luxstay.com')->update(['is_active' => false]);

        $this->withHeader('User-Agent', self::DESKTOP_UA)
            ->post('/login', ['email' => 'recepcion2.cusco@luxstay.com', 'password' => 'LuxStay2026!'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_logout_invalidates_session_and_protected_pages_send_no_store(): void
    {
        $this->withHeader('User-Agent', self::DESKTOP_UA)
            ->post('/login', ['email' => 'recepcion.cusco@luxstay.com', 'password' => 'LuxStay2026!']);

        $page = $this->get('/recepcion')->assertOk();
        $this->assertStringContainsString('no-store', (string) $page->headers->get('Cache-Control'));

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();

        $afterLogout = $this->get('/recepcion');
        $afterLogout->assertRedirect('/login');
        $this->get('/api/sync-fingerprint')->assertRedirect('/login');
    }
}
