<?php

use App\Support\Bonus\BonusPolicy;
use App\Support\Bonus\BonusType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bonuses', function (Blueprint $table): void {
            $table->string('wallet_mode', 64)->nullable()->after('validity_hours');
            $table->string('bonus_mode', 64)->nullable()->after('wallet_mode');
            $table->string('win_mode', 64)->nullable()->after('bonus_mode');
            $table->string('completion_mode', 128)->nullable()->after('win_mode');
        });

        DB::table('bonuses')
            ->where('type', BonusType::NO_DEPOSIT)
            ->update(BonusPolicy::defaultsForType(BonusType::NO_DEPOSIT));
    }

    public function down(): void
    {
        Schema::table('bonuses', function (Blueprint $table): void {
            $table->dropColumn([
                'wallet_mode',
                'bonus_mode',
                'win_mode',
                'completion_mode',
            ]);
        });
    }
};
