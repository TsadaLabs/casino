<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('game_sessions')) {
            return;
        }

        Schema::table('game_sessions', function (Blueprint $table): void {
            $table->string('status', 32)->default('success')->after('redirect_url')->index();
            $table->string('error_code', 64)->nullable()->after('status')->index();
            $table->timestamp('failed_at')->nullable()->after('error_code')->index();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('game_sessions')) {
            return;
        }

        Schema::table('game_sessions', function (Blueprint $table): void {
            $table->dropColumn(['status', 'error_code', 'failed_at']);
        });
    }
};
