<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'slotegrator';

    public function up(): void
    {
        Schema::connection($this->connection)->create('slotegrator_game_images', function (Blueprint $table) {
            $table->id();
            $table->string('game_uuid');
            $table->string('name');
            $table->string('file')->nullable();
            $table->string('url');
            $table->string('type')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('source_payload_hash', 64)->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['game_uuid', 'url']);
            $table->index('game_uuid');
            $table->index('synced_at');
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('slotegrator_game_images');
    }
};
