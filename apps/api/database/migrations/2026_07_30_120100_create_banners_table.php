<?php

use App\Support\Banners\BannerAudience;
use App\Support\Banners\BannerLinkType;
use App\Support\Banners\BannerStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('banners', function (Blueprint $table): void {
            $table->id();
            $table->json('title');
            $table->json('subtitle')->nullable();
            $table->json('cta_label')->nullable();
            $table->string('image_url', 2048);
            $table->enum('link_type', BannerLinkType::all())->default(BannerLinkType::NONE)->index();
            $table->string('link_target', 2048)->nullable();
            $table->foreignId('bonus_id')->nullable()->constrained('bonuses')->nullOnDelete();
            $table->enum('status', BannerStatus::all())->default(BannerStatus::DRAFT)->index();
            $table->timestamp('starts_at')->nullable()->index();
            $table->timestamp('ends_at')->nullable()->index();
            $table->enum('audience', BannerAudience::all())->default(BannerAudience::ALL)->index();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('banners');
    }
};
