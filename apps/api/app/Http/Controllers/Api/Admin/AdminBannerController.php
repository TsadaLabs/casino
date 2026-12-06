<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\BannerResource;
use App\Models\Banner;
use App\Support\Banners\BannerAudience;
use App\Support\Banners\BannerLinkType;
use App\Support\Banners\BannerStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule as ValidationRule;
use Illuminate\Validation\Validator;

class AdminBannerController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'cursor' => ['nullable', 'string'],
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'string', ValidationRule::in(BannerStatus::all())],
            'audience' => ['nullable', 'string', ValidationRule::in(BannerAudience::all())],
            'link_type' => ['nullable', 'string', ValidationRule::in(BannerLinkType::all())],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 20);

        $query = Banner::query()
            ->with('bonus:id,code,name,status')
            ->with(['placementItems' => fn ($query) => $query->with('placement')->orderBy('sort_order')->orderBy('id')])
            ->orderByDesc('id');

        foreach (['status', 'audience', 'link_type'] as $filter) {
            if (isset($validated[$filter]) && trim((string) $validated[$filter]) !== '') {
                $query->where($filter, trim((string) $validated[$filter]));
            }
        }

        if (isset($validated['search']) && trim($validated['search']) !== '') {
            $search = trim($validated['search']);

            $query->where(function ($query) use ($search): void {
                if (ctype_digit($search)) {
                    $query->orWhere('id', (int) $search);
                }

                $query->orWhere('image_url', 'ilike', '%'.$search.'%')
                    ->orWhere('mobile_image_url', 'ilike', '%'.$search.'%')
                    ->orWhere('link_target', 'ilike', '%'.$search.'%')
                    ->orWhereRaw('title::text ilike ?', ['%'.$search.'%']);
            });
        }

        $banners = $query->cursorPaginate(
            perPage: $perPage,
            columns: ['*'],
            cursorName: 'cursor',
            cursor: $validated['cursor'] ?? null,
        );

        return BannerResource::collection($banners)->additional([
            'meta' => [
                'filters' => [
                    'status_options' => BannerStatus::all(),
                    'audience_options' => BannerAudience::all(),
                    'link_type_options' => BannerLinkType::all(),
                ],
            ],
        ]);
    }

    public function show(Banner $banner): BannerResource
    {
        return new BannerResource($banner->load([
            'bonus:id,code,name,status',
            'placementItems.placement',
        ]));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validatePayload($request);

        $banner = Banner::query()->create($this->payloadToAttributes($validated));

        return response()->json([
            'message' => 'Banner created.',
            'data' => (new BannerResource($banner->load('bonus:id,code,name,status')))->resolve(),
        ], 201);
    }

    public function update(Request $request, Banner $banner): JsonResponse
    {
        $validated = $this->validatePayload($request, $banner);

        $banner->forceFill($this->payloadToAttributes($validated, $banner))->save();

        return response()->json([
            'message' => 'Banner updated.',
            'data' => (new BannerResource($banner->load([
                'bonus:id,code,name,status',
                'placementItems.placement',
            ])))->resolve(),
        ]);
    }

    public function activate(Banner $banner): JsonResponse
    {
        $banner->forceFill(['status' => BannerStatus::ACTIVE])->save();

        return response()->json([
            'message' => 'Banner activated.',
            'data' => (new BannerResource($banner->load('bonus:id,code,name,status')))->resolve(),
        ]);
    }

    public function deactivate(Banner $banner): JsonResponse
    {
        $banner->forceFill(['status' => BannerStatus::INACTIVE])->save();

        return response()->json([
            'message' => 'Banner deactivated.',
            'data' => (new BannerResource($banner->load('bonus:id,code,name,status')))->resolve(),
        ]);
    }

    public function destroy(Banner $banner): JsonResponse
    {
        $banner->delete();

        return response()->json([
            'message' => 'Banner deleted.',
            'meta' => [
                'deleted' => true,
                'banner_id' => $banner->id,
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePayload(Request $request, ?Banner $banner = null): array
    {
        $isUpdate = $banner !== null;

        $validator = validator($request->all(), [
            'title' => [$isUpdate ? 'sometimes' : 'required', 'array', 'min:1'],
            'title.*' => ['required', 'string', 'max:255'],
            'subtitle' => ['nullable', 'array'],
            'subtitle.*' => ['nullable', 'string', 'max:500'],
            'cta_label' => ['nullable', 'array'],
            'cta_label.*' => ['nullable', 'string', 'max:255'],
            'image_url' => [$isUpdate ? 'sometimes' : 'required', 'string', 'max:2048'],
            'mobile_image_url' => ['nullable', 'string', 'max:2048'],
            'link_type' => [$isUpdate ? 'sometimes' : 'required', 'string', ValidationRule::in(BannerLinkType::all())],
            'link_target' => ['nullable', 'string', 'max:2048'],
            'bonus_id' => ['nullable', 'integer', 'exists:bonuses,id'],
            'status' => [$isUpdate ? 'sometimes' : 'required', 'string', ValidationRule::in(BannerStatus::all())],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'audience' => [$isUpdate ? 'sometimes' : 'required', 'string', ValidationRule::in(BannerAudience::all())],
            'metadata' => ['nullable', 'array'],
        ]);

        $validator->after(function (Validator $validator) use ($request, $banner): void {
            $input = $request->all();
            $linkType = array_key_exists('link_type', $input)
                ? (string) $input['link_type']
                : (string) ($banner?->link_type ?? BannerLinkType::NONE);
            $linkTarget = array_key_exists('link_target', $input)
                ? $input['link_target']
                : $banner?->link_target;
            $bonusId = array_key_exists('bonus_id', $input)
                ? $input['bonus_id']
                : $banner?->bonus_id;

            if ($linkType === BannerLinkType::BONUS && $bonusId === null) {
                $validator->errors()->add('bonus_id', 'bonus_id is required when link_type is bonus.');
            }

            if ($linkType !== BannerLinkType::BONUS && $bonusId !== null) {
                $validator->errors()->add('bonus_id', 'bonus_id can only be used when link_type is bonus.');
            }

            if (in_array($linkType, [BannerLinkType::INTERNAL, BannerLinkType::EXTERNAL, BannerLinkType::GAME, BannerLinkType::CATEGORY], true)) {
                if (! is_string($linkTarget) || trim($linkTarget) === '') {
                    $validator->errors()->add('link_target', 'link_target is required for this link_type.');
                }
            }

            if ($linkType === BannerLinkType::NONE && is_string($linkTarget) && trim($linkTarget) !== '') {
                $validator->errors()->add('link_target', 'link_target must be empty when link_type is none.');
            }

            if ($linkType === BannerLinkType::EXTERNAL && is_string($linkTarget) && trim($linkTarget) !== '' && ! filter_var($linkTarget, FILTER_VALIDATE_URL)) {
                $validator->errors()->add('link_target', 'External link_target must be a valid URL.');
            }
        });

        return $validator->validate();
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function payloadToAttributes(array $validated, ?Banner $banner = null): array
    {
        $attributes = [];

        foreach ([
            'title',
            'subtitle',
            'cta_label',
            'image_url',
            'mobile_image_url',
            'link_type',
            'link_target',
            'bonus_id',
            'status',
            'starts_at',
            'ends_at',
            'audience',
            'metadata',
        ] as $field) {
            if (array_key_exists($field, $validated)) {
                $attributes[$field] = $validated[$field];
            }
        }

        if (($attributes['link_type'] ?? $banner?->link_type) === BannerLinkType::NONE) {
            $attributes['link_target'] = null;
        }

        if (($attributes['link_type'] ?? $banner?->link_type) !== BannerLinkType::BONUS) {
            $attributes['bonus_id'] = null;
        }

        foreach (['title', 'subtitle', 'cta_label'] as $field) {
            if (array_key_exists($field, $attributes) && is_array($attributes[$field])) {
                $attributes[$field] = $this->sanitizeLocalizedMap($attributes[$field]);
            }
        }

        return $attributes;
    }

    /**
     * @param  array<string, mixed>  $map
     * @return array<string, string>
     */
    private function sanitizeLocalizedMap(array $map): array
    {
        $sanitized = [];

        foreach ($map as $locale => $value) {
            if (! is_string($locale) || ! is_string($value)) {
                continue;
            }

            $normalizedLocale = strtolower(trim($locale));
            $normalizedValue = trim($value);

            if ($normalizedLocale !== '' && $normalizedValue !== '') {
                $sanitized[$normalizedLocale] = $normalizedValue;
            }
        }

        return $sanitized;
    }
}
