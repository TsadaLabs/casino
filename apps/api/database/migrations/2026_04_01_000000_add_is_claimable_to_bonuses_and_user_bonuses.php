<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bonuses', function (Blueprint $table): void {
            $table->boolean('is_claimable')->default(false)->after('completion_mode');
        });

        Schema::table('user_bonuses', function (Blueprint $table): void {
            $table->boolean('is_claimable')->default(false)->after('status');
        });

        DB::table('user_bonuses')
            ->update([
                'is_claimable' => DB::raw("coalesce((snapshot_json->>'is_claimable')::boolean, false)"),
            ]);
    }

    public function down(): void
    {
        Schema::table('user_bonuses', function (Blueprint $table): void {
            $table->dropColumn('is_claimable');
        });

        Schema::table('bonuses', function (Blueprint $table): void {
            $table->dropColumn('is_claimable');
        });
    }
};
