<?php
require_once __DIR__ . '/lib/bootstrap.php';

$pageTitle = 'Cable Maintenance - ERCIHS';
$navPrefix = 'index.php#';

$records   = [];
$dataError = false;

try {
    $records = db()->query(
        'SELECT b.name AS building_name, c.cable_type, c.location, c.status,
                c.last_inspection, c.next_inspection
         FROM cable_records c
         JOIN buildings b ON b.id = c.building_id
         ORDER BY b.code, c.id'
    )->fetchAll();
} catch (Throwable $error) {
    error_log('ERCIHS cable page: ' . $error->getMessage());
    $dataError = true;
}

include __DIR__ . '/lib/header.php';
?>

    <!-- CONTENT -->
    <section class="section">

        <p class="eyebrow">
            NETWORK MAINTENANCE
        </p>

        <h1>
            Cable Maintenance Records
        </h1>

        <p>
            Cable installation and inspection records for the ERCIHS network.
        </p>

        <?php if ($dataError): ?>

        <p>Records are temporarily unavailable. Please try again later.</p>

        <?php elseif (!$records): ?>

        <p>No cable records have been added yet.</p>

        <?php endif; ?>

        <?php foreach ($records as $record): ?>

        <div class="maintenance-record">

            <h3>
                <?= e($record['building_name']) ?>
            </h3>

            <p>
                <strong>Cable Type:</strong>
                <?= e($record['cable_type']) ?>
            </p>

            <p>
                <strong>Location:</strong>
                <?= e($record['location']) ?>
            </p>

            <p>
                <strong>Status:</strong>
                <span class="status-pill <?= e(status_pill_class($record['status'])) ?>">
                    <?= e(cable_status_label($record['status'])) ?>
                </span>
            </p>

            <p>
                <strong>Last Inspection:</strong>
                <?= e(format_month($record['last_inspection'])) ?>
            </p>

            <p>
                <strong>Next Inspection:</strong>
                <?= e(format_month($record['next_inspection'])) ?>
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
