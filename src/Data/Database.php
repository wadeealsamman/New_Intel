<?php
namespace App\Data;

use PDO;
use PDOException;

class Database {
    private PDO $conn;

    public function __construct() {
        $host = "sql302.ezyro.com";
        $db   = "ezyro_41791274_recommendation_system";
        $user = "ezyro_41791274";
        $pass = "97c194768e";
        $charset = "utf8mb4";

        $dsn = "mysql:host=$host;dbname=$db;charset=$charset";

        try {
            $this->conn = new PDO($dsn, $user, $pass);
            $this->conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        } catch (PDOException $e) {
            die("DB +  Connection failed: " . $e->getMessage());
        }
    }

    public function getConnection(): PDO {
        return $this->conn;
    }
}
