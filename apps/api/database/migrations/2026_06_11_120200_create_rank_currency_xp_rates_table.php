<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rank_currency_xp_rates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('currency_id')->unique()->constrained('currencies')->cascadeOnDelete();
            $table->decimal('xp_per_major_unit', 18, 6)->default(1);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rank_currency_xp_rates');
    }
};
