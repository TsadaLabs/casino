<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ledger_entries', function (Blueprint $table): void {
            $table->dropUnique(['transaction_id']);

            $table->foreignId('user_bonus_id')
                ->nullable()
                ->after('transaction_id')
                ->constrained('user_bonuses')
                ->nullOnDelete();
            $table->string('entry_type', 64)->default('legacy')->after('direction');
            $table->string('reference_type', 64)->nullable()->after('entry_type');
            $table->unsignedBigInteger('reference_id')->nullable()->after('reference_type');

            $table->index('transaction_id');
            $table->index('user_bonus_id');
            $table->index('entry_type');
            $table->index(['reference_type', 'reference_id']);
        });
    }

    public function down(): void
    {
        Schema::table('ledger_entries', function (Blueprint $table): void {
            $table->dropIndex(['reference_type', 'reference_id']);
            $table->dropIndex(['entry_type']);
            $table->dropIndex(['user_bonus_id']);
            $table->dropIndex(['transaction_id']);

            $table->dropConstrainedForeignId('user_bonus_id');
            $table->dropColumn(['entry_type', 'reference_type', 'reference_id']);

            $table->unique('transaction_id');
        });
    }
};
