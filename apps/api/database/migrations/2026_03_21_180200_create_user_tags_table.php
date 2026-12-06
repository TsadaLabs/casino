<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_tags', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained('tags')->restrictOnDelete();

            $table->string('source_type', 32)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->foreignId('rule_execution_id')->nullable()->constrained('rule_executions')->nullOnDelete();

            $table->timestamp('assigned_at')->nullable()->index();
            $table->timestamp('removed_at')->nullable()->index();

            $table->string('removed_source_type', 32)->nullable();
            $table->unsignedBigInteger('removed_source_id')->nullable();
            $table->foreignId('removed_rule_execution_id')->nullable()->constrained('rule_executions')->nullOnDelete();

            $table->timestamps();

            $table->index(['user_id', 'removed_at']);
            $table->index(['tag_id', 'removed_at']);
            $table->index('rule_execution_id');
            $table->index('removed_rule_execution_id');
        });

        DB::statement('CREATE UNIQUE INDEX user_tags_active_unique ON user_tags (user_id, tag_id) WHERE removed_at IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS user_tags_active_unique');
        Schema::dropIfExists('user_tags');
    }
};
