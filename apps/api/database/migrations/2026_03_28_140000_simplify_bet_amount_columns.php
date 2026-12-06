<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('bets', 'bet_minor')) {
            Schema::table('bets', function (Blueprint $table): void {
                $table->bigInteger('bet_minor')->default(0)->after('rollback_count');
            });
        }

        if (! Schema::hasColumn('bets', 'payout_minor')) {
            Schema::table('bets', function (Blueprint $table): void {
                $table->bigInteger('payout_minor')->default(0)->after('bet_minor');
            });
        }

        if (Schema::hasColumn('bets', 'total_bet_minor')) {
            DB::statement('UPDATE bets SET bet_minor = COALESCE(total_bet_minor, 0), payout_minor = COALESCE(total_win_minor, 0) + COALESCE(total_refund_minor, 0) + COALESCE(total_adjustment_minor, 0)');
        }

        DB::statement('CREATE INDEX IF NOT EXISTS bets_bet_minor_index ON bets (bet_minor)');
        DB::statement('CREATE INDEX IF NOT EXISTS bets_payout_minor_index ON bets (payout_minor)');

        if (Schema::hasColumn('bets', 'total_bet_minor')) {
            Schema::table('bets', function (Blueprint $table): void {
                $table->dropColumn([
                    'total_bet_minor',
                    'total_win_minor',
                    'total_refund_minor',
                    'total_adjustment_minor',
                    'net_result_minor',
                ]);
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('bets', 'total_bet_minor')) {
            Schema::table('bets', function (Blueprint $table): void {
                $table->bigInteger('total_bet_minor')->default(0)->after('rollback_count');
                $table->bigInteger('total_win_minor')->default(0)->after('total_bet_minor');
                $table->bigInteger('total_refund_minor')->default(0)->after('total_win_minor');
                $table->bigInteger('total_adjustment_minor')->default(0)->after('total_refund_minor');
                $table->bigInteger('net_result_minor')->default(0)->after('total_adjustment_minor');
            });
        }

        if (Schema::hasColumn('bets', 'bet_minor')) {
            DB::statement('UPDATE bets SET total_bet_minor = COALESCE(bet_minor, 0), total_win_minor = COALESCE(payout_minor, 0), total_refund_minor = 0, total_adjustment_minor = 0, net_result_minor = COALESCE(payout_minor, 0) - COALESCE(bet_minor, 0)');
        }

        DB::statement('CREATE INDEX IF NOT EXISTS bets_total_bet_minor_index ON bets (total_bet_minor)');
        DB::statement('CREATE INDEX IF NOT EXISTS bets_net_result_minor_index ON bets (net_result_minor)');

        DB::statement('DROP INDEX IF EXISTS bets_bet_minor_index');
        DB::statement('DROP INDEX IF EXISTS bets_payout_minor_index');

        if (Schema::hasColumn('bets', 'bet_minor')) {
            Schema::table('bets', function (Blueprint $table): void {
                $table->dropColumn(['bet_minor', 'payout_minor']);
            });
        }
    }
};
