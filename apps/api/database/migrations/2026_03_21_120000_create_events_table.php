<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table): void {
            $table->id();
            $table->uuid('event_id')->unique();
            $table->string('event_type', 128)->index();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('timestamp')->index();
            $table->json('event_details')->nullable();
            $table->string('incident_id', 191)->nullable()->index();
            $table->string('error_code', 64)->nullable()->index();
            $table->string('provider_name', 64)->nullable()->index();
            $table->string('source', 128)->nullable()->index();
            $table->timestamps();

            $table->index(['event_type', 'timestamp']);
            $table->index(['incident_id', 'timestamp']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('events');
    }
};
