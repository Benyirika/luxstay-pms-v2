<?php

namespace Tests;

use App\Domain\Hotel\Models\Branch;
use App\Domain\Hotel\Models\Room;
use App\Domain\Hotel\Models\RoomType;
use App\Domain\Reservations\Models\Guest;
use App\Domain\Reservations\Models\Reservation;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    public const DESKTOP_UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';

    public const ANDROID_UA = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Mobile Safari/537.36';

    public const IPHONE_UA = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1';

    /**
     * Carga sedes, 72 habitaciones, roles, 10 usuarios operativos, tipos de cambio y catálogos
     * (el seeder es idempotente) y simula la API SUNAT para no depender de la red.
     */
    protected function seedLuxStay(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'api.apis.net.pe/*' => Http::response(['compra' => 3.745, 'venta' => 3.752, 'fecha' => now()->toDateString()]),
            'open.er-api.com/*' => Http::response(['rates' => ['PEN' => 3.75]]),
        ]);

        $this->seed(DatabaseSeeder::class);
    }

    protected function staff(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    protected function branch(string $code): Branch
    {
        return Branch::where('code', $code)->firstOrFail();
    }

    protected function roomType(string $slug): RoomType
    {
        return RoomType::where('slug', $slug)->firstOrFail();
    }

    protected function availableRoom(Branch $branch, RoomType $type, array $exceptIds = []): Room
    {
        return Room::where('branch_id', $branch->id)
            ->where('room_type_id', $type->id)
            ->where('status', 'available')
            ->whereNotIn('id', $exceptIds)
            ->orderBy('room_number')
            ->firstOrFail();
    }

    /**
     * Crea una reserva directa en base de datos para probar flujos posteriores a la creación.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function makeReservation(Branch $branch, RoomType $type, array $overrides = []): Reservation
    {
        $guest = Guest::create([
            'document_type'   => 'DNI',
            'document_number' => (string) random_int(10000000, 99999999),
            'full_name'       => 'Huésped de Prueba '.Str::random(4),
            'nationality'     => 'Peruana',
            'birth_date'      => '1990-05-10',
            'email'           => Str::random(6).'@example.com',
            'origin_city'     => 'Lima',
            'destination_city'=> 'Cusco',
        ]);

        $checkIn = $overrides['check_in_at'] ?? now()->addDay()->setTime(14, 0);
        $checkOut = $overrides['check_out_at'] ?? $checkIn->copy()->addDays(2)->setTime(11, 0);
        $nights = max(1, (int) $checkIn->copy()->startOfDay()->diffInDays($checkOut->copy()->startOfDay()));
        $subtotal = round((float) $type->base_price_pen * $nights, 2);

        $reservation = Reservation::create(array_merge([
            'code'              => 'LUX-TEST-'.strtoupper(Str::random(6)),
            'branch_id'         => $branch->id,
            'room_type_id'      => $type->id,
            'primary_guest_id'  => $guest->id,
            'source'            => 'reception',
            'check_in_at'       => $checkIn,
            'check_out_at'      => $checkOut,
            'adults_count'      => 1,
            'children_count'    => 0,
            'status'            => 'confirmed',
            'room_subtotal_pen' => $subtotal,
            'grand_total_pen'   => $subtotal,
        ], $overrides));

        $reservation->guests()->attach($guest->id, ['role' => 'primary', 'entered_at' => $checkIn, 'exited_at' => $checkOut]);

        return $reservation;
    }
}
