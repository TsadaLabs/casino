<?php

namespace App\Http\Controllers\Api\Public;

use App\Http\Controllers\Controller;
use App\Http\Resources\PublicBonusResource;
use App\Models\Bonus;
use App\Support\Bonus\BonusStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PublicBonusController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'cursor' => ['nullable', 'string'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 24);

        $bonuses = Bonus::query()
            ->with('currency:id,code,name,symbol')
            ->where('status', BonusStatus::ACTIVE)
            ->orderBy('id')
            ->cursorPaginate(
                perPage: $perPage,
                columns: ['*'],
                cursorName: 'cursor',
                cursor: $validated['cursor'] ?? null,
            );

        return PublicBonusResource::collection($bonuses);
    }
}
