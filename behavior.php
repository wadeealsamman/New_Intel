<?php
declare(strict_types=1);

spl_autoload_register(function ($class) {
    $baseDir = __DIR__ . '/src/';
    $class = str_replace('App\\', '', $class);
    $file = $baseDir . str_replace('\\', '/', $class) . '.php';

    if (file_exists($file)) {
        require $file;
    }
});

use App\Data\Database;

$userId = (int)($_POST['user_id'] ?? 0);
$productId = (int)($_POST['product_id'] ?? 0);
$action = (string)($_POST['action'] ?? '');
$return = (string)($_POST['return'] ?? 'catalog.php');

$allowedActions = ['viewed', 'clicked', 'purchased'];
$return = in_array($return, ['catalog.php', 'recommend.php'], true) ? $return : 'catalog.php';
$redirect = sprintf('%s?user_id=%d', $return, $userId);

// Validate and record the submitted user behavior.

if ($userId <= 0 || $productId <= 0 || !in_array($action, $allowedActions, true)) {
    header('Location: ' . $redirect . '&error=Invalid+interaction');
    exit;
}

$viewed = 0;
$clicked = 0;
$purchased = 0;

switch ($action) {
    case 'viewed':
        $viewed = 1;
        $message = 'Product view recorded.';
        break;
    case 'clicked':
        $viewed = 1;
        $clicked = 1;
        $message = 'Product click recorded.';
        break;
    case 'purchased':
        $viewed = 1;
        $clicked = 1;
        $purchased = 1;
        $message = 'Product purchase recorded.';
        break;
    default:
        header('Location: ' . $redirect . '&error=Invalid+interaction');
        exit;
}

$db = (new Database())->getConnection();
$stmt = $db->prepare('SELECT COUNT(*) FROM products WHERE product_id = :product_id');
$stmt->execute([':product_id' => $productId]);
if ($stmt->fetchColumn() === '0') {
    header('Location: ' . $redirect . '&error=Unknown+product');
    exit;
}

$stmt = $db->prepare('SELECT COUNT(*) FROM behavior WHERE user_id = :user_id AND product_id = :product_id');
$stmt->execute([':user_id' => $userId, ':product_id' => $productId]);
$exists = $stmt->fetchColumn() > 0;

if ($exists) {
    $stmt = $db->prepare(
        'UPDATE behavior SET viewed = GREATEST(viewed, :viewed), clicked = GREATEST(clicked, :clicked), purchased = GREATEST(purchased, :purchased) WHERE user_id = :user_id AND product_id = :product_id'
    );
    $stmt->execute([
        ':viewed' => $viewed,
        ':clicked' => $clicked,
        ':purchased' => $purchased,
        ':user_id' => $userId,
        ':product_id' => $productId,
    ]);
} else {
    $stmt = $db->prepare(
        'INSERT INTO behavior (user_id, product_id, viewed, clicked, purchased) VALUES (:user_id, :product_id, :viewed, :clicked, :purchased)'
    );
    $stmt->execute([
        ':user_id' => $userId,
        ':product_id' => $productId,
        ':viewed' => $viewed,
        ':clicked' => $clicked,
        ':purchased' => $purchased,
    ]);
}

header('Location: ' . $redirect . '&msg=' . urlencode($message));
exit;
