<?php

namespace App\Http\Controllers\Api\Public;

use App\Http\Controllers\Controller;
use App\Models\FooterLink;
use App\Models\FooterSection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicFooterController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'locale' => ['nullable', 'string', 'max:10'],
        ]);

        $locale = strtolower(trim((string) ($validated['locale'] ?? 'en')));

        $sections = FooterSection::query()
            ->with(['links' => function ($query): void {
                $query->where('is_active', true)
                    ->orderBy('sort_order')
                    ->orderBy('id');
            }])
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return response()->json([
            'data' => $sections->map(function (FooterSection $section) use ($locale): array {
                return [
                    'id' => $section->id,
                    'title' => $this->resolveLocalizedValue($section->title ?? [], $locale),
                    'sort_order' => $section->sort_order,
                    'links' => $section->links->map(function (FooterLink $link) use ($locale): array {
                        $target = $this->resolveLocalizedValue($link->target ?? [], $locale);

                        return [
                            'id' => $link->id,
                            'label' => $this->resolveLocalizedValue($link->label ?? [], $locale),
                            'link_type' => $link->link_type,
                            'target' => $target,
                            'href' => $link->link_type === 'email' ? 'mailto:'.$target : $target,
                            'sort_order' => $link->sort_order,
                        ];
                    })->all(),
                ];
            })->all(),
        ]);
    }

    /**
     * @param array<string, mixed> $values
     */
    private function resolveLocalizedValue(array $values, string $locale): string
    {
        if (isset($values[$locale]) && is_string($values[$locale]) && trim($values[$locale]) !== '') {
            return trim($values[$locale]);
        }

        if (isset($values['en']) && is_string($values['en']) && trim($values['en']) !== '') {
            return trim($values['en']);
        }

        foreach ($values as $value) {
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return '';
    }
}
