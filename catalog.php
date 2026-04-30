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

// Load user and product data for the catalog page.
$userId = (int)($_GET['user_id'] ?? 0);
if ($userId <= 0) {
    die('Invalid user');
}

$loader = new DataLoader();
$dataset = $loader->load();
$user = $dataset->usersById[$userId] ?? null;
if (!$user) {
    die('Unknown user');
}

$message = trim((string)($_GET['msg'] ?? ''));
$error = trim((string)($_GET['error'] ?? ''));

$products = array_slice($dataset->productsById, 0, 30, true);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>ShopHub - Product Catalog</title>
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
                    <a class="nav-link active" href="catalog.php?user_id=<?= $userId ?>">Catalog</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="recommend.php?user_id=<?= $userId ?>">Recommendations</a>
                </li>
            </ul>
        </div>
    </div>
</nav>

<div class="container py-5">
    <div class="mb-4">
        <h3>Product Catalog</h3>
        <p class="text-muted">Age: <?= $user['age'] ?> | Country: <?= $user['country'] ?></p>
        <p>Click on products to record your interactions. This helps us recommend better products.</p>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-success"><?= htmlspecialchars($message, ENT_QUOTES) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error, ENT_QUOTES) ?></div>
    <?php endif; ?>

    <div class="row">
        <?php foreach ($products as $product): ?>
            <div class="col-md-4 col-sm-6 mb-4">
                <div class="card h-100 shadow-sm">
                    <div class="card-body d-flex flex-column">
                        <h5 class="card-title"><?= htmlspecialchars($product['product_name'], ENT_QUOTES) ?></h5>
                        <p class="card-text text-muted"><?= htmlspecialchars($product['category'], ENT_QUOTES) ?></p>
                        <p class="card-text fw-bold">$<?= number_format($product['price'], 2) ?></p>
                        <div class="mt-auto">
                            <div class="d-flex gap-2 flex-wrap">
                                <?php foreach (['viewed' => 'View', 'clicked' => 'Click', 'purchased' => 'Purchase'] as $action => $label): ?>
                                    <form method="post" action="behavior.php" class="m-0">
                                        <input type="hidden" name="user_id" value="<?= $userId ?>">
                                        <input type="hidden" name="product_id" value="<?= $product['product_id'] ?>">
                                        <input type="hidden" name="action" value="<?= $action ?>">
                                        <input type="hidden" name="return" value="catalog.php">
                                        <button type="submit" class="btn btn-sm btn-outline-<?= $action === 'purchased' ? 'success' : ($action === 'clicked' ? 'primary' : 'secondary') ?>"><?= $label ?></button>
                                    </form>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

</div>

</body>
</html>
