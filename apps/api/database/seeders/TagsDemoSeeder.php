<?php

namespace Database\Seeders;

use App\Models\Tag;
use Illuminate\Database\Seeder;

class TagsDemoSeeder extends Seeder
{
    public function run(): void
    {
        $tags = [
            [
                'code' => 'high_roller',
                'name' => 'High Roller',
                'description' => 'User exceeded high-value deposit threshold.',
                'is_active' => true,
            ],
            [
                'code' => 'vip_candidate',
                'name' => 'VIP Candidate',
                'description' => 'User is a candidate for VIP segmentation.',
                'is_active' => true,
            ],
            [
                'code' => 'inactive_14d',
                'name' => 'Inactive 14d',
                'description' => 'No deposit activity in the last 14 days.',
                'is_active' => true,
            ],
            [
                'code' => 'bonus_hunter',
                'name' => 'Bonus Hunter',
                'description' => 'User demonstrates bonus-focused behavior.',
                'is_active' => true,
            ],
            [
                'code' => 'live_casino_player',
                'name' => 'Live Casino Player',
                'description' => 'User has active live casino engagement.',
                'is_active' => true,
            ],
            [
                'code' => 'high_activity',
                'name' => 'High Activity',
                'description' => 'User triggered high-frequency activity rule.',
                'is_active' => true,
            ],
        ];

        foreach ($tags as $tag) {
            Tag::query()->updateOrCreate(
                ['code' => $tag['code']],
                $tag,
            );
        }
    }
}
