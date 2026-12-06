<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('visitors', function (Blueprint $table): void {
            $table->id();
            $table->uuid('visitor_id')->unique();
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->text('first_user_agent')->nullable();
            $table->string('first_ip', 64)->nullable();
            $table->string('first_country', 2)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visitors');
    }
};