<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('images', function (Blueprint $table): void {
            $table->id();
            $table->morphs('imageable');
            $table->string('disk', 64)->default('s3');
            $table->string('path');
            $table->string('url');
            $table->string('mime_type', 128)->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->string('source_url', 2048)->nullable();
            $table->char('source_hash', 64)->nullable();
            $table->timestamps();

            $table->index('source_hash');
            $table->unique(['imageable_type', 'imageable_id', 'source_hash'], 'images_imageable_source_hash_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('images');
    }
};
