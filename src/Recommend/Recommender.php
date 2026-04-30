<?php
declare(strict_types=1);

namespace App\Recommend;

use App\Data\Dataset;
use RuntimeException;

final class Recommender
{
    public function __construct(private Dataset $ds) {}

    /**
     * @return array{
     *   profile: array<string,mixed>,
     *   baseline: array{items: array<int, array<string,mixed>>, fitness: float},
     *   ga: array{items: array<int, array<string,mixed>>, fitness: float}
     * }
     */
    public function recommendForUser(int $userId, int $k = 5): array
    {
        // Build profile, select candidates, and compare baseline vs GA recommendations.
        if (!isset($this->ds->usersById[$userId])) {
            throw new RuntimeException("Unknown user_id: {$userId}");
        }

        $profile = $this->buildUserProfile($userId);
        $candidateProductIds = $this->buildCandidatePool($profile, max(120, $k * 25));

        $baselineChrom = $this->baselineTopK($profile, $candidateProductIds, $k);
        $baselineFitness = $this->fitness($profile, $baselineChrom);

        $ga = new GeneticAlgorithm(
            populationSize: 30,
            generations: 35,
            crossoverRate: 0.85,
            mutationRate: 0.25,
            eliteCount: 2
        );

        $best = $ga->run($k, $candidateProductIds, fn(array $chrom) => $this->fitness($profile, $chrom));
        $gaChrom = $best['chromosome'];
        $gaFitness = (float)$best['fitness'];

        return [
            'profile' => [
                'top_viewed_categories' => $profile->topViewedCategories,
                'top_clicked_categories' => $profile->topClickedCategories,
                'top_purchased_categories' => $profile->topPurchasedCategories,
                'preferred_price_mean' => $profile->preferredPriceMean,
                'bad_categories' => $profile->badCategories,
            ],
            'baseline' => [
                'items' => $this->decorate($profile, $baselineChrom),
                'fitness' => $baselineFitness,
            ],
            'ga' => [
                'items' => $this->decorate($profile, $gaChrom, withReason: true),
                'fitness' => $gaFitness,
            ],
        ];
    }

    private function buildUserProfile(int $userId): UserProfile
    {
        // Summarize user behavior and ratings to infer affinities and price preference.
        $behavior = $this->ds->behaviorByUserProduct[$userId] ?? [];
        $ratings = $this->ds->ratingsByUserProduct[$userId] ?? [];
        $purchasedSet = $this->ds->purchasedByUser[$userId] ?? [];

        $viewByCat = [];
        $clickByCat = [];
        $purchaseByCat = [];
        $priceSamples = [];

        foreach ($behavior as $pid => $b) {
            if (!isset($this->ds->productsById[$pid])) continue;
            $cat = $this->ds->productsById[$pid]['category'];
            $price = (float)$this->ds->productsById[$pid]['price'];

            $viewByCat[$cat] = ($viewByCat[$cat] ?? 0) + (int)$b['viewed'];
            $clickByCat[$cat] = ($clickByCat[$cat] ?? 0) + (int)$b['clicked'];
            $purchaseByCat[$cat] = ($purchaseByCat[$cat] ?? 0) + (int)$b['purchased'];

            if (((int)$b['clicked']) > 0 || ((int)$b['purchased']) > 0) {
                $priceSamples[] = $price;
            }
        }

        $avgRatingByCat = [];
        $ratingSum = [];
        $ratingCnt = [];
        foreach ($ratings as $pid => $r) {
            if (!isset($this->ds->productsById[$pid])) continue;
            $cat = $this->ds->productsById[$pid]['category'];
            $ratingSum[$cat] = ($ratingSum[$cat] ?? 0.0) + (float)$r;
            $ratingCnt[$cat] = ($ratingCnt[$cat] ?? 0) + 1;
        }
        foreach ($ratingCnt as $cat => $cnt) {
            $avgRatingByCat[$cat] = $ratingSum[$cat] / max(1, $cnt);
        }

        $preferredPriceMean = $this->mean($priceSamples) ?? $this->fallbackPriceMean();

        $topViewed = $this->topKeys($viewByCat, 3);
        $topClicked = $this->topKeys($clickByCat, 3);
        $topPurchased = $this->topKeys($purchaseByCat, 3);

        $badCats = [];
        foreach ($avgRatingByCat as $cat => $avg) {
            if ($avg <= 2.5) $badCats[] = $cat;
        }

        $categoryAffinity = [];
        $allCats = array_unique(array_merge(
            array_keys($viewByCat),
            array_keys($clickByCat),
            array_keys($purchaseByCat),
            array_keys($avgRatingByCat)
        ));
        foreach ($allCats as $cat) {
            $v = (float)($viewByCat[$cat] ?? 0);
            $c = (float)($clickByCat[$cat] ?? 0);
            $p = (float)($purchaseByCat[$cat] ?? 0);
            $r = (float)($avgRatingByCat[$cat] ?? 3.0);
            $categoryAffinity[$cat] = (0.15 * $v) + (0.60 * $c) + (1.20 * $p) + (0.80 * ($r - 3.0));
        }

        $maxAbs = 0.0;
        foreach ($categoryAffinity as $s) $maxAbs = max($maxAbs, abs($s));
        if ($maxAbs > 0) {
            foreach ($categoryAffinity as $cat => $s) {
                $categoryAffinity[$cat] = $s / $maxAbs;
            }
        }

        return new UserProfile(
            userId: $userId,
            categoryAffinity: $categoryAffinity,
            avgRatingByCategory: $avgRatingByCat,
            preferredPriceMean: $preferredPriceMean,
            topViewedCategories: $topViewed,
            topClickedCategories: $topClicked,
            topPurchasedCategories: $topPurchased,
            badCategories: array_values(array_unique($badCats)),
            purchasedProductIdsSet: $purchasedSet
        );
    }

