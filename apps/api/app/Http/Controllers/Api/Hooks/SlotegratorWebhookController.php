<?php

namespace App\Http\Controllers\Api\Hooks;

use App\Exceptions\SlotegratorWebhookException;
use App\Http\Controllers\Controller;
use App\Services\SlotegratorWebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class SlotegratorWebhookController extends Controller
{
    public function __construct(
        private readonly SlotegratorWebhookService $service,
    ) {
    }

    public function handle(Request $request): JsonResponse
    {
        try {
            return response()->json($this->service->handle($request));
        } catch (SlotegratorWebhookException $exception) {
            return response()->json([
                'error_code' => $exception->errorCode(),
                'error_description' => $exception->getMessage(),
            ]);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'error_code' => SlotegratorWebhookException::INTERNAL_ERROR,
                'error_description' => '',
            ]);
        }
    }
}
