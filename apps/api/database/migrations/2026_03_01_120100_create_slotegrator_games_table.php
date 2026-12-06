<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'slotegrator';

    public function up(): void
    {
        Schema::connection($this->connection)->create('slotegrator_games', function (Blueprint $table) {
            $table->id();
            $table->string('uuid')->unique();
            $table->string('name');
            $table->string('image')->nullable();
            $table->string('type')->nullable();
            $table->string('provider')->nullable();
            $table->string('technology')->nullable();
            $table->boolean('has_lobby')->default(false);
            $table->boolean('is_mobile')->default(false);
            $table->boolean('has_freespins')->default(false);
            $table->boolean('has_tables')->default(false);
            $table->boolean('freespin_valid_until_full_day')->default(false);
            $table->string('label')->nullable();
            $table->json('parameters')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('source_payload_hash', 64)->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->index('provider');
            $table->index('type');
            $table->index('is_active');
            $table->index('synced_at');
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('slotegrator_games');
    }
};
