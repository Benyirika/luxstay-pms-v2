<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('extra_services', function (Blueprint $table) {
            $table->string('limit_type', 30)->default('fixed')->after('price_pen'); // fixed | per_night | per_guest_night
            $table->unsignedInteger('max_quantity')->default(5)->after('limit_type');
        });

        // Configurar topes inteligentes por defecto en los servicios existentes
        DB::table('extra_services')->where('name', 'like', '%Cochera%')->update(['limit_type' => 'per_night', 'max_quantity' => 1]);
        DB::table('extra_services')->where('name', 'like', '%Late Check%')->update(['limit_type' => 'fixed', 'max_quantity' => 1]);
        DB::table('extra_services')->where('name', 'like', '%Aeropuerto%')->orWhere('name', 'like', '%Traslado%')->update(['limit_type' => 'fixed', 'max_quantity' => 2]);
        DB::table('extra_services')->where('name', 'like', '%Desayuno%')->update(['limit_type' => 'per_guest_night', 'max_quantity' => 1]);
    }

    public function down(): void
    {
        Schema::table('extra_services', function (Blueprint $table) {
            $table->dropColumn(['limit_type', 'max_quantity']);
        });
    }
};