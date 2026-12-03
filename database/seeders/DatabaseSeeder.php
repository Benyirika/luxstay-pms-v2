<?php

namespace Database\Seeders;

use App\Domain\Finance\Models\ExchangeRate;
use App\Domain\Hotel\Models\Branch;
use App\Domain\Hotel\Models\ExtraService;
use App\Domain\Hotel\Models\Room;
use App\Domain\Hotel\Models\RoomType;
use App\Domain\Incidents\Models\DamageCatalog;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // 1. Roles del sistema (incluye rol cliente para Portal Web)
        $adminRole  = Role::firstOrCreate(['name' => 'admin']);
        $recepRole  = Role::firstOrCreate(['name' => 'recepcion']);
        $hkRole     = Role::firstOrCreate(['name' => 'housekeeping']);
        $clientRole = Role::firstOrCreate(['name' => 'cliente']);

        // 2. Sedes Originales LuxStay (Cusco Centro Histórico, Písac, Ollantaytambo)
        $cusco = Branch::updateOrCreate(['code' => 'CUS'], [
            'name' => 'LuxStay Cusco Centro Histórico',
            'city' => 'Cusco',
            'address' => 'Av. El Sol 458, Centro Histórico, Cusco',
            'phone' => '+51 84 224510',
            'is_active' => true,
        ]);

        $pisac = Branch::updateOrCreate(['code' => 'PIS'], [
            'name' => 'LuxStay Písac Valle Sagrado',
            'city' => 'Písac',
            'address' => 'Calle Intihuatana 112, Písac, Calca',
            'phone' => '+51 84 203190',
            'is_active' => true,
        ]);

        $ollantaytambo = Branch::updateOrCreate(['code' => 'OLL'], [
            'name' => 'LuxStay Ollantaytambo',
            'city' => 'Ollantaytambo',
            'address' => 'Av. Ferrocarril s/n, Ollantaytambo, Urubamba',
            'phone' => '+51 84 204180',
            'is_active' => true,
        ]);

        // 3. Tipos de Habitación (Capacidades estrictas + máx 1 niño)
        $types = [
            ['name' => 'Simple Ejecutiva', 'slug' => 'simple', 'max_adults' => 1, 'max_children' => 1, 'base_price_pen' => 140.00, 'description' => 'Cama de plaza y media, escritorio, Wi-Fi fibra y baño privado.'],
            ['name' => 'Doble Twin', 'slug' => 'doble-twin', 'max_adults' => 2, 'max_children' => 1, 'base_price_pen' => 220.00, 'description' => 'Dos camas individuales ortopédicas, TV Smart 50" y calefacción.'],
            ['name' => 'Matrimonial Superior', 'slug' => 'matrimonial', 'max_adults' => 2, 'max_children' => 1, 'base_price_pen' => 240.00, 'description' => 'Cama Queen, vista panorámica y minibar equipado.'],
            ['name' => 'Triple Familiar', 'slug' => 'triple', 'max_adults' => 3, 'max_children' => 1, 'base_price_pen' => 310.00, 'description' => 'Tres camas individuales o una Queen + una individual, espacio amplio.'],
            ['name' => 'Cuádruple Grupal', 'slug' => 'cuadruple', 'max_adults' => 4, 'max_children' => 1, 'base_price_pen' => 390.00, 'description' => 'Ideal para familias o grupos de amigos, doble ambiente.'],
            ['name' => 'Suite LuxStay', 'slug' => 'suite', 'max_adults' => 2, 'max_children' => 1, 'base_price_pen' => 480.00, 'description' => 'Cama King, sala privada, jacuzzi y desayuno gourmet incluido.'],
        ];

        $typeModels = [];
        foreach ($types as $t) {
            $typeModels[$t['slug']] = RoomType::firstOrCreate(['slug' => $t['slug']], $t);
        }

        // 4. 72 Habitaciones (24 por sede en 3 pisos)
        $layout = [
            1 => ['simple', 'simple', 'doble-twin', 'doble-twin', 'matrimonial', 'matrimonial', 'triple', 'cuadruple'],
            2 => ['simple', 'doble-twin', 'doble-twin', 'matrimonial', 'matrimonial', 'triple', 'triple', 'cuadruple'],
            3 => ['matrimonial', 'matrimonial', 'triple', 'triple', 'cuadruple', 'cuadruple', 'suite', 'suite'],
        ];

        foreach ([$cusco, $pisac, $ollantaytambo] as $branch) {
            foreach ($layout as $floor => $slugs) {
                foreach ($slugs as $idx => $slug) {
                    $roomNumber = ($floor * 100) + ($idx + 1);
                    Room::firstOrCreate(
                        ['branch_id' => $branch->id, 'room_number' => (string) $roomNumber],
                        [
                            'room_type_id' => $typeModels[$slug]->id,
                            'floor' => $floor,
                            'status' => 'available',
                        ]
                    );
                }
            }
        }

        // 5. Usuarios Operativos (10 cuentas)
        $admin = User::updateOrCreate(['email' => 'admin@luxstay.com'], [
            'branch_id' => null,
            'name' => 'Daniel Prado (Admin General)',
            'document_number' => '72458910',
            'password' => Hash::make('LuxStay2026!'),
            'is_active' => true,
        ]);
        $admin->syncRoles([$adminRole]);

        $staff = [
            ['email' => 'recepcion.cusco@luxstay.com', 'name' => 'Recepción Cusco', 'branch' => $cusco->id, 'role' => $recepRole, 'doc' => '45128963'],
            ['email' => 'recepcion2.cusco@luxstay.com', 'name' => 'Turno Noche Cusco', 'branch' => $cusco->id, 'role' => $recepRole, 'doc' => '46985214'],
            ['email' => 'hk.cusco@luxstay.com', 'name' => 'Housekeeping Cusco', 'branch' => $cusco->id, 'role' => $hkRole, 'doc' => '41258741'],
            ['email' => 'recepcion.pisac@luxstay.com', 'name' => 'Recepción Písac', 'branch' => $pisac->id, 'role' => $recepRole, 'doc' => '47852369'],
            ['email' => 'recepcion2.pisac@luxstay.com', 'name' => 'Turno Noche Písac', 'branch' => $pisac->id, 'role' => $recepRole, 'doc' => '48963214'],
            ['email' => 'hk.pisac@luxstay.com', 'name' => 'Housekeeping Písac', 'branch' => $pisac->id, 'role' => $hkRole, 'doc' => '42369852'],
            ['email' => 'recepcion.ollantaytambo@luxstay.com', 'name' => 'Recepción Ollantaytambo', 'branch' => $ollantaytambo->id, 'role' => $recepRole, 'doc' => '43698521'],
            ['email' => 'recepcion2.ollantaytambo@luxstay.com', 'name' => 'Turno Noche Ollantaytambo', 'branch' => $ollantaytambo->id, 'role' => $recepRole, 'doc' => '44785213'],
            ['email' => 'hk.ollantaytambo@luxstay.com', 'name' => 'Housekeeping Ollantaytambo', 'branch' => $ollantaytambo->id, 'role' => $hkRole, 'doc' => '40125896'],
        ];

        foreach ($staff as $s) {
            $u = User::updateOrCreate(['email' => $s['email']], [
                'branch_id' => $s['branch'],
                'name' => $s['name'],
                'document_number' => $s['doc'],
                'password' => Hash::make('LuxStay2026!'),
                'is_active' => true,
            ]);
            $u->syncRoles([$s['role']]);
        }

        // 6. Tipo de cambio diario (favorable al hotel)
        ExchangeRate::firstOrCreate(['currency' => 'USD', 'effective_date' => now()->toDateString()], [
            'buy_rate' => 3.7000,
            'sell_rate' => 3.8200,
            'source' => 'manual',
            'status' => 'approved',
            'justification' => 'Tasa inicial de apertura',
            'updated_by' => $admin->id,
        ]);

        ExchangeRate::firstOrCreate(['currency' => 'EUR', 'effective_date' => now()->toDateString()], [
            'buy_rate' => 4.0000,
            'sell_rate' => 4.1800,
            'source' => 'manual',
            'status' => 'approved',
            'justification' => 'Tasa inicial de apertura',
            'updated_by' => $admin->id,
        ]);

        // 7. Servicios Extra
        $services = [
            ['name' => 'Desayuno Buffet Andino', 'category' => 'gastronomia', 'price_pen' => 35.00],
            ['name' => 'Botella de Champagne & Fresas', 'category' => 'habitacion', 'price_pen' => 120.00],
            ['name' => 'Masaje Relajante con Piedras Calientes (60m)', 'category' => 'bienestar', 'price_pen' => 150.00],
            ['name' => 'Traslado Aeropuerto / Estación Privado', 'category' => 'transporte', 'price_pen' => 60.00],
            ['name' => 'Cochera Privada Vigilada (por noche)', 'category' => 'transporte', 'price_pen' => 25.00],
            ['name' => 'Late Check-out (hasta 16:00 hrs)', 'category' => 'habitacion', 'price_pen' => 80.00],
        ];
        foreach ($services as $srv) {
            ExtraService::firstOrCreate(['name' => $srv['name']], $srv);
        }

        // 8. Catálogo Base de Penalidades por Destrozos
        $damages = [
            ['item_name' => 'Televisor Smart 50" dañado / roto', 'suggested_penalty_pen' => 1400.00],
            ['item_name' => 'Juego de sábanas o edredón con manchas permanentes / quemaduras', 'suggested_penalty_pen' => 180.00],
            ['item_name' => 'Vidrio de ventana o mampara de baño roto', 'suggested_penalty_pen' => 350.00],
            ['item_name' => 'Puerta o cerradura electrónica forzada', 'suggested_penalty_pen' => 450.00],
            ['item_name' => 'Pérdida de llave / tarjeta magnética', 'suggested_penalty_pen' => 50.00],
            ['item_name' => 'Daño personalizado / Otro destrozo en habitación', 'suggested_penalty_pen' => 100.00],
        ];
        foreach ($damages as $dmg) {
            DamageCatalog::firstOrCreate(['item_name' => $dmg['item_name']], $dmg);
        }
    }
}