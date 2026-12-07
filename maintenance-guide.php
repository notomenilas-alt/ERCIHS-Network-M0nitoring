<?php
require_once __DIR__ . '/lib/bootstrap.php';

$pageTitle = 'Maintenance Guide - ERCIHS';
$navPrefix = 'index.php#';

$steps     = [];
$dataError = false;

try {
    $steps = db()->query(
        'SELECT step_number, title, description FROM maintenance_steps ORDER BY step_number'
    )->fetchAll();
} catch (Throwable $error) {
    error_log('ERCIHS maintenance page: ' . $error->getMessage());
    $dataError = true;
}

include __DIR__ . '/lib/header.php';
?>

    <!-- CONTENT -->
    <section class="section">

        <p class="eyebrow">
            MAINTENANCE GUIDE
        </p>

        <h1>
            Basic Network Maintenance Guide
        </h1>

        <?php if ($dataError): ?>

        <p>The guide is temporarily unavailable. Please try again later.</p>

        <?php endif; ?>

        <?php foreach ($steps as $step): ?>

        <div class="maintenance-record">

            <h3>
                <?= e($step['step_number']) ?>. <?= e($step['title']) ?>
            </h3>

            <p>
                <?= e($step['description']) ?>
            </p>

        </div>

        <?php endforeach; ?>


        <br>


        <a
            href="index.php#maintenance"
            class="view-link">

            ← Back to Maintenance

        </a>

    </section>

<?php include __DIR__ . '/lib/footer.php'; ?>
