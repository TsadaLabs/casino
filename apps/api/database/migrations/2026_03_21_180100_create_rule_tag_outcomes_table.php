<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rule_tag_outcomes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('rule_id')->constrained('rules')->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained('tags')->restrictOnDelete();
            $table->string('operation', 16)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();

            $table->unique(['rule_id', 'tag_id', 'operation']);
            $table->index(['rule_id', 'is_active']);
            $table->index(['tag_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rule_tag_outcomes');
    }
};
