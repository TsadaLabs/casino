<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'slotegrator';

    public function up(): void
    {
        if (! Schema::connection($this->connection)->hasTable('slotegrator_sync_runs')) {
            return;
        }

        if (! Schema::connection($this->connection)->hasColumn('slotegrator_sync_runs', 'initiated_by_user_id')) {
            return;
        }

        Schema::connection($this->connection)->table('slotegrator_sync_runs', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('initiated_by_user_id');
        });
    }

    public function down(): void
    {
        if (! Schema::connection($this->connection)->hasTable('slotegrator_sync_runs')) {
            return;
        }

        if (Schema::connection($this->connection)->hasColumn('slotegrator_sync_runs', 'initiated_by_user_id')) {
            return;
        }

        Schema::connection($this->connection)->table('slotegrator_sync_runs', function (Blueprint $table): void {
            $table->foreignId('initiated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
        });
    }
};
