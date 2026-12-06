<?php

use App\Models\Wallet;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('wallets', 'type') || !Schema::hasColumn('wallets', 'balance_minor')) {
            return;
        }

        DB::table('wallets')
            ->whereNull('type')
            ->orWhere('type', '')
            ->update([
                'type' => Wallet::TYPE_FUNDS,
            ]);

        DB::table('wallets')
            ->whereNull('balance_minor')
            ->update([
                'balance_minor' => 0,
            ]);
    }

    public function down(): void
    {
    }
};
