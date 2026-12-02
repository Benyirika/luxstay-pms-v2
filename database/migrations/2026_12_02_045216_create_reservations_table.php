<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique(); // Ej: LUX-2026-00001
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('room_type_id')->constrained('room_types')->restrictOnDelete();
            $table->foreignId('room_id')->nullable()->constrained('rooms')->nullOnDelete();
            $table->foreignId('primary_guest_id')->constrained('guests')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();

            $table->enum('source', ['web', 'reception'])->default('reception');
            $table->dateTime('check_in_at');
            $table->dateTime('check_out_at');
            $table->dateTime('actual_check_in_at')->nullable();
            $table->dateTime('actual_check_out_at')->nullable();

            $table->unsignedTinyInteger('adults_count')->default(1);
            $table->unsignedTinyInteger('children_count')->default(0); // Máx 1

            $table->enum('status', [
                'pending_confirmation', // Pre-reserva web
                'confirmed',            // Confirmada
                'checked_in',           // Huésped en habitación
                'checked_out',          // Salida completada
                'cancelled',            // Cancelada
                'no_show'               // No se presentó
            ])->default('confirmed');

            // Totales normalizados siempre en Soles (PEN)
            $table->decimal('room_subtotal_pen', 10, 2);
            $table->decimal('extras_total_pen', 10, 2)->default(0);
            $table->decimal('damages_total_pen', 10, 2)->default(0);
            $table->decimal('penalty_amount_pen', 10, 2)->default(0);
            $table->decimal('refund_amount_pen', 10, 2)->default(0);
            $table->decimal('grand_total_pen', 10, 2);
            $table->decimal('paid_total_pen', 10, 2)->default(0);

            $table->boolean('checkout_blocked_by_damage')->default(false);
            $table->text('cancellation_reason')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reservations');
    }
};