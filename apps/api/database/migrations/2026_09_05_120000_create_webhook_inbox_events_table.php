<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_inbox_events', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 64);
            $table->string('deduplication_key', 64);
            $table->string('external_event_id', 191);
            $table->string('event_type', 64);
            $table->string('external_wallet_id', 191);
            $table->string('provider_transaction_id', 191)->nullable();
            $table->string('status', 32)->default('pending');
            $table->unsignedInteger('receipt_count')->default(1);
            $table->unsignedInteger('processing_attempts')->default(0);
            $table->json('payload');
            $table->json('result')->nullable();
            $table->text('last_error')->nullable();
            $table->ipAddress('source_ip')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('first_received_at');
            $table->timestamp('last_received_at');
            $table->timestamp('processing_started_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'deduplication_key']);
            $table->index(['provider', 'status']);
            $table->index(['provider', 'external_event_id']);
            $table->index(['provider', 'external_wallet_id']);
            $table->index('provider_transaction_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_inbox_events');
    }
};
