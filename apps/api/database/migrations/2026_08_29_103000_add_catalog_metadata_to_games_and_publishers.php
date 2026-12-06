<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('publishers', function (Blueprint $table): void {
            $table->text('about')->nullable()->after('image_url');
            $table->string('website_url', 2048)->nullable()->after('about');
            $table->string('logo_background_color', 32)->nullable()->after('website_url');
            $table->jsonb('social_links')->nullable()->after('logo_background_color');
        });

        Schema::table('games', function (Blueprint $table): void {
            $table->text('description')->nullable()->after('image_url');
            $table->string('game_type', 64)->nullable()->after('description')->index();
            $table->string('vertical_image_url', 2048)->nullable()->after('game_type');
            $table->jsonb('vertical_image_variants')->nullable()->after('vertical_image_url');
        });
    }

    public function down(): void
    {
        Schema::table('games', function (Blueprint $table): void {
            $table->dropIndex(['game_type']);
            $table->dropColumn(['description', 'game_type', 'vertical_image_url', 'vertical_image_variants']);
        });

        Schema::table('publishers', function (Blueprint $table): void {
            $table->dropColumn(['about', 'website_url', 'logo_background_color', 'social_links']);
        });
    }
};
