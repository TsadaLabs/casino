<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'slotegrator';

    public function up(): void
    {
        Schema::create('slotegrator_rollback_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('slotegrator_webhook_transaction_id')
                ->constrained('slotegrator_transactions')
                ->cascadeOnDelete();
            $table->string('provider_transaction_id', 191)->index();
            $table->string('action', 32)->index();
            $table->string('transaction_type', 64)->nullable();
            $table->string('raw_amount', 64)->nullable();
            $table->bigInteger('amount_minor')->nullable();
            $table->unsignedBigInteger('wallet_transaction_id')->nullable()->index();
            $table->unsignedBigInteger('ledger_entry_id')->nullable()->index();
            $table->string('integrator_transaction_id', 191)->nullable();
            $table->string('status', 32)->index();
            $table->json('payload')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['slotegrator_webhook_transaction_id', 'provider_transaction_id'],
                'slotegrator_rollback_items_parent_provider_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('slotegrator_rollback_items');
    }
};
