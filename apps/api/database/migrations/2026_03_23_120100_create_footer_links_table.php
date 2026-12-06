<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('footer_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('footer_section_id')->constrained('footer_sections')->cascadeOnDelete();
            $table->jsonb('label');
            $table->string('link_type', 20);
            $table->jsonb('target');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['footer_section_id', 'sort_order']);
            $table->index(['link_type', 'is_active']);
        });

        DB::statement("ALTER TABLE footer_links ADD CONSTRAINT footer_links_link_type_check CHECK (link_type IN ('internal', 'external', 'email'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('footer_links');
    }
};
