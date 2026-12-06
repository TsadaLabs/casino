<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->foreignId('wallet_id')->nullable()->after('user_id')->constrained()->nullOnDelete();
            $table->string('status', 32)->default('confirmed')->after('type');
            $table->string('idempotency_key', 128)->nullable()->after('amount');
            $table->json('meta')->nullable()->after('idempotency_key');

            $table->index(['wallet_id', 'created_at']);
            $table->unique(['wallet_id', 'type', 'idempotency_key'], 'transactions_wallet_type_idempotency_unique');
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropUnique('transactions_wallet_type_idempotency_unique');
            $table->dropIndex(['wallet_id', 'created_at']);
            $table->dropConstrainedForeignId('wallet_id');
            $table->dropColumn(['status', 'idempotency_key', 'meta']);
        });
    }
};
