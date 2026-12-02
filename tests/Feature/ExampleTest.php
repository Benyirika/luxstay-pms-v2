<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_root_redirects_to_public_booking_portal(): void
    {
        $response = $this->get('/');

        $response->assertStatus(302)
                 ->assertRedirect('/reservar');
    }

    public function test_public_booking_and_login_return_200(): void
    {
        $this->get('/reservar')->assertStatus(200);
        $this->get('/login')->assertStatus(200);
    }
}