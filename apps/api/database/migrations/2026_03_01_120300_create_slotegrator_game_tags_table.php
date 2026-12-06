<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'slotegrator';

    public function up(): void
    {
        Schema::connection($this->connection)->create('slotegrator_game_tags', function (Blueprint $table) {
            $table->id();
            $table->string('game_uuid');
            $table->string('code');
            $table->string('label')->nullable();
            $table->json('category')->nullable();
            $table->string('source_payload_hash', 64)->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['game_uuid', 'code']);
            $table->index('game_uuid');
            $table->index('synced_at');
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('slotegrator_game_tags');
    }
};
