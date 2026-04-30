<?php
declare(strict_types=1);

namespace App\Data;

use PDO;
use PDOException;

final class DataLoader
{
    private PDO $pdo;

    public function __construct()
    {
        try {
            $this->pdo = new PDO(
                "mysql:host=localhost;dbname=recommendation_system;charset=utf8",
                "root",
                "",
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
            );
        } catch (PDOException $e) {
            die("Database connection failed");
        }
    }

    public function load(): Dataset
    {
        $usersById = [];
        foreach ($this->pdo->query("SELECT user_id, age, country FROM users") as $r) {
            $id = (int)$r['user_id'];
            if ($id > 0) {
                $usersById[$id] = [
                    'user_id' => $id,
                    'age' => (int)$r['age'],
                    'country' => (string)$r['country'],
                ];
            }
        }

        $productsById = [];
        foreach ($this->pdo->query("SELECT product_id, product_name, category, price FROM products") as $r) {
            $pid = (int)$r['product_id'];
            if ($pid > 0) {
                $productsById[$pid] = [
                    'product_id' => $pid,
                    'product_name' => (string)$r['product_name'],
                    'category' => (string)$r['category'],
                    'price' => (float)$r['price'],
                ];
            }
        }

        $ratingsByUserProduct = [];
        foreach ($this->pdo->query("SELECT user_id, product_id, rating FROM ratings") as $r) {
            $uid = (int)$r['user_id'];
            $pid = (int)$r['product_id'];
            $rating = (int)$r['rating'];

            if ($uid <= 0 || $pid <= 0 || !isset($productsById[$pid])) {
                continue;
            }

            $prev = $ratingsByUserProduct[$uid][$pid] ?? null;
            if ($prev === null || $rating > $prev) {
                $ratingsByUserProduct[$uid][$pid] = $rating;
            }
        }

        $behaviorByUserProduct = [];
        $purchasedByUser = [];

        foreach ($this->pdo->query("SELECT user_id, product_id, viewed, clicked, purchased FROM behavior") as $r) {
            $uid = (int)$r['user_id'];
            $pid = (int)$r['product_id'];

            if ($uid <= 0 || $pid <= 0 || !isset($productsById[$pid])) {
                continue;
            }

            $prev = $behaviorByUserProduct[$uid][$pid] ?? [
                'viewed' => 0,
                'clicked' => 0,
                'purchased' => 0
            ];

            $viewed = max($prev['viewed'], (int)$r['viewed']);
            $clicked = max($prev['clicked'], (int)$r['clicked']);
            $purchased = max($prev['purchased'], (int)$r['purchased']);

            $behaviorByUserProduct[$uid][$pid] = [
                'viewed' => $viewed,
                'clicked' => $clicked,
                'purchased' => $purchased,
            ];

            if ($purchased > 0) {
                $purchasedByUser[$uid][$pid] = true;
            }
        }

        $counts = [
            'users' => count($usersById),
            'products' => count($productsById),
            'ratings' => array_sum(array_map('count', $ratingsByUserProduct)),
            'behavior' => array_sum(array_map('count', $behaviorByUserProduct)),
        ];

        return new Dataset(
            $usersById,
            $productsById,
            $ratingsByUserProduct,
            $behaviorByUserProduct,
            $purchasedByUser,
            $counts
        );
    }
}