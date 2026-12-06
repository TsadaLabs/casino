<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('providers')->where('slug', 'gamingdbx')->exists()) {
            return;
        }

        DB::table('providers')->insert([
            'name' => 'GamingDBX',
            'slug' => 'gamingdbx',
            'type' => 'catalog',
            'is_active' => false,
            'config' => json_encode([
                'gamingdbx' => [
                    'base_url' => 'https://api.gamingdbx.com/v1/catalog',
                    'timeout' => 15,
                    'verify_ssl' => true,
                ],
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Keep provider settings and credentials intact when rolling back code.
    }
};
