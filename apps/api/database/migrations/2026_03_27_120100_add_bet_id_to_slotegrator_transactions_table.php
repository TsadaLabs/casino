<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'slotegrator';

    public function up(): void
    {
        Schema::connection('slotegrator')->table('slotegrator_transactions', function (Blueprint $table): void {
            $table->unsignedBigInteger('bet_id')->nullable()->after('id');
            $table->index('bet_id');
            $table->index(['bet_id', 'id']);
            $table->index(['status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::connection('slotegrator')->table('slotegrator_transactions', function (Blueprint $table): void {
            $table->dropIndex(['bet_id', 'id']);
            $table->dropIndex(['status', 'id']);
            $table->dropIndex(['bet_id']);
            $table->dropColumn('bet_id');
        });
    }
};
