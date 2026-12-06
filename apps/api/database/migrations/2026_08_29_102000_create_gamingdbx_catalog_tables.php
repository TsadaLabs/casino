<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gamingdbx_studios', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('publisher_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('last_seen_run_id')->nullable()->constrained('catalog_sync_runs')->nullOnDelete();
            $table->string('name');
            $table->string('slug')->index();
            $table->text('about')->nullable();
            $table->string('website_url', 2048)->nullable();
            $table->string('logo_url', 2048)->nullable();
            $table->string('logo_background_color', 32)->nullable();
            $table->jsonb('social_links')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamp('source_updated_at')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamp('tombstoned_at')->nullable();
            $table->char('source_payload_hash', 64);
            $table->timestamps();
        });

        Schema::create('gamingdbx_games', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->uuid('studio_uuid')->index();
            $table->foreignId('game_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('last_seen_run_id')->nullable()->constrained('catalog_sync_runs')->nullOnDelete();
            $table->boolean('is_game_managed')->default(false);
            $table->string('name');
            $table->string('slug')->index();
            $table->string('public_slug')->unique();
            $table->text('description')->nullable();
            $table->string('game_type', 64)->nullable()->index();
            $table->string('image_url', 2048)->nullable();
            $table->string('vertical_image_url', 2048)->nullable();
            $table->jsonb('vertical_image_variants')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamp('source_updated_at')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamp('tombstoned_at')->nullable();
            $table->char('source_payload_hash', 64);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gamingdbx_games');
        Schema::dropIfExists('gamingdbx_studios');
    }
};
