<?php

namespace App\Http\Controllers\Api\Public;

use App\Http\Controllers\Controller;
use App\Http\Resources\PublicBannerResource;
use App\Models\BannerPlacement;
use App\Services\Banners\PublicBannerService;
use App\Support\Banners\BannerAudience;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class PublicBannerController extends Controller
{
    public function index(Request $request, PublicBannerService $bannerService): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'placement' => ['required', 'string', 'max:191'],
            'audience' => ['nullable', 'string', Rule::in(BannerAudience::all())],
            'locale' => ['nullable', 'string', 'max:10'],
        ]);

        $placement = BannerPlacement::query()
            ->where('key', $validated['placement'])
            ->firstOrFail();

        return PublicBannerResource::collection(
            $bannerService->bannersForPlacement($placement, $validated['audience'] ?? BannerAudience::GUESTS),
        );
    }
}
