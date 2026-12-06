<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::dropIfExists('frontend_presences');
    }

    public function down(): void
    {
        Schema::create('frontend_presences', function (Blueprint $table): void {
            $table->id();
            $table->string('session_id')->unique();
            $table->string('presence_type');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('guest_id')->nullable();
            $table->timestamp('last_seen_at');
            $table->timestamp('left_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['presence_type', 'last_seen_at']);
            $table->index(['presence_type', 'left_at']);
        });
    }
};
