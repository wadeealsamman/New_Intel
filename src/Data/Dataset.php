<?php
declare(strict_types=1);

namespace App\Data;

final class Dataset
{
    /**
     * @param array<int, array{user_id:int, age:int, country:string}> $usersById
     * @param array<int, array{product_id:int, category:string, price:float}> $productsById
     * @param array<int, array<int, int>> $ratingsByUserProduct
     * @param array<int, array<int, array{viewed:int, clicked:int, purchased:int}>> $behaviorByUserProduct
     * @param array<int, array<int, true>> $purchasedByUser
     * @param array{users:int, products:int, ratings:int, behavior:int} $counts
     */
    public function __construct(
        public array $usersById,
        public array $productsById,
        public array $ratingsByUserProduct,
        public array $behaviorByUserProduct,
        public array $purchasedByUser,
        public array $counts
    ) {}
}
