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

// Load the dataset and render the user selection page.
$loader = new DataLoader();
$dataset = $loader->load();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>ShopHub - Select User</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</head>
<body class="bg-light">

<div class="container py-5">

    <div class="text-center mb-4">
        <h1>ShopHub</h1>
        <p class="text-muted">Your personalized shopping experience</p>
    </div>

    <div class="card shadow-sm mx-auto" style="max-width: 500px;">
        <div class="card-body">

            <h4 class="mb-4 text-center">Select User</h4>

            <form method="get" action="recommend.php">

                <div class="mb-3">
                    <label class="form-label">User</label>
                    <select name="user_id" class="form-select" required>
                        <option value="">Choose user...</option>
                        <?php foreach ($dataset->usersById as $id => $user): ?>
                            <option value="<?= $id ?>">
                                <?= $id ?> (<?= $user['country'] ?>, age <?= $user['age'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label">Number of recommendations</label>
                    <input type="number" name="k" class="form-control" value="5" min="3" max="10">
                </div>

                <button class="btn btn-primary w-100">Show Recommendations</button>

            </form>

        </div>
    </div>

</div>

</body>
</html>