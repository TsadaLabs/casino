<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('provider_currency_routes', function (Blueprint $table): void {
            $table->string('cpay_currency_id', 64)->nullable()->after('provider_currency_code');
            $table->index('cpay_currency_id');
        });
    }

    public function down(): void
    {
        Schema::table('provider_currency_routes', function (Blueprint $table): void {
            $table->dropIndex(['cpay_currency_id']);
            $table->dropColumn('cpay_currency_id');
        });
    }
};
