<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'slotegrator';

    public function up(): void
    {
        Schema::connection($this->connection)->table('slotegrator_games', function (Blueprint $table): void {
            $table->unsignedBigInteger('game_id')->nullable()->after('id');
            $table->index('game_id');
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('slotegrator_games', function (Blueprint $table): void {
            $table->dropIndex(['game_id']);
            $table->dropColumn('game_id');
        });
    }
};
