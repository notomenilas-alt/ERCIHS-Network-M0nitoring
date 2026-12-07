<?php
require_once __DIR__ . '/../lib/auth.php';

$currentAdmin = require_login();
$pdo = db();

// "Run device checks now" button
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    try {
        $result = run_device_checks($pdo, true);
        add_flash(($result['zabbix_ok'] ?? true) ? 'success' : 'warning', $result['message']);
    } catch (DeviceCheckException $error) {
        add_flash('error', $error->getMessage());
    } catch (Throwable $error) {
        error_log('ERCIHS admin device check: ' . $error->getMessage());
        add_flash('error', 'Device checks could not run. See the server log.');
    }

    redirect('index.php');
}

$adminTitle = 'Dashboard';

$snapshot = get_status_snapshot($pdo);

$deviceCounts = $pdo->query(
    'SELECT COUNT(*) AS total,
            SUM(monitoring_status = \'active\') AS active,
            SUM(ip_address IS NULL) AS without_ip
     FROM network_devices'
)->fetch();

$activeAdvisories = (int) $pdo->query('SELECT COUNT(*) FROM advisories WHERE is_active = 1')->fetchColumn();
$lastChecked      = $pdo->query('SELECT MAX(last_checked_at) FROM network_devices')->fetchColumn();

include __DIR__ . '/../lib/admin_header.php';
?>

        <p>Overall status: <strong><?= e($snapshot['overall_status']) ?></strong></p>

        <div class="stat-grid">

            <div class="stat-card">
                <span>Active devices</span>
                <strong><?= (int) $deviceCounts['active'] ?></strong>
            </div>

            <div class="stat-card">
                <span>Devices without an IP</span>
                <strong><?= (int) $deviceCounts['without_ip'] ?></strong>
            </div>

            <div class="stat-card">
                <span>Active advisories</span>
                <strong><?= $activeAdvisories ?></strong>
            </div>

            <div class="stat-card">
                <span>Last device check</span>
                <strong class="stat-small"><?= e($lastChecked ? date('M j, g:i A', strtotime($lastChecked)) : 'Never') ?></strong>
            </div>

        </div>

        <form method="post" action="index.php" class="inline-form action-form">
            <?= csrf_field() ?>
            <button type="submit" class="main-button">Run device checks now</button>
        </form>

        <h2>Buildings</h2>

        <div class="table-wrap">
        <table class="admin-table">
            <thead>
                <tr>
                    <th>Building</th>
                    <th>Status</th>
                    <th>Uptime (30 days)</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($snapshot['buildings'] as $building): ?>
                <tr>
                    <td><?= e($building['name']) ?></td>
                    <td>
                        <span class="status-pill <?= e(status_pill_class($building['status'])) ?>">
                            <?= e(building_status_label($building['status'])) ?>
                        </span>
                    </td>
                    <td><?= e(format_percent($building['uptime_percent'])) ?>%</td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>

        <h2>Devices</h2>

        <div class="table-wrap">
        <table class="admin-table">
            <thead>
                <tr>
                    <th>Device</th>
                    <th>Building</th>
                    <th>Status</th>
                    <th>Response</th>
                    <th>Last checked</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($snapshot['devices'] as $device): ?>
                <tr>
                    <td><?= e($device['name']) ?></td>
                    <td><?= e($device['building_code']) ?></td>
                    <td>
                        <span class="status-pill <?= e(status_pill_class($device['status'])) ?>">
                            <?= e(device_status_label($device['status'])) ?>
                        </span>
                    </td>
                    <td><?= e(latency_label($device['latency_ms'])) ?></td>
                    <td><?= e($device['last_checked_at'] ? date('M j, g:i A', strtotime($device['last_checked_at'])) : 'Never') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>

<?php include __DIR__ . '/../lib/admin_footer.php'; ?>
