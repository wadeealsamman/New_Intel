<?php
declare(strict_types=1);

namespace App\Recommend;

final class GeneticAlgorithm
{
    private array $fitnessCache = [];

    public function __construct(
        private int $populationSize = 30,
        private int $generations = 35,
        private float $crossoverRate = 0.85,
        private float $mutationRate = 0.20,
        private int $eliteCount = 2
    ) {}

    public function run(int $k, array $candidateProductIds, callable $fitnessFn): array
    {
        // Run the GA search to find the best subset of candidate items.
        // Keep only unique candidates to avoid duplicate chromosomes.
        $candidateProductIds = array_values(array_unique($candidateProductIds));

        if (count($candidateProductIds) < $k) {
            $chrom = array_slice($candidateProductIds, 0, $k);
            return ['chromosome' => $chrom, 'fitness' => (float)$fitnessFn($chrom)];
        }

        $population = $this->initPopulation($k, $candidateProductIds);
        $scored = $this->scorePopulation($population, $fitnessFn);

        $bestFitness = -INF;
        $stagnant = 0;

        for ($gen = 0; $gen < $this->generations; $gen++) {

            usort($scored, fn($a, $b) => $b['fitness'] <=> $a['fitness']);

            if ($scored[0]['fitness'] > $bestFitness) {
                $bestFitness = $scored[0]['fitness'];
                $stagnant = 0;
            } else {
                $stagnant++;
            }

            if ($stagnant >= 7) break;

            $next = array_slice($scored, 0, min($this->eliteCount, count($scored)));

            $seen = [];
            foreach ($next as $n) {
                $seen[implode('-', $n['chromosome'])] = true;
            }

            while (count($next) < $this->populationSize) {

                $p1 = $this->tournamentPick($scored);
                $p2 = $this->tournamentPick($scored);

                $child = $p1['chromosome'];

                if ($this->rand01() < $this->crossoverRate) {
                    $child = $this->crossover($p1['chromosome'], $p2['chromosome'], $k);
                }

                if ($this->rand01() < $this->mutationRate) {
                    $child = $this->mutate($child, $candidateProductIds);
                }

                $key = implode('-', $child);
                if (!isset($seen[$key])) {
                    $next[] = ['chromosome' => $child, 'fitness' => 0.0];
                    $seen[$key] = true;
                }
            }

            $population = array_map(fn($x) => $x['chromosome'], $next);
            $scored = $this->scorePopulation($population, $fitnessFn);
        }

        usort($scored, fn($a, $b) => $b['fitness'] <=> $a['fitness']);
        return $scored[0];
    }

    private function initPopulation(int $k, array $candidateProductIds): array
    {
        // Initialize a population of random candidate solutions.
        $pop = [];
        for ($i = 0; $i < $this->populationSize; $i++) {
            $pop[] = $this->randomChromosome($k, $candidateProductIds);
        }
        return $pop;
    }

    private function randomChromosome(int $k, array $candidateProductIds): array
    {
        // Build one random chromosome of k unique items.
        $pool = $candidateProductIds;
        shuffle($pool);
        return array_slice($pool, 0, $k);
    }

    private function scorePopulation(array $population, callable $fitnessFn): array
    {
        // Evaluate and cache fitness scores for each chromosome.
        $out = [];

        foreach ($population as $chrom) {
            $key = implode('-', $chrom);

            if (!isset($this->fitnessCache[$key])) {
                $this->fitnessCache[$key] = (float)$fitnessFn($chrom);
            }

            $out[] = [
                'chromosome' => $chrom,
                'fitness' => $this->fitnessCache[$key]
            ];
        }

        return $out;
    }

    private function tournamentPick(array $scored, int $tSize = 4): array
    {
        // Select a parent using tournament selection, with occasional random choice.
        if (random_int(0, 100) < 10) {
            return $scored[random_int(0, count($scored) - 1)];
        }

        $best = null;
        $n = count($scored);

        for ($i = 0; $i < $tSize; $i++) {
            $cand = $scored[random_int(0, $n - 1)];
            if ($best === null || $cand['fitness'] > $best['fitness']) {
                $best = $cand;
            }
        }

        return $best;
    }

    private function crossover(array $a, array $b, int $k): array
    {
        // Combine two parents while preserving unique genes.
        $child = [];
        $set = [];

        for ($i = 0; $i < $k; $i++) {
            $gene = (random_int(0, 1) === 0 ? $a[$i] : $b[$i]) ?? $a[$i] ?? $b[$i];

            if (!isset($set[$gene])) {
                $child[] = $gene;
                $set[$gene] = true;
            }
        }

        foreach (array_merge($a, $b) as $pid) {
            if (count($child) >= $k) break;
            if (!isset($set[$pid])) {
                $child[] = $pid;
                $set[$pid] = true;
                
            }
        }

        return $child;
    }

    private function mutate(array $chrom, array $pool): array
    {
        // Randomly swap a few genes to introduce variation.
        if (!$chrom) return $chrom;

        $mutations = random_int(1, 2);
        $set = array_fill_keys($chrom, true);

        for ($m = 0; $m < $mutations; $m++) {
            $i = random_int(0, count($chrom) - 1);

            for ($t = 0; $t < 8; $t++) {
                $pid = $pool[random_int(0, count($pool) - 1)];
                if (!isset($set[$pid])) {
                    unset($set[$chrom[$i]]);
                    $chrom[$i] = $pid;
                    $set[$pid] = true;
                    break;
                }
            }
        }

        return array_values($chrom);
    }

    private function rand01(): float
    {
        // Generate a random probability value between 0 and 1.
        return random_int(0, 1_000_000) / 1_000_000;
    }
}