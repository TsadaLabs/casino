<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'slotegrator';

    public function up(): void
    {
        Schema::connection($this->connection)->create('slotegrator_tags', function (Blueprint $table): void {
            $table->id();
            $table->string('code')->unique();
            $table->string('label')->nullable();
            $table->json('category')->nullable();
            $table->string('source_payload_hash', 64)->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->index('synced_at');
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('slotegrator_tags');
    }
};
