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

use App\Data\DataLoader;
use App\Recommend\Recommender;

// Load recommendations for the selected user.
$userId = (int)($_GET['user_id'] ?? 0);
$k = (int)($_GET['k'] ?? 5);

if ($userId <= 0) {
    die("Invalid user");
}

$loader = new DataLoader();
$dataset = $loader->load();

$recommender = new Recommender($dataset);
$result = $recommender->recommendForUser($userId, $k);

$user = $dataset->usersById[$userId] ?? null;
$message = trim((string)($_GET['msg'] ?? ''));
$error = trim((string)($_GET['error'] ?? ''));
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>ShopHub - Recommendations</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</head>
<body class="bg-light">

<nav class="navbar navbar-expand-lg navbar-dark bg-primary">
    <div class="container">
        <a class="navbar-brand" href="index.php">ShopHub</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav ms-auto">
                <li class="nav-item">
                    <a class="nav-link" href="index.php">Home</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="catalog.php?user_id=<?= $userId ?>">Catalog</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link active" href="recommend.php?user_id=<?= $userId ?>&k=<?= $k ?>">Recommendations</a>
                </li>
            </ul>
        </div>
    </div>
</nav>

<div class="container py-5">

    <div class="mb-4">
        <h3>User <?= $userId ?> Recommendations</h3>

        <?php if ($user): ?>
            <p class="text-muted">
                Age: <?= $user['age'] ?> |
                Country: <?= $user['country'] ?>
            </p>
        <?php endif; ?>

        <?php if ($message): ?>
            <div class="alert alert-success"><?= htmlspecialchars($message, ENT_QUOTES) ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-danger"><?= htmlspecialchars($error, ENT_QUOTES) ?></div>
        <?php endif; ?>
    </div>

    <!-- GA -->
    <div class="card mb-4 shadow-sm">
        <div class="card-body">
            <h5>Recommended Products</h5>

            <ul class="list-group list-group-flush">
                <?php foreach ($result['ga']['items'] as $item): ?>
                    <li class="list-group-item">
                        <div class="d-flex align-items-center">
                            <div class="flex-grow-1">
                                <strong><?= htmlspecialchars($dataset->productsById[$item['product_id']]['product_name'], ENT_QUOTES) ?></strong><br>
                                <small class="text-muted"><?= $dataset->productsById[$item['product_id']]['category'] ?> | $<?= number_format($dataset->productsById[$item['product_id']]['price'], 2) ?></small><br>
                                <small>Score: <?= round($item['score'], 2) ?> | <?= $item['reason'] ?></small>
                            </div>
                            <div class="ms-3">
                                <div class="d-flex gap-1 flex-wrap">
                                    <?php foreach (['viewed' => 'View', 'clicked' => 'Click', 'purchased' => 'Purchase'] as $action => $label): ?>
                                        <form method="post" action="behavior.php" class="m-0">
                                            <input type="hidden" name="user_id" value="<?= $userId ?>">
                                            <input type="hidden" name="product_id" value="<?= $item['product_id'] ?>">
                                            <input type="hidden" name="action" value="<?= $action ?>">
                                            <input type="hidden" name="return" value="recommend.php">
                                            <button type="submit" class="btn btn-sm btn-outline-<?= $action === 'purchased' ? 'success' : ($action === 'clicked' ? 'primary' : 'secondary') ?>"><?= $label ?></button>
                                        </form>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>

            <p class="mt-3"><strong>Fitness:</strong> <?= round($result['ga']['fitness'], 3) ?></p>
        </div>
    </div>

    <!-- Profile -->
    <div class="card shadow-sm">
        <div class="card-body">
            <h5>User Profile</h5>

            <p><strong>Top Viewed:</strong> <?= implode(', ', $result['profile']['top_viewed_categories']) ?></p>
            <p><strong>Top Clicked:</strong> <?= implode(', ', $result['profile']['top_clicked_categories']) ?></p>
            <p><strong>Top Purchased:</strong> <?= implode(', ', $result['profile']['top_purchased_categories']) ?></p>
            <p><strong>Preferred Price:</strong> <?= round($result['profile']['preferred_price_mean'], 2) ?></p>
        </div>
    </div>

    <div class="mt-4">
        <a href="index.php" class="btn btn-secondary">Back to Home</a>
    </div>

</div>

</body>
</html>