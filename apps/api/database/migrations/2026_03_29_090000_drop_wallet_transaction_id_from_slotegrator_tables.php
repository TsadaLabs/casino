<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'slotegrator';

    public function up(): void
    {
        if (Schema::hasTable('slotegrator_transactions') && Schema::hasColumn('slotegrator_transactions', 'wallet_transaction_id')) {
            Schema::table('slotegrator_transactions', function (Blueprint $table): void {
                $table->dropColumn('wallet_transaction_id');
            });
        }

        if (Schema::hasTable('slotegrator_rollback_items') && Schema::hasColumn('slotegrator_rollback_items', 'wallet_transaction_id')) {
            Schema::table('slotegrator_rollback_items', function (Blueprint $table): void {
                $table->dropColumn('wallet_transaction_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('slotegrator_transactions') && ! Schema::hasColumn('slotegrator_transactions', 'wallet_transaction_id')) {
            Schema::table('slotegrator_transactions', function (Blueprint $table): void {
                $table->unsignedBigInteger('wallet_transaction_id')->nullable()->index()->after('amount_minor');
            });
        }

        if (Schema::hasTable('slotegrator_rollback_items') && ! Schema::hasColumn('slotegrator_rollback_items', 'wallet_transaction_id')) {
            Schema::table('slotegrator_rollback_items', function (Blueprint $table): void {
                $table->unsignedBigInteger('wallet_transaction_id')->nullable()->index()->after('amount_minor');
            });
        }
    }
};
