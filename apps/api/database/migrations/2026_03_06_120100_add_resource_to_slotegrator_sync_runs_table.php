<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'slotegrator';

    public function up(): void
    {
        Schema::connection($this->connection)->table('slotegrator_sync_runs', function (Blueprint $table): void {
            $table->string('resource', 32)->default('games')->after('mode');
            $table->index('resource');
        });

        DB::connection($this->connection)
            ->table('slotegrator_sync_runs')
            ->whereNull('resource')
            ->update(['resource' => 'games']);
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('slotegrator_sync_runs', function (Blueprint $table): void {
            $table->dropIndex(['resource']);
            $table->dropColumn('resource');
        });
    }
};
