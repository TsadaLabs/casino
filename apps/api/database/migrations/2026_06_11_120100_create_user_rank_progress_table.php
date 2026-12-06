<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_rank_progress', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->foreignId('rank_id')->nullable()->constrained('casino_ranks')->nullOnDelete();
            $table->unsignedBigInteger('lifetime_xp')->default(0)->index();
            $table->timestamp('rank_assigned_at')->nullable();
            $table->timestamps();

            $table->index(['rank_id', 'lifetime_xp'], 'user_rank_progress_rank_xp_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_rank_progress');
    }
};
