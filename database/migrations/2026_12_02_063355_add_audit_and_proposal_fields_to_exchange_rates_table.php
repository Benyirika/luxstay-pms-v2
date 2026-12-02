<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('exchange_rates', function (Blueprint $table) {
            $table->string('source', 40)->default('manual')->after('sell_rate'); // sunat_api, manual
            $table->decimal('sunat_buy_ref', 8, 4)->nullable()->after('source');
            $table->decimal('sunat_sell_ref', 8, 4)->nullable()->after('sunat_buy_ref');
            $table->text('justification')->nullable()->after('sunat_sell_ref');
            $table->enum('status', ['approved', 'rejected'])->default('approved')->after('justification');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('google_id')->nullable()->unique()->after('email');
        });

        // Ampliar enum de Libro de Reclamaciones para soportar consulta, queja y reclamo
        \Illuminate\Support\Facades\DB::statement("ALTER TABLE complaints_book MODIFY COLUMN record_type ENUM('reclamo', 'queja', 'consulta') NOT NULL");
    }

    public function down(): void
    {
        Schema::table('exchange_rates', function (Blueprint $table) {
            $table->dropColumn(['source', 'sunat_buy_ref', 'sunat_sell_ref', 'justification', 'status']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('google_id');
        });
    }
};