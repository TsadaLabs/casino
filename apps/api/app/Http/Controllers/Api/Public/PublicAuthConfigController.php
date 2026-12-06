<?php

namespace App\Http\Controllers\Api\Public;

use App\Http\Controllers\Controller;
use App\Settings\SecuritySettings;
use Illuminate\Http\JsonResponse;

class PublicAuthConfigController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json([
            'data' => [
                'registration_flow' => app(SecuritySettings::class)->registration_flow,
            ],
        ]);
    }
}
