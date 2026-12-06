<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('frontend_sessions', function (Blueprint $table): void {
            $table->id();
            $table->uuid('session_id')->unique();
            $table->foreignId('visitor_id')->constrained('visitors')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamp('started_at');
            $table->timestamp('last_activity_at');

            $table->text('entry_url')->nullable();
            $table->string('entry_path', 2048)->nullable();
            $table->text('entry_referrer')->nullable();
            $table->text('entry_user_agent')->nullable();
            $table->string('entry_accept_language', 255)->nullable();
            $table->string('entry_ip', 64)->nullable();
            $table->string('entry_country', 2)->nullable();
            $table->string('entry_cf_ray', 128)->nullable();

            $table->string('utm_source', 255)->nullable();
            $table->string('utm_medium', 255)->nullable();
            $table->string('utm_campaign', 255)->nullable();
            $table->string('utm_content', 255)->nullable();
            $table->string('utm_term', 255)->nullable();
            $table->string('gclid', 255)->nullable();
            $table->string('fbclid', 255)->nullable();
            $table->string('ttclid', 255)->nullable();
            $table->string('msclkid', 255)->nullable();
            $table->string('affiliate_code', 255)->nullable();
            $table->string('promo_code', 255)->nullable();

            $table->boolean('is_first_session_for_visitor')->default(false);
            $table->timestamps();

            $table->index('visitor_id');
            $table->index('user_id');
            $table->index('started_at');
            $table->index('last_activity_at');
            $table->index(['visitor_id', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('frontend_sessions');
    }
};