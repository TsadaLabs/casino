<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('casino_ranks', function (Blueprint $table): void {
            $table->string('avatar_path', 512)->nullable();
        });

        foreach ($this->defaultAvatarPaths() as $code => $avatarPath) {
            DB::table('casino_ranks')
                ->where('code', $code)
                ->update([
                    'avatar_path' => $avatarPath,
                    'updated_at' => now(),
                ]);
        }
    }

    public function down(): void
    {
        Schema::table('casino_ranks', function (Blueprint $table): void {
            $table->dropColumn('avatar_path');
        });
    }

    /**
     * @return array<string, string>
     */
    private function defaultAvatarPaths(): array
    {
        return [
            'bronze' => '/ranks/bronze.png',
            'silver' => '/ranks/silver.png',
            'gold' => '/ranks/gold.png',
            'platinum' => '/ranks/platinum.png',
        ];
    }
};
