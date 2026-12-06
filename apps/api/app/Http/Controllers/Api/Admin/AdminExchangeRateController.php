<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\ExchangeRateService;
use Illuminate\Http\JsonResponse;

class AdminExchangeRateController extends Controller
{
    public function __construct(
        private readonly ExchangeRateService $exchangeRateService,
    ) {
    }

    public function index(): JsonResponse
    {
        return response()->json([
            'data' => $this->exchangeRateService->latestRatesPayload(),
        ]);
    }

    public function sync(): JsonResponse
    {
        $stats = $this->exchangeRateService->syncFromBinance();

        return response()->json([
            'data' => [
                'stats' => $stats,
                'latest' => $this->exchangeRateService->latestRatesPayload(),
            ],
        ]);
    }
}
