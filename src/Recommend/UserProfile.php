<?php
declare(strict_types=1);

namespace App\Recommend;

final class UserProfile
{
    /**
     * @param array<string, float> $categoryAffinity category => normalized score [-1..1]
     * @param array<string, float> $avgRatingByCategory category => avg rating (1..5)
     * @param array<string> $topViewedCategories
     * @param array<string> $topClickedCategories
     * @param array<string> $topPurchasedCategories
     * @param array<string> $badCategories
     * @param array<int, true> $purchasedProductIdsSet
     */
    public function __construct(
        public int $userId,
        public array $categoryAffinity,
        public array $avgRatingByCategory,
        public float $preferredPriceMean,
        public array $topViewedCategories,
        public array $topClickedCategories,
        public array $topPurchasedCategories,
        public array $badCategories,
        public array $purchasedProductIdsSet
    ) {}
}

