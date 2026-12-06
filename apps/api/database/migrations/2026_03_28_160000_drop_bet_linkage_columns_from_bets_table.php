<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('DROP INDEX IF EXISTS bets_round_id_index');
        DB::statement('DROP INDEX IF EXISTS bets_provider_round_id_index');

        if (! Schema::hasColumn('bets', 'provider_entity')) {
            return;
        }

        Schema::table('bets', function (Blueprint $table): void {
            $table->dropColumn([
                'provider_entity',
                'round_id',
                'provider_round_id',
                'bet_transaction_id',
            ]);
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('bets', 'provider_entity')) {
            return;
        }

        Schema::table('bets', function (Blueprint $table): void {
            $table->string('provider_entity', 64)->default('game_transaction')->after('provider_id');
            $table->string('round_id', 191)->nullable()->after('session_id');
            $table->string('provider_round_id', 191)->nullable()->after('round_id');
            $table->string('bet_transaction_id', 191)->nullable()->after('provider_round_id');
        });

        DB::statement('CREATE INDEX IF NOT EXISTS bets_round_id_index ON bets (round_id)');
        DB::statement('CREATE INDEX IF NOT EXISTS bets_provider_round_id_index ON bets (provider_round_id)');
    }
};
