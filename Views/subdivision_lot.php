<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Block <?= (int) $lot['block_no'] ?>, Lot <?= (int) $lot['lot_no'] ?> | Greenside Homes</title>
    <link rel="icon" type="image/jpeg" href="Assets/logogreenside.jpg">
    <link rel="stylesheet" href="Assets/style.css">
</head>
<body class="subdivision-lot-page">
    <main class="subdivision-lot-container">
        <header class="subdivision-lot-header">
            <div>
                <span class="eyebrow">SUBDIVISION LOT</span>
                <h1>Block <?= (int) $lot['block_no'] ?>, Lot <?= (int) $lot['lot_no'] ?></h1>
            </div>
            <a class="button button-primary" href="index.php?page=admin">Back to site map</a>
        </header>

        <section class="admin-card">
            <dl class="subdivision-lot-summary">
                <div>
                    <dt>Lot ID</dt>
                    <dd><?= e($lot['svg_id']) ?></dd>
                </div>
                <div>
                    <dt>Occupancy</dt>
                    <dd><?= e(str_replace('-', ' ', $lot['occupancy_status'])) ?></dd>
                </div>
                <div>
                    <dt>Dues status</dt>
                    <dd><?= e($lot['dues_status'] ?? 'No demo dues data') ?></dd>
                </div>
            </dl>

            <p><strong><?= (int) $lot['open_concerns'] ?></strong> open community concern<?= (int) $lot['open_concerns'] === 1 ? '' : 's' ?></p>

            <div class="subdivision-lot-residents">
                <h2>Resident accounts (<?= count($lot['users']) ?>)</h2>
                <?php if ($lot['users'] === []): ?>
                    <p class="muted-copy">No approved or pending resident accounts are linked to this lot.</p>
                <?php else: ?>
                    <?php foreach ($lot['users'] as $resident): ?>
                        <div class="subdivision-lot-resident">
                            <strong><?= e($resident['full_name']) ?></strong>
                            <span><?= e($resident['email']) ?></span>
                            <small><?= e(ucfirst($resident['occupancy_type'])) ?> · <?= e(ucfirst($resident['status'])) ?></small>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </section>
    </main>
</body>
</html>
