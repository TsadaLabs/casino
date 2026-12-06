<?php

use App\Models\Game;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('images', function (Blueprint $table): void {
            $table->boolean('is_primary')->default(false)->after('imageable_id');
        });

        Schema::create('image_variants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('image_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->string('url', 2048);
            $table->timestamps();

            $table->unique(['image_id', 'url']);
            $table->index(['image_id', 'width', 'height']);
        });

        DB::table('images')
            ->select(['id', 'url', 'created_at', 'updated_at'])
            ->orderBy('id')
            ->chunkById(500, function ($images): void {
                $variants = [];

                foreach ($images as $image) {
                    $url = trim((string) $image->url);

                    if ($url === '') {
                        continue;
                    }

                    $variants[] = [
                        'image_id' => $image->id,
                        'width' => null,
                        'height' => null,
                        'url' => $url,
                        'created_at' => $image->created_at,
                        'updated_at' => $image->updated_at,
                    ];
                }

                if ($variants !== []) {
                    DB::table('image_variants')->insert($variants);
                }
            });

        DB::update(
            'UPDATE images
             SET is_primary = true
             FROM games
             WHERE images.imageable_type = ?
               AND images.imageable_id = games.id
               AND images.url = games.image_url',
            [Game::class],
        );

        DB::table('games')
            ->select(['id', 'image_url', 'vertical_image_url', 'vertical_image_variants', 'created_at', 'updated_at'])
            ->orderBy('id')
            ->chunkById(250, function ($games): void {
                foreach ($games as $game) {
                    $variants = $this->legacyVerticalVariants($game);
                    $hasImages = DB::table('images')
                        ->where('imageable_type', Game::class)
                        ->where('imageable_id', $game->id)
                        ->exists();

                    if ($variants === [] && ! $hasImages) {
                        $legacyUrl = trim((string) $game->image_url);

                        if ($legacyUrl !== '') {
                            $variants[] = [
                                'width' => null,
                                'height' => null,
                                'url' => $legacyUrl,
                            ];
                        }
                    }

                    if ($variants !== []) {
                        DB::table('images')
                            ->where('imageable_type', Game::class)
                            ->where('imageable_id', $game->id)
                            ->update(['is_primary' => false]);

                        $imageId = DB::table('images')->insertGetId([
                            'imageable_type' => Game::class,
                            'imageable_id' => $game->id,
                            'is_primary' => true,
                            'disk' => 's3',
                            'path' => '',
                            'url' => $variants[0]['url'],
                            'mime_type' => null,
                            'size' => null,
                            'source_url' => null,
                            'source_hash' => null,
                            'created_at' => $game->created_at,
                            'updated_at' => $game->updated_at,
                        ]);

                        DB::table('image_variants')->insert(array_map(
                            fn (array $variant): array => [
                                'image_id' => $imageId,
                                'width' => $variant['width'],
                                'height' => $variant['height'],
                                'url' => $variant['url'],
                                'created_at' => $game->created_at,
                                'updated_at' => $game->updated_at,
                            ],
                            $variants,
                        ));
                    }

                    $hasPrimary = DB::table('images')
                        ->where('imageable_type', Game::class)
                        ->where('imageable_id', $game->id)
                        ->where('is_primary', true)
                        ->exists();

                    if (! $hasPrimary) {
                        $firstImageId = DB::table('images')
                            ->where('imageable_type', Game::class)
                            ->where('imageable_id', $game->id)
                            ->orderBy('id')
                            ->value('id');

                        if ($firstImageId !== null) {
                            DB::table('images')->where('id', $firstImageId)->update(['is_primary' => true]);
                        }
                    }
                }
            });

        DB::statement(
            'CREATE UNIQUE INDEX images_one_primary_per_imageable
             ON images (imageable_type, imageable_id)
             WHERE is_primary = true',
        );

        Schema::table('images', function (Blueprint $table): void {
            $table->dropUnique('images_imageable_source_hash_unique');
            $table->dropIndex('images_source_hash_index');
            $table->dropColumn([
                'disk',
                'path',
                'url',
                'mime_type',
                'size',
                'source_url',
                'source_hash',
            ]);
        });

        Schema::table('games', function (Blueprint $table): void {
            $table->dropColumn(['image_url', 'vertical_image_url', 'vertical_image_variants']);
        });
    }

    public function down(): void
    {
        Schema::table('games', function (Blueprint $table): void {
            $table->string('image_url', 2048)->nullable();
            $table->string('vertical_image_url', 2048)->nullable();
            $table->jsonb('vertical_image_variants')->nullable();
        });

        Schema::table('images', function (Blueprint $table): void {
            $table->string('disk', 64)->default('s3');
            $table->string('path')->default('');
            $table->string('url', 2048)->default('');
            $table->string('mime_type', 128)->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->string('source_url', 2048)->nullable();
            $table->char('source_hash', 64)->nullable();
        });

        DB::table('images')
            ->select(['id', 'imageable_type', 'imageable_id', 'is_primary'])
            ->orderBy('id')
            ->chunkById(500, function ($images): void {
                foreach ($images as $image) {
                    $variant = DB::table('image_variants')
                        ->where('image_id', $image->id)
                        ->orderByDesc('width')
                        ->orderByDesc('height')
                        ->first();

                    if (! $variant) {
                        continue;
                    }

                    DB::table('images')->where('id', $image->id)->update([
                        'url' => $variant->url,
                    ]);

                    if ($image->imageable_type === Game::class && $image->is_primary) {
                        DB::table('games')->where('id', $image->imageable_id)->update([
                            'image_url' => $variant->url,
                        ]);
                    }
                }
            });

        DB::statement('DROP INDEX IF EXISTS images_one_primary_per_imageable');

        Schema::table('images', function (Blueprint $table): void {
            $table->dropColumn('is_primary');
            $table->index('source_hash');
            $table->unique(['imageable_type', 'imageable_id', 'source_hash'], 'images_imageable_source_hash_unique');
        });

        Schema::dropIfExists('image_variants');
    }

    /**
     * @return array<int, array{width: int|null, height: int|null, url: string}>
     */
    private function legacyVerticalVariants(object $game): array
    {
        $rawVariants = $game->vertical_image_variants;

        if (is_string($rawVariants)) {
            $rawVariants = json_decode($rawVariants, true);
        }

        $variants = [];

        foreach (is_array($rawVariants) ? $rawVariants : [] as $variant) {
            if (! is_array($variant)) {
                continue;
            }

            $url = trim((string) ($variant['url'] ?? ''));

            if ($url === '' || isset($variants[$url])) {
                continue;
            }

            $variants[$url] = [
                'width' => is_numeric($variant['width'] ?? null) ? (int) $variant['width'] : null,
                'height' => is_numeric($variant['height'] ?? null) ? (int) $variant['height'] : null,
                'url' => $url,
            ];
        }

        $verticalUrl = trim((string) $game->vertical_image_url);

        if ($verticalUrl !== '' && ! isset($variants[$verticalUrl])) {
            $variants[$verticalUrl] = [
                'width' => null,
                'height' => null,
                'url' => $verticalUrl,
            ];
        }

        return array_values($variants);
    }
};
