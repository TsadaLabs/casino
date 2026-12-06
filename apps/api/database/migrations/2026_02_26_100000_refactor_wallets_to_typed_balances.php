<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wallets', function (Blueprint $table) {
            $table->string('type', 16)->default('funds')->after('currency_id');
            $table->bigInteger('balance_minor')->default(0)->after('type');
        });

        DB::table('wallets')->update([
            'type' => 'funds',
            'balance_minor' => DB::raw('real_balance_minor'),
        ]);

        Schema::table('wallets', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'currency_id']);
        });

        DB::table('wallets')->insertUsing(
            ['user_id', 'currency_id', 'type', 'balance_minor', 'created_at', 'updated_at'],
            DB::table('wallets')
                ->where('bonus_balance_minor', '>', 0)
                ->selectRaw("user_id, currency_id, 'bonus' as type, bonus_balance_minor as balance_minor, created_at, updated_at")
        );

        Schema::table('wallets', function (Blueprint $table) {
            $table->unique(['user_id', 'currency_id', 'type']);
            $table->dropColumn(['real_balance_minor', 'bonus_balance_minor']);
        });
    }

    public function down(): void
    {
        Schema::table('wallets', function (Blueprint $table) {
            $table->bigInteger('real_balance_minor')->default(0)->after('currency_id');
            $table->bigInteger('bonus_balance_minor')->default(0)->after('real_balance_minor');
        });

        DB::table('wallets')
            ->select('user_id', 'currency_id')
            ->distinct()
            ->orderBy('user_id')
            ->orderBy('currency_id')
            ->chunk(500, function ($pairs): void {
                foreach ($pairs as $pair) {
                    $funds = DB::table('wallets')
                        ->where('user_id', $pair->user_id)
                        ->where('currency_id', $pair->currency_id)
                        ->where('type', 'funds')
                        ->value('balance_minor');

                    $bonus = DB::table('wallets')
                        ->where('user_id', $pair->user_id)
                        ->where('currency_id', $pair->currency_id)
                        ->where('type', 'bonus')
                        ->value('balance_minor');

                    DB::table('wallets')
                        ->where('user_id', $pair->user_id)
                        ->where('currency_id', $pair->currency_id)
                        ->where('type', 'funds')
                        ->update([
                            'real_balance_minor' => (int) ($funds ?? 0),
                            'bonus_balance_minor' => (int) ($bonus ?? 0),
                        ]);
                }
            });

        DB::table('wallets')->where('type', 'bonus')->delete();

        Schema::table('wallets', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'currency_id', 'type']);
            $table->unique(['user_id', 'currency_id']);
            $table->dropColumn(['type', 'balance_minor']);
        });
    }
};
