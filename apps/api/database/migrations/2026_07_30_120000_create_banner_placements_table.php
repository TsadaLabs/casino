<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('banner_placements', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 191)->unique();
            $table->string('label', 255);
            $table->boolean('is_active')->default(true)->index();
            $table->boolean('include_in_bootstrap')->default(false)->index();
            $table->unsignedInteger('max_items')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('banner_placements');
    }
};
