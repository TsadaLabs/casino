<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_currency_routes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->constrained()->restrictOnDelete();
            $table->foreignId('currency_id')->constrained()->restrictOnDelete();
            $table->string('provider_currency_code', 64);
            $table->string('network_code', 64);
            $table->string('network_label', 128)->nullable();
            $table->string('direction', 16)->default('both');
            $table->boolean('is_active')->default(true);
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->unique([
                'provider_id',
                'currency_id',
                'provider_currency_code',
                'network_code',
                'direction',
            ], 'provider_currency_routes_unique');
            $table->index(['provider_id', 'is_active']);
            $table->index(['currency_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_currency_routes');
    }
};
