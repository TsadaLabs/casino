<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\FooterLink;
use App\Models\FooterSection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdminFooterController extends Controller
{
    public function index(): JsonResponse
    {
        $sections = FooterSection::query()
            ->with('links')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return response()->json([
            'data' => $sections->map(fn (FooterSection $section): array => $this->serializeSection($section))->all(),
        ]);
    }

    public function storeSection(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'array', 'min:1'],
            'title.*' => ['required', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $nextSortOrder = ((int) FooterSection::query()->max('sort_order')) + 1;

        $section = FooterSection::query()->create([
            'title' => $this->sanitizeLocalizedMap($validated['title']),
            'sort_order' => $nextSortOrder,
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        return response()->json([
            'message' => 'Footer section created.',
            'data' => $this->serializeSection($section->load('links')),
        ], 201);
    }

    public function updateSection(Request $request, FooterSection $section): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'array', 'min:1'],
            'title.*' => ['required', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $section->fill([
            'title' => $this->sanitizeLocalizedMap($validated['title']),
        ]);

        if (array_key_exists('is_active', $validated)) {
            $section->is_active = (bool) $validated['is_active'];
        }

        $section->save();

        return response()->json([
            'message' => 'Footer section updated.',
            'data' => $this->serializeSection($section->load('links')),
        ]);
    }

    public function destroySection(FooterSection $section): JsonResponse
    {
        $section->delete();

        return response()->json([
            'message' => 'Footer section deleted.',
        ]);
    }

    public function reorderSections(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'section_ids' => ['required', 'array', 'min:1'],
            'section_ids.*' => ['required', 'integer', 'distinct', 'exists:footer_sections,id'],
        ]);

        DB::transaction(function () use ($validated): void {
            foreach ($validated['section_ids'] as $index => $sectionId) {
                FooterSection::query()
                    ->whereKey((int) $sectionId)
                    ->update(['sort_order' => $index + 1]);
            }
        });

        return response()->json([
            'message' => 'Footer sections reordered.',
        ]);
    }

    public function storeLink(Request $request, FooterSection $section): JsonResponse
    {
        $validated = $request->validate([
            'label' => ['required', 'array', 'min:1'],
            'label.*' => ['required', 'string', 'max:255'],
            'link_type' => ['required', 'string', 'in:internal,external,email'],
            'target' => ['required', 'array', 'min:1'],
            'target.*' => ['required', 'string', 'max:2048'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $nextSortOrder = ((int) FooterLink::query()
            ->where('footer_section_id', $section->id)
            ->max('sort_order')) + 1;

        $link = FooterLink::query()->create([
            'footer_section_id' => $section->id,
            'label' => $this->sanitizeLocalizedMap($validated['label']),
            'link_type' => $validated['link_type'],
            'target' => $this->normalizeTargetMap($validated['target'], $validated['link_type']),
            'sort_order' => $nextSortOrder,
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        return response()->json([
            'message' => 'Footer link created.',
            'data' => $this->serializeLink($link),
        ], 201);
    }

    public function updateLink(Request $request, FooterLink $link): JsonResponse
    {
        $validated = $request->validate([
            'label' => ['required', 'array', 'min:1'],
            'label.*' => ['required', 'string', 'max:255'],
            'link_type' => ['required', 'string', 'in:internal,external,email'],
            'target' => ['required', 'array', 'min:1'],
            'target.*' => ['required', 'string', 'max:2048'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $link->fill([
            'label' => $this->sanitizeLocalizedMap($validated['label']),
            'link_type' => $validated['link_type'],
            'target' => $this->normalizeTargetMap($validated['target'], $validated['link_type']),
        ]);

        if (array_key_exists('is_active', $validated)) {
            $link->is_active = (bool) $validated['is_active'];
        }

        $link->save();

        return response()->json([
            'message' => 'Footer link updated.',
            'data' => $this->serializeLink($link),
        ]);
    }

    public function destroyLink(FooterLink $link): JsonResponse
    {
        $link->delete();

        return response()->json([
            'message' => 'Footer link deleted.',
        ]);
    }

    public function reorderLinks(Request $request, FooterSection $section): JsonResponse
    {
        $validated = $request->validate([
            'link_ids' => ['required', 'array', 'min:1'],
            'link_ids.*' => ['required', 'integer', 'distinct', 'exists:footer_links,id'],
        ]);

        $existingLinkIds = FooterLink::query()
            ->where('footer_section_id', $section->id)
            ->pluck('id')
            ->all();

        $expected = collect($existingLinkIds)->sort()->values()->all();
        $received = collect($validated['link_ids'])->map(fn ($id): int => (int) $id)->sort()->values()->all();

        if ($expected !== $received) {
            throw ValidationException::withMessages([
                'link_ids' => ['link_ids must contain all links of the selected section exactly once.'],
            ]);
        }

        DB::transaction(function () use ($validated): void {
            foreach ($validated['link_ids'] as $index => $linkId) {
                FooterLink::query()
                    ->whereKey((int) $linkId)
                    ->update(['sort_order' => $index + 1]);
            }
        });

        return response()->json([
            'message' => 'Footer links reordered.',
        ]);
    }

    /**
     * @param array<string, mixed> $map
     * @return array<string, string>
     */
    private function sanitizeLocalizedMap(array $map): array
    {
        $sanitized = [];

        foreach ($map as $locale => $value) {
            if (!is_string($locale) || !is_string($value)) {
                continue;
            }

            $normalizedLocale = trim($locale);
            $normalizedValue = trim($value);

            if ($normalizedLocale === '' || $normalizedValue === '') {
                continue;
            }

            $sanitized[$normalizedLocale] = $normalizedValue;
        }

        if ($sanitized === []) {
            throw ValidationException::withMessages([
                'title' => ['At least one localized value is required.'],
            ]);
        }

        return $sanitized;
    }

    /**
     * @param array<string, mixed> $map
     * @return array<string, string>
     */
    private function normalizeTargetMap(array $map, string $linkType): array
    {
        $sanitized = $this->sanitizeLocalizedMap($map);

        foreach ($sanitized as $locale => $value) {
            if ($linkType === 'internal') {
                $normalized = $value;
                if (!str_starts_with($normalized, '/')) {
                    $normalized = '/'.$normalized;
                }

                $sanitized[$locale] = $normalized;
                continue;
            }

            if ($linkType === 'external') {
                if (filter_var($value, FILTER_VALIDATE_URL) === false) {
                    throw ValidationException::withMessages([
                        'target.'.$locale => ['External links must be valid absolute URLs.'],
                    ]);
                }

                $sanitized[$locale] = $value;
                continue;
            }

            $email = str_starts_with($value, 'mailto:') ? substr($value, 7) : $value;

            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages([
                    'target.'.$locale => ['Email links must contain a valid email address.'],
                ]);
            }

            $sanitized[$locale] = $email;
        }

        return $sanitized;
    }

    private function serializeSection(FooterSection $section): array
    {
        return [
            'id' => $section->id,
            'title' => $section->title ?? [],
            'sort_order' => $section->sort_order,
            'is_active' => $section->is_active,
            'links' => $section->links->map(fn (FooterLink $link): array => $this->serializeLink($link))->all(),
        ];
    }

    private function serializeLink(FooterLink $link): array
    {
        return [
            'id' => $link->id,
            'footer_section_id' => $link->footer_section_id,
            'label' => $link->label ?? [],
            'link_type' => $link->link_type,
            'target' => $link->target ?? [],
            'sort_order' => $link->sort_order,
            'is_active' => $link->is_active,
        ];
    }
}
