<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // 1. Destrozos / Daños en habitación (bloquea check-out hasta pago o acta firmada)
        Schema::create('room_damages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained('reservations')->cascadeOnDelete();
            $table->foreignId('room_id')->constrained('rooms')->restrictOnDelete();
            $table->foreignId('damage_catalog_id')->nullable()->constrained('damage_catalogs')->nullOnDelete();
            $table->string('description', 200);
            $table->text('staff_note'); // Nota obligatoria explicando el nivel de destrozo
            $table->decimal('penalty_amount_pen', 10, 2);
            $table->string('evidence_private_path')->nullable();
            $table->enum('resolution_status', ['pending', 'paid', 'signed_act'])->default('pending');
            $table->string('signed_act_private_path')->nullable(); // PNG firma SignaturePad
            $table->dateTime('resolved_at')->nullable();
            $table->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // 2. Bitácora de cambio de habitación por desperfecto
        Schema::create('room_change_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained('reservations')->cascadeOnDelete();
            $table->foreignId('from_room_id')->constrained('rooms')->restrictOnDelete();
            $table->foreignId('to_room_id')->constrained('rooms')->restrictOnDelete();
            $table->text('reason');
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // 3. Reportes de Housekeeping (limpieza, averías e insumos) y Objetos Olvidados
        Schema::create('housekeeping_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('room_id')->constrained('rooms')->cascadeOnDelete();
            $table->enum('type', ['cleaning_done', 'maintenance_issue', 'supply_request', 'lost_and_found']);
            $table->text('description');
            $table->string('photo_private_path')->nullable();
            $table->enum('status', ['open', 'in_progress', 'resolved', 'returned_to_guest'])->default('open');
            $table->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // 4. Libro de Reclamaciones Virtual (Indecopi Perú)
        Schema::create('complaints_book', function (Blueprint $table) {
            $table->id();
            $table->string('tracking_code', 25)->unique(); // Ej: REC-CUS-2026-0001
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('reservation_id')->nullable()->constrained('reservations')->nullOnDelete();
            $table->string('consumer_name', 150);
            $table->string('consumer_document', 30);
            $table->string('consumer_email', 120);
            $table->string('consumer_phone', 30)->nullable();
            $table->enum('record_type', ['reclamo', 'queja']); // Reclamo (servicio) vs Queja (atención)
            $table->text('detail');
            $table->text('consumer_request');
            $table->text('hotel_response')->nullable();
            $table->enum('status', ['pending', 'answered'])->default('pending');
            $table->dateTime('answered_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('complaints_book');
        Schema::dropIfExists('housekeeping_reports');
        Schema::dropIfExists('room_change_logs');
        Schema::dropIfExists('room_damages');
    }
};