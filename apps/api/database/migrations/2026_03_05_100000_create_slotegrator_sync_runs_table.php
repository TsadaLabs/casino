<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'slotegrator';

    public function up(): void
    {
        Schema::create('slotegrator_sync_runs', function (Blueprint $table): void {
            $table->id();
            $table->string('status', 32)->index();
            $table->string('mode', 32)->default('auto');
            $table->unsignedInteger('per_page')->default(50);
            $table->unsignedInteger('current_page')->default(1);
            $table->unsignedBigInteger('processed_items')->default(0);
            $table->unsignedBigInteger('total_items')->default(0);
            $table->unsignedBigInteger('failed_items')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('heartbeat_at')->nullable();
            $table->text('last_error')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('slotegrator_sync_runs');
    }
};
