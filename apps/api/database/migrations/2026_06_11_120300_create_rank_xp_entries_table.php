<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rank_xp_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('rank_id')->nullable()->constrained('casino_ranks')->nullOnDelete();
            $table->foreignId('currency_id')->nullable()->constrained('currencies')->nullOnDelete();
            $table->foreignId('bet_id')->nullable()->unique()->constrained('bets')->cascadeOnDelete();
            $table->string('source_type', 64)->index();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->unsignedBigInteger('xp_delta')->default(0);
            $table->unsignedBigInteger('awarded_wager_minor')->default(0);
            $table->decimal('xp_per_major_unit', 18, 6)->default(1);
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->unique(['source_type', 'source_id'], 'rank_xp_entries_source_unique');
            $table->index(['user_id', 'id'], 'rank_xp_entries_user_id_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rank_xp_entries');
    }
};
