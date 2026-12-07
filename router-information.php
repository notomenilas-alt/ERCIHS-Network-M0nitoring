<?php
require_once __DIR__ . '/lib/bootstrap.php';

$pageTitle = 'Router Information - ERCIHS';
$navPrefix = 'index.php#';

$devices   = [];
$dataError = false;

try {
    $devices = db()->query(
        'SELECT d.name, d.device_type, d.purpose, d.status, d.monitoring_status,
                d.last_checked_at, b.name AS building_name
         FROM network_devices d
         JOIN buildings b ON b.id = d.building_id
         ORDER BY b.code, d.name'
    )->fetchAll();
} catch (Throwable $error) {
    error_log('ERCIHS router page: ' . $error->getMessage());
    $dataError = true;
}

include __DIR__ . '/lib/header.php';
?>

    <!-- CONTENT -->
    <section class="section">

        <p class="eyebrow">
            NETWORK DEVICES
        </p>

        <h1>
            Router Information
        </h1>

        <p>
            Monitored routers and their current status.
        </p>

        <?php if ($dataError): ?>

        <p>Router information is temporarily unavailable. Please try again later.</p>

        <?php elseif (!$devices): ?>

        <p>No monitored devices have been added yet.</p>

        <?php endif; ?>

        <?php foreach ($devices as $device): ?>

        <div class="maintenance-record">

            <h3>
                <?= e($device['name']) ?>
            </h3>

            <p>
                <strong>Location:</strong>
                <?= e($device['building_name']) ?>
            </p>

            <p>
                <strong>Status:</strong>
                <span class="status-pill <?= e(status_pill_class($device['status'])) ?>">
                    <?= e(device_status_label($device['status'])) ?>
                </span>
            </p>

            <p>
                <strong>Device Type:</strong>
                <?= e($device['device_type'] === 'router' ? 'Network Router' : ucfirst($device['device_type'])) ?>
            </p>

            <p>
                <strong>Monitoring Status:</strong>
                <?= e($device['monitoring_status'] === 'active' ? 'Active' : 'Inactive') ?>
            </p>

            <p>
                <strong>Last Checked:</strong>
                <?= e($device['last_checked_at'] ? date('M j, Y g:i A', strtotime($device['last_checked_at'])) : 'Never') ?>
            </p>

            <p>
                <strong>Purpose:</strong>
                <?= e($device['purpose'] ?: 'Not specified') ?>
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
