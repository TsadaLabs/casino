<?php

namespace Database\Seeders;

use App\Models\Language;
use Illuminate\Database\Seeder;

class LanguageSeeder extends Seeder
{
    /**
     * Top-10 popular languages for the product.
     *
     * @var array<int, array{code: string, name: string, native_name: string, locale: string, is_default: bool}>
     */
    private const LANGUAGES = [
        ['code' => 'en', 'name' => 'English', 'native_name' => 'English', 'locale' => 'en-US', 'is_default' => true],
        ['code' => 'zh', 'name' => 'Chinese', 'native_name' => '中文', 'locale' => 'zh-CN', 'is_default' => false],
        ['code' => 'hi', 'name' => 'Hindi', 'native_name' => 'हिन्दी', 'locale' => 'hi-IN', 'is_default' => false],
        ['code' => 'es', 'name' => 'Spanish', 'native_name' => 'Español', 'locale' => 'es-ES', 'is_default' => false],
        ['code' => 'fr', 'name' => 'French', 'native_name' => 'Français', 'locale' => 'fr-FR', 'is_default' => false],
        ['code' => 'ar', 'name' => 'Arabic', 'native_name' => 'العربية', 'locale' => 'ar-SA', 'is_default' => false],
        ['code' => 'bn', 'name' => 'Bengali', 'native_name' => 'বাংলা', 'locale' => 'bn-BD', 'is_default' => false],
        ['code' => 'pt', 'name' => 'Portuguese', 'native_name' => 'Português', 'locale' => 'pt-PT', 'is_default' => false],
        ['code' => 'ru', 'name' => 'Russian', 'native_name' => 'Русский', 'locale' => 'ru-RU', 'is_default' => false],
        ['code' => 'ur', 'name' => 'Urdu', 'native_name' => 'اردو', 'locale' => 'ur-PK', 'is_default' => false],
    ];

    public function run(): void
    {
        $sortOrder = 1;
        $allowedCodes = [];

        foreach (self::LANGUAGES as $language) {
            $normalizedCode = strtolower($language['code']);
            $allowedCodes[] = $normalizedCode;

            Language::query()->updateOrCreate(
                ['code' => $normalizedCode],
                [
                    'name' => $language['name'],
                    'native_name' => $language['native_name'],
                    'locale' => $language['locale'],
                    'is_default' => $language['is_default'],
                    'is_enabled' => true,
                    'sort_order' => $sortOrder++,
                ],
            );
        }

        Language::query()
            ->whereNotIn('code', $allowedCodes)
            ->delete();

        Language::query()
            ->where('code', '!=', 'en')
            ->update(['is_default' => false]);

        Language::query()
            ->where('code', 'en')
            ->update(['is_default' => true, 'is_enabled' => true]);
    }
}
