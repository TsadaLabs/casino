<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bets')) {
            return;
        }

        Schema::table('bets', function (Blueprint $table): void {
            $table->unsignedBigInteger('session_id_int')->nullable()->after('game_id');
        });

        $rows = DB::table('bets')
            ->select(['id', 'session_id'])
            ->whereNotNull('session_id')
            ->orderBy('id')
            ->get();

        foreach ($rows as $row) {
            $rawSessionId = trim((string) ($row->session_id ?? ''));

            if ($rawSessionId === '' || ! ctype_digit($rawSessionId)) {
                continue;
            }

            $sessionId = (int) $rawSessionId;

            if ($sessionId <= 0) {
                continue;
            }

            $exists = DB::table('game_sessions')->where('id', $sessionId)->exists();

            if (! $exists) {
                continue;
            }

            DB::table('bets')
                ->where('id', $row->id)
                ->update(['session_id_int' => $sessionId]);
        }

        Schema::table('bets', function (Blueprint $table): void {
            $table->dropColumn('session_id');
        });

        Schema::table('bets', function (Blueprint $table): void {
            $table->renameColumn('session_id_int', 'session_id');
        });

        Schema::table('bets', function (Blueprint $table): void {
            $table->index('session_id');
            $table->foreign('session_id')->references('id')->on('game_sessions')->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('bets') || ! Schema::hasColumn('bets', 'session_id')) {
            return;
        }

        Schema::table('bets', function (Blueprint $table): void {
            $table->string('session_id_text', 191)->nullable()->after('game_id');
        });

        $rows = DB::table('bets')
            ->select(['id', 'session_id'])
            ->whereNotNull('session_id')
            ->orderBy('id')
            ->get();

        foreach ($rows as $row) {
            DB::table('bets')
                ->where('id', $row->id)
                ->update(['session_id_text' => (string) $row->session_id]);
        }

        Schema::table('bets', function (Blueprint $table): void {
            $table->dropForeign(['session_id']);
            $table->dropIndex(['session_id']);
            $table->dropColumn('session_id');
        });

        Schema::table('bets', function (Blueprint $table): void {
            $table->renameColumn('session_id_text', 'session_id');
            $table->index('session_id');
        });
    }
};