    /** @return array<int> */
    private function buildCandidatePool(UserProfile $profile, int $limit = 150): array
    {
        // Filter and prioritize products that fit the user's profile.
        $preferCats = array_values(array_unique(array_merge(
            $profile->topPurchasedCategories,
            $profile->topClickedCategories,
            $profile->topViewedCategories
        )));
        if (!$preferCats) $preferCats = array_keys($profile->categoryAffinity);

        $mean = $profile->preferredPriceMean;
        $minP = max(0.0, $mean * 0.45);
        $maxP = $mean * 1.85;

        $pool = [];
        foreach ($this->ds->productsById as $pid => $p) {
            if (isset($profile->purchasedProductIdsSet[$pid])) continue;
            $cat = $p['category'];
            $price = (float)$p['price'];
            if ($preferCats && !in_array($cat, $preferCats, true)) continue;
            if (in_array($cat, $profile->badCategories, true)) continue;
            if ($price < $minP || $price > $maxP) continue;
            $pool[] = (int)$pid;
        }

        if (count($pool) < $limit) {
            foreach ($this->ds->productsById as $pid => $p) {
                if (count($pool) >= $limit) break;
                if (isset($profile->purchasedProductIdsSet[$pid])) continue;
                $cat = $p['category'];
                if (in_array($cat, $profile->badCategories, true)) continue;
                if (!in_array((int)$pid, $pool, true)) $pool[] = (int)$pid;
            }
        }

        shuffle($pool);
        return array_slice($pool, 0, max($limit, 80));
    }

    /** @param array<int> $candidateProductIds @return array<int> */
    private function baselineTopK(UserProfile $profile, array $candidateProductIds, int $k): array
    {
        // Rank candidates by score and return top k items as a baseline.
        $scored = [];
        foreach ($candidateProductIds as $pid) $scored[$pid] = $this->itemScore($profile, $pid);
        arsort($scored);
        return array_slice(array_keys($scored), 0, $k);
    }

    /** @param array<int> $chrom */
    private function fitness(UserProfile $profile, array $chrom): float
    {
        // Score a recommendation set by relevance, diversity, and penalty terms.
        if (!$chrom) return -1e9;

        $sum = 0.0;
        $cats = [];
        foreach ($chrom as $pid) {
            $sum += $this->itemScore($profile, $pid);
            $cat = $this->ds->productsById[$pid]['category'] ?? '';
            if ($cat !== '') $cats[$cat] = ($cats[$cat] ?? 0) + 1;
        }

        $uniqueCats = count($cats);
        $divBonus = min(1.0, $uniqueCats / 3.0) * 0.8;

        $repeatPenalty = 0.0;
        foreach ($cats as $cnt) if ($cnt >= 3) $repeatPenalty += 0.3 * ($cnt - 2);

        $dupPenalty = (count($chrom) - count(array_unique($chrom))) * 1.0;

        return ($sum / max(1, count($chrom))) + $divBonus - $repeatPenalty - $dupPenalty;
    }

