<?php

namespace App\Http\Controllers\Api\Hooks;

use App\Exceptions\CpayWebhookException;
use App\Http\Controllers\Controller;
use App\Services\CpayWebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class CpayWebhookController extends Controller
{
    public function __construct(
        private readonly CpayWebhookService $service,
    ) {
    }

    public function handle(Request $request): JsonResponse
    {
        try {
            return response()->json($this->service->handle($request));
        } catch (CpayWebhookException $exception) {
            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
            ], $exception->statusCode());
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'status' => 'error',
                'message' => 'Internal server error.',
            ], 500);
        }
    }
}
