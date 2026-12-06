<?php

namespace Database\Seeders;

use App\Models\Banner;
use App\Models\BannerPlacement;
use App\Models\Bonus;
use App\Support\Banners\BannerAudience;
use App\Support\Banners\BannerLinkType;
use App\Support\Banners\BannerStatus;
use Illuminate\Database\Seeder;

class BannerDemoSeeder extends Seeder
{
    public function run(): void
    {
        $homeCarousel = BannerPlacement::query()->updateOrCreate([
            'key' => 'home_carousel',
        ], [
            'label' => 'Home carousel',
            'is_active' => true,
            'include_in_bootstrap' => true,
            'max_items' => 6,
        ]);

        $banners = [
            [
                'seed_key' => 'welcome-100',
                'title' => ['en' => 'Welcome 100%'],
                'subtitle' => ['en' => 'Double your first deposit and explore the casino lobby.'],
                'cta_label' => ['en' => 'View welcome offer'],
                'image_url' => '/banners/banner-1.png',
                'link_type' => BannerLinkType::BONUS,
                'link_target' => null,
                'bonus_code' => 'WELCOME_100',
                'audience' => BannerAudience::GUESTS,
                'sort_order' => 1,
            ],
            [
                'seed_key' => 'demo-environment',
                'title' => ['en' => 'Demo environment'],
                'subtitle' => ['en' => 'Explore player flows, wallets, games, and bonus mechanics safely.'],
                'cta_label' => ['en' => 'Open promotions'],
                'image_url' => '/banners/banner-2.png',
                'link_type' => BannerLinkType::INTERNAL,
                'link_target' => '/promotions',
                'bonus_code' => null,
                'audience' => BannerAudience::ALL,
                'sort_order' => 2,
            ],
            [
                'seed_key' => 'no-deposit-onboarding',
                'title' => ['en' => 'No Deposit 10'],
                'subtitle' => ['en' => 'Give new players a small starting balance for onboarding tests.'],
                'cta_label' => ['en' => 'See no-deposit bonus'],
                'image_url' => '/banners/banner-3.png',
                'link_type' => BannerLinkType::BONUS,
                'link_target' => null,
                'bonus_code' => 'NO_DEPOSIT_10',
                'audience' => BannerAudience::GUESTS,
                'sort_order' => 3,
            ],
            [
                'seed_key' => 'weekend-reload',
                'title' => ['en' => 'Weekend Reload 50%'],
                'subtitle' => ['en' => 'Bring active players back with a focused weekend deposit offer.'],
                'cta_label' => ['en' => 'View reload'],
                'image_url' => '/banners/banner-4.png',
                'link_type' => BannerLinkType::BONUS,
                'link_target' => null,
                'bonus_code' => 'RELOAD_50_WEEKEND',
                'audience' => BannerAudience::AUTHENTICATED,
                'sort_order' => 4,
            ],
            [
                'seed_key' => 'weekly-cashback',
                'title' => ['en' => 'Weekly Cashback'],
                'subtitle' => ['en' => 'Showcase loss-based cashback as part of the retention toolkit.'],
                'cta_label' => ['en' => 'View cashback'],
                'image_url' => '/banners/banner-5.png',
                'link_type' => BannerLinkType::BONUS,
                'link_target' => null,
                'bonus_code' => 'CASHBACK_10_WEEKLY',
                'audience' => BannerAudience::AUTHENTICATED,
                'sort_order' => 5,
            ],
            [
                'seed_key' => 'admin-demo',
                'title' => ['en' => 'Admin demo'],
                'subtitle' => ['en' => 'Inspect operator controls for players, wallets, payments, and rules.'],
                'cta_label' => ['en' => 'Open admin'],
                'image_url' => '/banners/banner-6.png',
                'link_type' => BannerLinkType::EXTERNAL,
                'link_target' => 'https://admin.tsadacasino.local/login',
                'bonus_code' => null,
                'audience' => BannerAudience::ALL,
                'sort_order' => 6,
            ],
        ];

        foreach ($banners as $bannerData) {
            $bonusId = null;

            if ($bannerData['bonus_code'] !== null) {
                $bonusId = Bonus::query()
                    ->where('code', $bannerData['bonus_code'])
                    ->value('id');
            }

            $linkType = $bannerData['link_type'];
            $linkTarget = $bannerData['link_target'];

            if ($linkType === BannerLinkType::BONUS && $bonusId === null) {
                $linkType = BannerLinkType::INTERNAL;
                $linkTarget = '/promotions';
            }

            $banner = Banner::query()->updateOrCreate([
                'image_url' => $bannerData['image_url'],
            ], [
                'title' => $bannerData['title'],
                'subtitle' => $bannerData['subtitle'],
                'cta_label' => $bannerData['cta_label'],
                'link_type' => $linkType,
                'link_target' => $linkTarget,
                'bonus_id' => $bonusId,
                'status' => BannerStatus::ACTIVE,
                'starts_at' => null,
                'ends_at' => null,
                'audience' => $bannerData['audience'],
                'metadata' => [
                    'seed_key' => $bannerData['seed_key'],
                ],
            ]);

            $homeCarousel->items()->updateOrCreate([
                'banner_id' => $banner->id,
            ], [
                'sort_order' => $bannerData['sort_order'],
                'is_active' => true,
                'starts_at' => null,
                'ends_at' => null,
            ]);
        }
    }
}
