<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\CpayCurrencyResource;
use App\Models\Provider;
use App\Services\CpayCurrencyService;
use Illuminate\Http\JsonResponse;

class CpayCurrencyController extends Controller
{
    public function __construct(
        private readonly CpayCurrencyService $cpayCurrencyService,
    ) {
    }

    public function index(): JsonResponse
    {
        $provider = $this->cpayProvider();

        return response()->json([
            'data' => CpayCurrencyResource::collection(
                $this->cpayCurrencyService->listForProvider($provider)
            )->resolve(),
        ]);
    }

    public function refresh(): JsonResponse
    {
        $provider = $this->cpayProvider();
        $summary = $this->cpayCurrencyService->refreshForProvider($provider);

        return response()->json([
            'data' => CpayCurrencyResource::collection(
                $this->cpayCurrencyService->listForProvider($provider)
            )->resolve(),
            'meta' => [
                'summary' => $summary,
            ],
        ]);
    }

    private function cpayProvider(): Provider
    {
        return Provider::query()
            ->where('slug', 'cpay')
            ->where('type', Provider::TYPE_PAYMENT)
            ->firstOrFail();
    }
}
