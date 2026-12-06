<?php

use App\Support\Bonus\BonusType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('bonuses')
            ->whereIn('type', ['welcome', 'reload', 'vip'])
            ->update(['type' => BonusType::DEPOSIT]);

        DB::table('bonuses')
            ->where('type', 'manual')
            ->update(['type' => BonusType::NO_DEPOSIT]);
    }

    public function down(): void
    {
        // Irreversible data normalization to the reduced bonus type set.
    }
};
