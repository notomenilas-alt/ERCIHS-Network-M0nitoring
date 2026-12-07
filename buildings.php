<?php
require_once __DIR__ . '/../lib/auth.php';

$currentAdmin = require_login();
$pdo = db();

$statusLabels = [
    'operational' => 'Operational',
    'unstable'    => 'Unstable',
    'problem'     => 'Problem Detected',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $buildingId = (int) ($_POST['id'] ?? 0);
    $status     = (string) ($_POST['status'] ?? '');

    if (!isset($statusLabels[$status])) {
        add_flash('error', 'Choose a valid status.');
    } else {
        // Re-check on the server: a building with monitored devices gets its status from them.
        $count = $pdo->prepare(
            "SELECT COUNT(*) FROM network_devices WHERE building_id = :id AND monitoring_status = 'active'"
        );
        $count->execute([':id' => $buildingId]);
        $devices = (int) $count->fetchColumn();

        if ($devices > 0) {
            add_flash('error', "This building's status comes from its {$devices} monitored device(s). Change the devices instead.");
        } else {
            $update = $pdo->prepare('UPDATE buildings SET status = :status WHERE id = :id');
            $update->execute([':status' => $status, ':id' => $buildingId]);

            add_flash('success', 'Building status updated.');
        }
    }

    redirect('buildings.php');
}

$adminTitle = 'Buildings';

$buildings = $pdo->query(
    "SELECT b.id, b.code, b.name, b.status, b.uptime_percent,
            (SELECT COUNT(*) FROM network_devices d
             WHERE d.building_id = b.id AND d.monitoring_status = 'active') AS device_count
     FROM buildings b
     ORDER BY b.code"
)->fetchAll();

include __DIR__ . '/../lib/admin_header.php';
?>

        <p>
            A building with monitored devices shows the status of those devices. Only a building
            with no active devices can be set by hand here.
        </p>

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
            <?php foreach ($buildings as $building): ?>
                <tr>
                    <td><?= e($building['name']) ?></td>
                    <td>
                        <?php if ((int) $building['device_count'] > 0): ?>

                        <span class="status-pill <?= e(status_pill_class($building['status'])) ?>">
                            <?= e(building_status_label($building['status'])) ?>
                        </span>
                        <span class="form-help">Set by <?= (int) $building['device_count'] ?> device(s)</span>

                        <?php else: ?>

                        <form method="post" action="buildings.php" class="inline-form">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= (int) $building['id'] ?>">
                            <select name="status" aria-label="Status for <?= e($building['name']) ?>">
                                <?php foreach ($statusLabels as $value => $label): ?>
                                <option value="<?= e($value) ?>"<?= $building['status'] === $value ? ' selected' : '' ?>><?= e($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" class="main-button small">Save</button>
                        </form>

                        <?php endif; ?>
                    </td>
                    <td><?= e(format_percent($building['uptime_percent'])) ?>%</td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>

<?php include __DIR__ . '/../lib/admin_footer.php'; ?>
