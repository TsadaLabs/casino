<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE bets DROP CONSTRAINT IF EXISTS bets_provider_id_aggregation_key_unique');
        DB::statement('DROP INDEX IF EXISTS bets_provider_id_aggregation_key_unique');

        if (! Schema::hasColumn('bets', 'aggregation_source')) {
            return;
        }

        Schema::table('bets', function (Blueprint $table): void {
            $table->dropColumn(['aggregation_source', 'aggregation_key']);
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('bets', 'aggregation_source')) {
            return;
        }

        Schema::table('bets', function (Blueprint $table): void {
            $table->string('aggregation_source', 64)->default('session_game_player_fallback')->after('provider_id');
            $table->string('aggregation_key', 255)->default('legacy')->after('aggregation_source');
        });

        DB::statement("UPDATE bets SET aggregation_key = CONCAT('legacy:', id), aggregation_source = 'session_game_player_fallback' WHERE aggregation_key = 'legacy'");
        DB::statement('ALTER TABLE bets ADD CONSTRAINT bets_provider_id_aggregation_key_unique UNIQUE (provider_id, aggregation_key)');
    }
};
