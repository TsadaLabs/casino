<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('bets', 'has_unknown_transaction_types')) {
            return;
        }

        Schema::table('bets', function (Blueprint $table): void {
            $table->dropColumn('has_unknown_transaction_types');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('bets', 'has_unknown_transaction_types')) {
            return;
        }

        Schema::table('bets', function (Blueprint $table): void {
            $table->boolean('has_unknown_transaction_types')->default(false)->after('has_final_flag');
        });
    }
};
