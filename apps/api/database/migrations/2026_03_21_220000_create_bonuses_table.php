<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bonuses', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 191)->unique();
            $table->string('name', 191);
            $table->text('description')->nullable();
            $table->string('type', 64);
            $table->string('status', 32);

            $table->foreignId('currency_id')->nullable()->constrained('currencies')->nullOnDelete();

            $table->unsignedBigInteger('amount_minor')->nullable();
            $table->decimal('percentage', 7, 2)->nullable();
            $table->unsignedBigInteger('max_bonus_amount_minor')->nullable();
            $table->unsignedBigInteger('min_deposit_amount_minor')->nullable();
            $table->decimal('wagering_multiplier', 8, 2)->nullable();
            $table->unsignedInteger('validity_hours')->nullable();

            $table->json('bonus_config_json')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'type']);
            $table->index('currency_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bonuses');
    }
};
