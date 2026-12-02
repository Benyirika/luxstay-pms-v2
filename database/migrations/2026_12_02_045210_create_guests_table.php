<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('guests', function (Blueprint $table) {
            $table->id();
            $table->enum('document_type', ['DNI', 'PASAPORTE', 'CE', 'RUC']);
            $table->string('document_number', 30);
            $table->string('full_name', 150);
            $table->string('nationality', 80);
            $table->date('birth_date')->nullable(); // Obligatorio para titular
            $table->string('phone', 30)->nullable();
            $table->string('email', 120)->nullable();
            $table->string('origin_city', 100)->nullable();      // Procedencia (titular)
            $table->string('destination_city', 100)->nullable(); // Destino (titular)
            $table->string('vehicle_plate', 20)->nullable();     // Placa si aplica (titular)
            $table->string('id_scan_private_path')->nullable();  // Ruta en storage/app/private (solo titular)
            $table->boolean('is_blacklisted')->default(false);
            $table->text('blacklist_reason')->nullable();
            $table->timestamps();

            $table->unique(['document_type', 'document_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guests');
    }
};