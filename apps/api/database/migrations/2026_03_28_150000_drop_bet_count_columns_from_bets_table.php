<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('bets', 'transaction_count')) {
            return;
        }

        Schema::table('bets', function (Blueprint $table): void {
            $table->dropColumn([
                'transaction_count',
                'bet_count',
                'win_count',
                'refund_count',
                'rollback_count',
            ]);
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('bets', 'transaction_count')) {
            return;
        }

        Schema::table('bets', function (Blueprint $table): void {
            $table->unsignedBigInteger('transaction_count')->default(0)->after('close_reason');
            $table->unsignedBigInteger('bet_count')->default(0)->after('transaction_count');
            $table->unsignedBigInteger('win_count')->default(0)->after('bet_count');
            $table->unsignedBigInteger('refund_count')->default(0)->after('win_count');
            $table->unsignedBigInteger('rollback_count')->default(0)->after('refund_count');
        });
    }
};
