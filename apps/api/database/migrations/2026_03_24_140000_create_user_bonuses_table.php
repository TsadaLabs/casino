<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_bonuses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bonus_id')->constrained()->restrictOnDelete();
            $table->foreignId('currency_id')->constrained()->restrictOnDelete();
            $table->string('status', 32);
            $table->string('source_type', 32)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->unsignedBigInteger('bonus_amount_minor')->default(0);
            $table->unsignedBigInteger('bonus_balance_minor')->default(0);
            $table->unsignedBigInteger('locked_winnings_minor')->default(0);
            $table->decimal('wagering_multiplier', 8, 2)->nullable();
            $table->unsignedBigInteger('wagering_required_minor')->default(0);
            $table->unsignedBigInteger('wagering_completed_minor')->default(0);
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->json('snapshot_json')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'currency_id', 'status']);
            $table->index('bonus_id');
            $table->index('expires_at');
            $table->index(['source_type', 'source_id']);
        });

        DB::statement("create unique index user_bonuses_active_user_currency_unique on user_bonuses (user_id, currency_id) where status = 'active'");
    }

    public function down(): void
    {
        DB::statement('drop index if exists user_bonuses_active_user_currency_unique');
        Schema::dropIfExists('user_bonuses');
    }
};
