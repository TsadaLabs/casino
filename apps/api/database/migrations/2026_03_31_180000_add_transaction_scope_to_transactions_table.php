<?php

use App\Models\Transaction;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table): void {
            $table->string('transaction_scope', 16)
                ->nullable()
                ->after('currency_id')
                ->index();
        });

        DB::table('transactions')
            ->whereNull('transaction_scope')
            ->update(['transaction_scope' => Transaction::SCOPE_CASH]);

        DB::statement("ALTER TABLE transactions ALTER COLUMN transaction_scope SET DEFAULT 'cash'");
        DB::statement('ALTER TABLE transactions ALTER COLUMN transaction_scope SET NOT NULL');

        Schema::table('transactions', function (Blueprint $table): void {
            $table->dropUnique('transactions_wallet_type_idempotency_unique');
            $table->unique(
                ['wallet_id', 'type', 'transaction_scope', 'idempotency_key'],
                'transactions_wallet_type_scope_idempotency_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table): void {
            $table->dropUnique('transactions_wallet_type_scope_idempotency_unique');
            $table->unique(
                ['wallet_id', 'type', 'idempotency_key'],
                'transactions_wallet_type_idempotency_unique'
            );
            $table->dropColumn('transaction_scope');
        });
    }
};
