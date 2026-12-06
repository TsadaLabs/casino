<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('providers', function (Blueprint $table): void {
            $table->string('display_name')->nullable();
            $table->text('deposit_description')->nullable();
            $table->text('withdrawal_description')->nullable();
            $table->string('display_icon', 255)->nullable();
            $table->unsignedInteger('sort_order')->default(0)->index();
        });

        DB::table('providers')
            ->where('slug', 'cpay')
            ->update([
                'display_name' => 'Cryptocurrency',
                'deposit_description' => 'Deposit using a supported cryptocurrency.',
                'withdrawal_description' => 'Withdraw funds to an external crypto wallet.',
                'display_icon' => 'crypto',
                'sort_order' => 10,
            ]);

        DB::table('providers')
            ->where('slug', 'dummy')
            ->update([
                'display_name' => 'Test payment',
                'deposit_description' => 'Test deposits without real funds.',
                'withdrawal_description' => 'Test withdrawals without real funds.',
                'display_icon' => 'test-payment',
                'sort_order' => 1000,
            ]);
    }

    public function down(): void
    {
        Schema::table('providers', function (Blueprint $table): void {
            $table->dropIndex(['sort_order']);
            $table->dropColumn([
                'display_name',
                'deposit_description',
                'withdrawal_description',
                'display_icon',
                'sort_order',
            ]);
        });
    }
};
