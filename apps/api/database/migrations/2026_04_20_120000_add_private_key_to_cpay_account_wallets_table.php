<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cpay_account_wallets', function (Blueprint $table): void {
            $table->text('private_key')->nullable()->after('address');
        });
    }

    public function down(): void
    {
        Schema::table('cpay_account_wallets', function (Blueprint $table): void {
            $table->dropColumn('private_key');
        });
    }
};
