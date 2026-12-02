<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('complaints_book') && !Schema::hasColumn('complaints_book', 'consumer_address')) {
            Schema::table('complaints_book', function (Blueprint $table) {
                $table->string('consumer_address', 250)->nullable()->after('consumer_phone');
                $table->boolean('is_minor')->default(false)->after('consumer_address');
                $table->string('guardian_name', 150)->nullable()->after('is_minor');
                $table->string('guardian_address', 250)->nullable()->after('guardian_name');
                $table->string('guardian_phone', 30)->nullable()->after('guardian_address');
                $table->string('guardian_email', 120)->nullable()->after('guardian_phone');
                $table->string('contracted_good_type', 30)->default('servicio')->after('record_type');
                $table->string('contracted_good_description', 250)->nullable()->after('contracted_good_type');
                $table->decimal('claimed_amount_pen', 10, 2)->default(0)->after('contracted_good_description');
                $table->timestamp('response_deadline_at')->nullable()->after('status');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('complaints_book') && Schema::hasColumn('complaints_book', 'consumer_address')) {
            Schema::table('complaints_book', function (Blueprint $table) {
                $table->dropColumn([
                    'consumer_address',
                    'is_minor',
                    'guardian_name',
                    'guardian_address',
                    'guardian_phone',
                    'guardian_email',
                    'contracted_good_type',
                    'contracted_good_description',
                    'claimed_amount_pen',
                    'response_deadline_at',
                ]);
            });
        }
    }
};