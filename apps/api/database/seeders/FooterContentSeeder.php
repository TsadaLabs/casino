<?php

namespace Database\Seeders;

use App\Models\FooterLink;
use App\Models\FooterSection;
use Illuminate\Database\Seeder;

class FooterContentSeeder extends Seeder
{
    public function run(): void
    {
        $sections = [
            [
                'title' => [
                    'en' => 'Navigation',
                    'ru' => 'Навигация',
                ],
                'sort_order' => 1,
                'links' => [
                    [
                        'label' => ['en' => 'Casino', 'ru' => 'Казино'],
                        'link_type' => 'internal',
                        'target' => ['en' => '/', 'ru' => '/'],
                        'sort_order' => 1,
                    ],
                    [
                        'label' => ['en' => 'Live Casino', 'ru' => 'Live Казино'],
                        'link_type' => 'internal',
                        'target' => ['en' => '/live-casino', 'ru' => '/live-casino'],
                        'sort_order' => 2,
                    ],
                    [
                        'label' => ['en' => 'Promotions', 'ru' => 'Промо'],
                        'link_type' => 'internal',
                        'target' => ['en' => '/promotions', 'ru' => '/promotions'],
                        'sort_order' => 3,
                    ],
                    [
                        'label' => ['en' => 'VIP Club', 'ru' => 'VIP Клуб'],
                        'link_type' => 'internal',
                        'target' => ['en' => '/vip-club', 'ru' => '/vip-club'],
                        'sort_order' => 4,
                    ],
                ],
            ],
            [
                'title' => [
                    'en' => 'Rules',
                    'ru' => 'Правила',
                ],
                'sort_order' => 2,
                'links' => [
                    [
                        'label' => ['en' => 'Terms & Conditions', 'ru' => 'Условия и положения'],
                        'link_type' => 'internal',
                        'target' => ['en' => '/rules/terms-and-conditions', 'ru' => '/rules/terms-and-conditions'],
                        'sort_order' => 1,
                    ],
                    [
                        'label' => ['en' => 'Fair Play Policy', 'ru' => 'Политика честной игры'],
                        'link_type' => 'internal',
                        'target' => ['en' => '/rules/fair-play-policy', 'ru' => '/rules/fair-play-policy'],
                        'sort_order' => 2,
                    ],
                    [
                        'label' => ['en' => 'Privacy Policy', 'ru' => 'Политика конфиденциальности'],
                        'link_type' => 'internal',
                        'target' => ['en' => '/rules/privacy-policy', 'ru' => '/rules/privacy-policy'],
                        'sort_order' => 3,
                    ],
                ],
            ],
            [
                'title' => [
                    'en' => 'Responsible Gambling',
                    'ru' => 'Ответственная игра',
                ],
                'sort_order' => 3,
                'links' => [
                    [
                        'label' => ['en' => 'Self-Exclusion', 'ru' => 'Самоисключение'],
                        'link_type' => 'internal',
                        'target' => ['en' => '/responsible-gambling/self-exclusion', 'ru' => '/responsible-gambling/self-exclusion'],
                        'sort_order' => 1,
                    ],
                    [
                        'label' => ['en' => 'Deposit Limits', 'ru' => 'Лимиты депозитов'],
                        'link_type' => 'internal',
                        'target' => ['en' => '/responsible-gambling/deposit-limits', 'ru' => '/responsible-gambling/deposit-limits'],
                        'sort_order' => 2,
                    ],
                    [
                        'label' => ['en' => 'Support Resources', 'ru' => 'Ресурсы поддержки'],
                        'link_type' => 'internal',
                        'target' => ['en' => '/responsible-gambling/support-resources', 'ru' => '/responsible-gambling/support-resources'],
                        'sort_order' => 3,
                    ],
                ],
            ],
            [
                'title' => [
                    'en' => 'Social & Support',
                    'ru' => 'Соцсети и поддержка',
                ],
                'sort_order' => 4,
                'links' => [
                    [
                        'label' => ['en' => 'X (Twitter)', 'ru' => 'X (Twitter)'],
                        'link_type' => 'external',
                        'target' => ['en' => 'https://x.com', 'ru' => 'https://x.com'],
                        'sort_order' => 1,
                    ],
                    [
                        'label' => ['en' => 'Telegram', 'ru' => 'Telegram'],
                        'link_type' => 'external',
                        'target' => ['en' => 'https://t.me', 'ru' => 'https://t.me'],
                        'sort_order' => 2,
                    ],
                    [
                        'label' => ['en' => 'Live Chat 24/7', 'ru' => 'Онлайн-чат 24/7'],
                        'link_type' => 'external',
                        'target' => ['en' => 'https://t.me/tsadacasino', 'ru' => 'https://t.me/tsadacasino'],
                        'sort_order' => 3,
                    ],
                    [
                        'label' => ['en' => 'support@tsadacasino.local', 'ru' => 'support@tsadacasino.local'],
                        'link_type' => 'email',
                        'target' => ['en' => 'support@tsadacasino.local', 'ru' => 'support@tsadacasino.local'],
                        'sort_order' => 4,
                    ],
                ],
            ],
        ];

        FooterSection::query()->delete();

        foreach ($sections as $sectionData) {
            $section = FooterSection::query()->create([
                'title' => $sectionData['title'],
                'sort_order' => $sectionData['sort_order'],
                'is_active' => true,
            ]);

            foreach ($sectionData['links'] as $linkData) {
                FooterLink::query()->create([
                    'footer_section_id' => $section->id,
                    'label' => $linkData['label'],
                    'link_type' => $linkData['link_type'],
                    'target' => $linkData['target'],
                    'sort_order' => $linkData['sort_order'],
                    'is_active' => true,
                ]);
            }
        }
    }
}
