<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('room_type_id')->constrained('room_types')->restrictOnDelete();
            $table->string('room_number', 15);
            $table->unsignedTinyInteger('floor')->default(1);
            $table->enum('status', [
                'available',    // Libre y limpia
                'occupied',     // Ocupada con huésped activo
                'dirty',        // Sucia (pendiente Housekeeping)
                'maintenance',  // En mantenimiento técnico
                'blocked'       // Bloqueada por destrozo / incidencia grave
            ])->default('available');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'room_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rooms');
    }
};