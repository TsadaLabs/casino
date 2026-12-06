<?php

namespace App\Services\Bets\Resolvers;

class BetAggregationResolution
{
    public function __construct(
        public readonly string $source,
        public readonly string $aggregationKey,
        /** @var array<string, mixed> */
        public readonly array $context = [],
    ) {
    }
}
