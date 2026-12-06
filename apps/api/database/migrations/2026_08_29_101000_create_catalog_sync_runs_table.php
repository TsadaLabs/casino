<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_sync_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('provider_id')->constrained()->cascadeOnDelete();
            $table->string('status', 32)->index();
            $table->string('mode', 32)->default('incremental');
            $table->unsignedInteger('per_page')->default(250);
            $table->unsignedBigInteger('processed_items')->default(0);
            $table->unsignedBigInteger('total_items')->default(0);
            $table->unsignedBigInteger('failed_items')->default(0);
            $table->text('snapshot_cursor')->nullable();
            $table->text('committed_cursor')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('heartbeat_at')->nullable();
            $table->text('last_error')->nullable();
            $table->jsonb('meta')->nullable();
            $table->timestamps();

            $table->index(['provider_id', 'status']);
            $table->index(['provider_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_sync_runs');
    }
};
