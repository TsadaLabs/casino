<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Game;
use App\Models\Image;
use App\Models\Publisher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class AdminCatalogMaintenanceController extends Controller
{
    public function clearCatalog(Request $request): JsonResponse
    {
        $request->validate([
            'confirm' => ['required', 'accepted'],
        ]);

        $counts = DB::transaction(function (): array {
            $games = Game::query()->count();
            $categories = Category::query()->count();
            $publishers = Publisher::query()->count();
            $images = Image::query()->where('imageable_type', Game::class)->count();

            Image::query()->where('imageable_type', Game::class)->delete();
            Game::query()->delete();
            Category::query()->delete();
            Publisher::query()->delete();

            return [
                'deleted_games' => $games,
                'deleted_categories' => $categories,
                'deleted_publishers' => $publishers,
                'deleted_images' => $images,
            ];
        });

        // Remove the entire games/ directory from S3 in one operation.
        Storage::disk('s3')->deleteDirectory('games');

        return response()->json([
            'data' => [
                'message' => 'Catalog cleared successfully.',
                'counts' => $counts,
            ],
        ]);
    }
}
