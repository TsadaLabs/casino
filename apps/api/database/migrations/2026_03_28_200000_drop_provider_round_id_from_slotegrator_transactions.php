<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'slotegrator';

    public function up(): void
    {
        if (! Schema::hasTable('slotegrator_transactions') || ! Schema::hasColumn('slotegrator_transactions', 'provider_round_id')) {
            return;
        }

        Schema::table('slotegrator_transactions', function (Blueprint $table): void {
            $table->dropColumn('provider_round_id');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('slotegrator_transactions') || Schema::hasColumn('slotegrator_transactions', 'provider_round_id')) {
            return;
        }

        Schema::table('slotegrator_transactions', function (Blueprint $table): void {
            $table->string('provider_round_id', 191)->nullable()->index()->after('round_id');
        });
    }
};
