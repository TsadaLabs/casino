<?php

namespace App\Http\Controllers\Api\Public;

use App\Http\Controllers\Controller;
use App\Http\Resources\CountryResource;
use App\Models\Country;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PublicCountryController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $countries = Country::query()
            ->where('is_enabled', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return CountryResource::collection($countries);
    }

    public function supported(): AnonymousResourceCollection
    {
        $countries = Country::query()
            ->where('is_enabled', true)
            ->where('is_restricted', false)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return CountryResource::collection($countries);
    }
}
