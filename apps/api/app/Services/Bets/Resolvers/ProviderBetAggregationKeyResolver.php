<?php

namespace App\Services\Bets\Resolvers;

use App\Models\SlotegratorTransaction;

interface ProviderBetAggregationKeyResolver
{
    public function resolve(SlotegratorTransaction $transaction): BetAggregationResolution;
}
