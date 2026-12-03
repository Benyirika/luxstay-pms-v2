<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('exchange_rates', function (Blueprint $table) {
            if (!Schema::hasColumn('exchange_rates', 'source')) {
                $table->string('source', 30)->default('manual')->after('sell_rate');
            }
            if (!Schema::hasColumn('exchange_rates', 'sunat_buy_ref')) {
                $table->decimal('sunat_buy_ref', 8, 4)->nullable()->after('source');
            }
            if (!Schema::hasColumn('exchange_rates', 'sunat_sell_ref')) {
                $table->decimal('sunat_sell_ref', 8, 4)->nullable()->after('sunat_buy_ref');
            }
            if (!Schema::hasColumn('exchange_rates', 'justification')) {
                $table->string('justification', 500)->nullable()->after('sunat_sell_ref');
            }
            if (!Schema::hasColumn('exchange_rates', 'status')) {
                $table->string('status', 20)->default('approved')->after('justification');
            }
        });

        try {
            Schema::table('exchange_rates', function (Blueprint $table) {
                $table->dropUnique(['currency', 'effective_date']);
            });
        } catch (\Throwable $e) {
            // El índice ya fue eliminado previamente
        }
    }

    public function down(): void
    {
        Schema::table('exchange_rates', function (Blueprint $table) {
            $table->dropColumn([
                'source',
                'sunat_buy_ref',
                'sunat_sell_ref',
                'justification',
                'status',
            ]);
        });
    }
};