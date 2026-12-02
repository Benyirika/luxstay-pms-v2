<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('damage_catalogs', function (Blueprint $table) {
            $table->id();
            $table->string('item_name', 120);
            $table->decimal('suggested_penalty_pen', 10, 2);
            $table->boolean('allow_custom_amount')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('damage_catalogs');
    }
};