    private function itemScore(UserProfile $profile, int $productId): float
    {
        // Compute how well a single product matches the user profile.
        $p = $this->ds->productsById[$productId] ?? null;
        if (!$p) return -10.0;

        $cat = (string)$p['category'];
        $price = (float)$p['price'];

        $aff = (float)($profile->categoryAffinity[$cat] ?? 0.0);
        $avgR = (float)($profile->avgRatingByCategory[$cat] ?? 3.0);
        $ratingBoost = ($avgR - 3.0) / 2.0;

        $priceFit = $this->priceFit($price, $profile->preferredPriceMean);
        $priceBoost = ($priceFit - 0.5) * 0.8;

        $b = $this->ds->behaviorByUserProduct[$profile->userId][$productId] ?? null;
        $behaviorBoost = 0.0;
        if ($b) {
            $behaviorBoost += ((int)$b['clicked'] > 0) ? 0.6 : 0.0;
            $behaviorBoost += ((int)$b['viewed'] > 0) ? 0.2 : 0.0;
            if ((int)$b['purchased'] > 0) $behaviorBoost -= 2.0;
        }

        $badPenalty = in_array($cat, $profile->badCategories, true) ? 1.0 : 0.0;

        return (1.2 * $aff) + (0.9 * $ratingBoost) + (0.7 * $priceBoost) + $behaviorBoost - $badPenalty;
    }

    private function priceFit(float $price, float $mean): float
    {
        // Convert price distance into a similarity score relative to the user's mean.
        if ($mean <= 0.0) return 0.5;
        $diff = abs($price - $mean) / max(1.0, $mean);
        return exp(-1.0 * $diff);
    }

    private function mean(array $xs): ?float
    {
        if (!$xs) return null;
        $s = 0.0; $n = 0;
        foreach ($xs as $v) { $s += (float)$v; $n++; }
        return $n ? ($s / $n) : null;
    }

    private function fallbackPriceMean(): float
    {
        $s = 0.0; $n = 0;
        foreach ($this->ds->productsById as $p) { $s += (float)$p['price']; $n++; }
        return $n ? ($s / $n) : 0.0;
    }

    /** @param array<string,int|float> $map @return array<int,string> */
    private function topKeys(array $map, int $n): array
    {
        // Return the keys for the top n values in a map.
        arsort($map);
        return array_slice(array_keys($map), 0, $n);
    }

    /**
     * @param array<int> $productIds
     * @return array<int, array<string,mixed>>
     */
    private function decorate(UserProfile $profile, array $productIds, bool $withReason = false): array
    {
        // Add item metadata and optional explanation for each recommended product.
        $out = [];
        foreach ($productIds as $pid) {
            $p = $this->ds->productsById[$pid] ?? null;
            if (!$p) continue;
            $score = $this->itemScore($profile, $pid);
            $row = [
                'product_id' => (int)$pid,
                'category' => (string)$p['category'],
                'price' => (float)$p['price'],
                'score' => $score,
            ];
            if ($withReason) $row['reason'] = $this->reason($profile, $pid);
            $out[] = $row;
        }
        return $out;
    }

    private function reason(UserProfile $profile, int $pid): string
    {
        // Build a short textual reason why this item matches the profile.
        $p = $this->ds->productsById[$pid] ?? null;
        if (!$p) return '';
        $cat = (string)$p['category'];
        $parts = [];

        if (in_array($cat, $profile->topPurchasedCategories, true)) $parts[] = "Your purchased category";
        else if (in_array($cat, $profile->topClickedCategories, true)) $parts[] = "Category you click often";
        else if (in_array($cat, $profile->topViewedCategories, true)) $parts[] = "Category you view often";

        $priceFit = $this->priceFit((float)$p['price'], $profile->preferredPriceMean);
        if ($priceFit >= 0.7) $parts[] = "Price close to your preference";

        $avgR = (float)($profile->avgRatingByCategory[$cat] ?? 3.0);
        if ($avgR >= 4.0) $parts[] = "High ratings in this category";

        $b = $this->ds->behaviorByUserProduct[$profile->userId][$pid] ?? null;
        if ($b && ((int)$b['clicked'] > 0)) $parts[] = "You have clicked this before";

        return $parts ? implode(' + ', $parts) : "Matches your profile";
    }
}

