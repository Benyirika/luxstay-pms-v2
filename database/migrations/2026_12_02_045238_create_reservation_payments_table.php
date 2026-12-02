<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('reservation_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained('reservations')->cascadeOnDelete();
            $table->unsignedTinyInteger('payer_slot'); // 1, 2 o 3 (Regla: máx 3 pagos/pagadores)
            $table->string('payer_name', 120)->nullable();
            $table->enum('payment_method', ['cash', 'card', 'transfer']);
            $table->enum('currency', ['PEN', 'USD', 'EUR']);
            $table->decimal('amount_original', 10, 2);   // Monto neto aplicado en la moneda elegida
            $table->decimal('cash_tendered', 10, 2)->nullable(); // Efectivo entregado si hubo vuelto
            $table->enum('change_currency', ['PEN', 'USD', 'EUR'])->nullable();
            $table->decimal('change_amount', 10, 2)->default(0);
            $table->decimal('exchange_rate_used', 8, 4)->default(1.0000);
            $table->decimal('amount_pen', 10, 2);        // Equivalente auditado en Soles
            $table->boolean('is_advance')->default(false);
            $table->string('reference_code', 60)->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reservation_payments');
    }
};