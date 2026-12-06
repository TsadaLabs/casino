<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rules', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 191);
            $table->string('code', 191)->unique();
            $table->text('description')->nullable();
            $table->string('entity_type', 64)->default('user')->index();
            $table->string('trigger_type', 64)->default('event')->index();
            $table->string('event_type', 128)->nullable()->index();
            $table->json('conditions_json');
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedInteger('priority')->default(100)->index();
            $table->unsignedInteger('cooldown_seconds')->default(0);
            $table->string('outcome_type', 64)->nullable();
            $table->json('outcome_payload_json')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['trigger_type', 'event_type', 'is_active', 'priority']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rules');
    }
};
