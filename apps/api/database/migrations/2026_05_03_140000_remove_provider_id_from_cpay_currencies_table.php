<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('cpay_currencies', 'provider_id')) {
            return;
        }

        Schema::table('cpay_currencies', function (Blueprint $table): void {
            $table->dropUnique('cpay_currencies_provider_id_cpay_currency_id_unique');
            $table->dropIndex('cpay_currencies_provider_id_name_index');
            $table->dropIndex('cpay_currencies_provider_id_node_type_index');
            $table->dropConstrainedForeignId('provider_id');
        });

        Schema::table('cpay_currencies', function (Blueprint $table): void {
            $table->unique('cpay_currency_id');
            $table->index('name');
            $table->index('node_type');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('cpay_currencies', 'provider_id')) {
            return;
        }

        Schema::table('cpay_currencies', function (Blueprint $table): void {
            $table->dropUnique('cpay_currencies_cpay_currency_id_unique');
            $table->dropIndex('cpay_currencies_name_index');
            $table->dropIndex('cpay_currencies_node_type_index');
            $table->foreignId('provider_id')->nullable()->after('id')->constrained('providers')->cascadeOnDelete();
        });

        Schema::table('cpay_currencies', function (Blueprint $table): void {
            $table->unique(['provider_id', 'cpay_currency_id']);
            $table->index(['provider_id', 'name']);
            $table->index(['provider_id', 'node_type']);
        });
    }
};
