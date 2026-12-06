<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'slotegrator';

    public function up(): void
    {
        Schema::connection($this->connection)->create('slotegrator_related_games', function (Blueprint $table) {
            $table->id();
            $table->string('game_uuid');
            $table->string('related_uuid');
            $table->boolean('is_mobile')->default(false);
            $table->string('source_payload_hash', 64)->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['game_uuid', 'related_uuid']);
            $table->index('game_uuid');
            $table->index('related_uuid');
            $table->index('synced_at');
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('slotegrator_related_games');
    }
};
