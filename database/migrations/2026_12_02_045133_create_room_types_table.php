<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('room_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80); // Simple, Doble, Matrimonial, Triple, Cuádruple, Suite
            $table->string('slug', 80)->unique();
            $table->text('description')->nullable();
            $table->unsignedTinyInteger('max_adults'); // 1, 2, 3, 4
            $table->unsignedTinyInteger('max_children')->default(1); // Regla: máx 1 niño adicional
            $table->decimal('base_price_pen', 10, 2); // Tarifa base por noche en Soles
            $table->string('image_path')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('room_types');
    }
};