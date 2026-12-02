<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('exchange_rates', function (Blueprint $table) {
            $table->id();
            $table->enum('currency', ['USD', 'EUR']);
            $table->decimal('buy_rate', 8, 4);  // Hotel compra divisa al huésped (tasa baja)
            $table->decimal('sell_rate', 8, 4); // Hotel vende divisa / da vuelto en divisa (tasa alta)
            $table->date('effective_date');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['currency', 'effective_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exchange_rates');
    }
};