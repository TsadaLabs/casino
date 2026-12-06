<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            CurrencySeeder::class,
            CountrySeeder::class,
            LanguageSeeder::class,
            ProviderSeeder::class,
            ProviderCurrencyRouteSeeder::class,
            BonusDemoSeeder::class,
            BannerDemoSeeder::class,
            RulesDemoSeeder::class,
            TagsDemoSeeder::class,
            RuleTagOutcomesDemoSeeder::class,
            FooterContentSeeder::class,
        ]);
    }
}
