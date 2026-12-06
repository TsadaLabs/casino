<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rule_executions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('rule_id')->constrained('rules')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('event_id')->nullable()->constrained('events')->nullOnDelete();
            $table->string('status', 32)->index();
            $table->timestamp('matched_at')->nullable()->index();
            $table->json('context_json')->nullable();
            $table->text('error_message')->nullable();
            $table->string('dedupe_key', 191)->nullable()->unique();
            $table->timestamps();

            $table->index(['rule_id', 'user_id', 'event_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rule_executions');
    }
};
