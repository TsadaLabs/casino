<?php

namespace Database\Seeders;

use App\Models\Country;
use Illuminate\Database\Seeder;

class CountrySeeder extends Seeder
{
    /**
     * Common country phone prefixes for core markets.
     * Fallback is null for countries not in this map.
     *
     * @var array<string, string>
     */
    private const PHONE_CODES = [
        'AE' => '+971',
        'AM' => '+374',
        'AR' => '+54',
        'AT' => '+43',
        'AU' => '+61',
        'AZ' => '+994',
        'BD' => '+880',
        'BE' => '+32',
        'BG' => '+359',
        'BH' => '+973',
        'BR' => '+55',
        'BY' => '+375',
        'CA' => '+1',
        'CH' => '+41',
        'CL' => '+56',
        'CN' => '+86',
        'CO' => '+57',
        'CY' => '+357',
        'CZ' => '+420',
        'DE' => '+49',
        'DK' => '+45',
        'EE' => '+372',
        'EG' => '+20',
        'ES' => '+34',
        'FI' => '+358',
        'FR' => '+33',
        'GB' => '+44',
        'GE' => '+995',
        'GH' => '+233',
        'GR' => '+30',
        'HK' => '+852',
        'HR' => '+385',
        'HU' => '+36',
        'ID' => '+62',
        'IE' => '+353',
        'IL' => '+972',
        'IN' => '+91',
        'IT' => '+39',
        'JP' => '+81',
        'KE' => '+254',
        'KG' => '+996',
        'KZ' => '+7',
        'LT' => '+370',
        'LU' => '+352',
        'LV' => '+371',
        'MA' => '+212',
        'MD' => '+373',
        'ME' => '+382',
        'MN' => '+976',
        'MX' => '+52',
        'MY' => '+60',
        'NG' => '+234',
        'NL' => '+31',
        'NO' => '+47',
        'NP' => '+977',
        'NZ' => '+64',
        'PE' => '+51',
        'PH' => '+63',
        'PK' => '+92',
        'PL' => '+48',
        'PT' => '+351',
        'QA' => '+974',
        'RO' => '+40',
        'RS' => '+381',
        'RU' => '+7',
        'SA' => '+966',
        'SE' => '+46',
        'SG' => '+65',
        'SI' => '+386',
        'SK' => '+421',
        'TH' => '+66',
        'TM' => '+993',
        'TR' => '+90',
        'TW' => '+886',
        'UA' => '+380',
        'US' => '+1',
        'UZ' => '+998',
        'VN' => '+84',
        'ZA' => '+27',
    ];

    /**
     * A small restricted list for compliance defaults.
     *
     * @var array<string>
     */
    private const RESTRICTED = ['CU', 'IR', 'KP', 'SY'];

    public function run(): void
    {
        $countries = $this->loadCountries();
        asort($countries);

        $sortOrder = 1;

        foreach ($countries as $code => $name) {
            Country::query()->updateOrCreate(
                ['code' => strtoupper($code)],
                [
                    'name' => $name,
                    'phone_code' => self::PHONE_CODES[strtoupper($code)] ?? null,
                    'is_restricted' => in_array(strtoupper($code), self::RESTRICTED, true),
                    'is_enabled' => true,
                    'sort_order' => $sortOrder++,
                ],
            );
        }
    }

    /**
     * @return array<string, string>
     */
    private function loadCountries(): array
    {
        $bundle = \ResourceBundle::create('en', 'ICUDATA-region');

        if (!$bundle instanceof \ResourceBundle) {
            return [
                'AE' => 'United Arab Emirates',
                'DE' => 'Germany',
                'GB' => 'United Kingdom',
                'RU' => 'Russia',
                'US' => 'United States',
            ];
        }

        $countriesBundle = $bundle->get('Countries');

        if (!$countriesBundle instanceof \ResourceBundle) {
            return [];
        }

        $countries = [];

        foreach ($countriesBundle as $code => $name) {
            if (!is_string($code) || !is_string($name)) {
                continue;
            }

            if (!preg_match('/^[A-Z]{2}$/', $code)) {
                continue;
            }

            $countries[$code] = $name;
        }

        return $countries;
    }
}
