<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('casino_ranks', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name', 128);
            $table->unsignedBigInteger('threshold_xp')->default(0)->index();
            $table->unsignedInteger('sort_order')->default(0)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->json('benefits')->nullable();
            $table->timestamps();

            $table->index(['is_active', 'threshold_xp', 'id'], 'casino_ranks_active_threshold_idx');
        });

        DB::table('casino_ranks')->insert([
            [
                'code' => 'bronze',
                'name' => 'Bronze',
                'threshold_xp' => 0,
                'sort_order' => 10,
                'is_active' => true,
                'benefits' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'code' => 'silver',
                'name' => 'Silver',
                'threshold_xp' => 1000,
                'sort_order' => 20,
                'is_active' => true,
                'benefits' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'code' => 'gold',
                'name' => 'Gold',
                'threshold_xp' => 5000,
                'sort_order' => 30,
                'is_active' => true,
                'benefits' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'code' => 'platinum',
                'name' => 'Platinum',
                'threshold_xp' => 15000,
                'sort_order' => 40,
                'is_active' => true,
                'benefits' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('casino_ranks');
    }
};
