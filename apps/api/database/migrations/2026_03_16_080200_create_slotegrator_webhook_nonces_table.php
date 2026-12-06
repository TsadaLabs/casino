<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'slotegrator';

    public function up(): void
    {
        Schema::create('slotegrator_nonces', function (Blueprint $table): void {
            $table->id();
            $table->string('merchant_id', 191);
            $table->string('nonce', 191);
            $table->string('action', 32)->nullable()->index();
            $table->timestamp('received_at');
            $table->timestamps();

            $table->unique(['merchant_id', 'nonce'], 'slotegrator_nonces_merchant_nonce_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('slotegrator_nonces');
    }
};
