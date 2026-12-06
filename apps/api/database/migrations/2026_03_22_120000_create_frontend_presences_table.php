<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('frontend_presences', function (Blueprint $table): void {
            $table->id();
            $table->string('presence_type', 16);
            $table->string('guest_id', 128)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->timestamp('last_seen_at');
            $table->timestamps();

            $table->unique('guest_id');
            $table->unique('user_id');
            $table->index(['presence_type', 'last_seen_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('frontend_presences');
    }
};