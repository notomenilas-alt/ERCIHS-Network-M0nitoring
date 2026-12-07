<?php
require_once __DIR__ . '/../lib/auth.php';

$currentAdmin = require_login();
$pdo = db();

$monitoringLabels = ['active' => 'Active', 'inactive' => 'Inactive'];

$errors    = [];
$editingId = 0;
$form      = [
    'name'              => '',
    'zabbix_host'       => '',
    'building_id'       => '',
    'purpose'           => '',
    'ip_address'        => '',
    'monitoring_status' => 'active',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'delete') {
        $stmt = $pdo->prepare('DELETE FROM network_devices WHERE id = :id');
        $stmt->execute([':id' => (int) ($_POST['id'] ?? 0)]);

        update_building_statuses($pdo);

        add_flash('success', 'Device deleted.');
        redirect('devices.php');
    }

    if ($action === 'save') {
        $editingId = (int) ($_POST['id'] ?? 0);

        $form = [
            'name'              => trim((string) ($_POST['name'] ?? '')),
            'zabbix_host'       => trim((string) ($_POST['zabbix_host'] ?? '')),
            'building_id'       => trim((string) ($_POST['building_id'] ?? '')),
            'purpose'           => trim((string) ($_POST['purpose'] ?? '')),
            'ip_address'        => trim((string) ($_POST['ip_address'] ?? '')),
            'monitoring_status' => (string) ($_POST['monitoring_status'] ?? ''),
        ];

        if ($form['name'] === '' || mb_strlen($form['name']) > 100) {
            $errors[] = 'Enter a device name of up to 100 characters.';
        }

        if (mb_strlen($form['zabbix_host']) > 128) {
            $errors[] = 'The Zabbix host name must be 128 characters or fewer.';
        }

        if (mb_strlen($form['purpose']) > 255) {
            $errors[] = 'The purpose must be 255 characters or fewer.';
        }

        if (!isset($monitoringLabels[$form['monitoring_status']])) {
            $errors[] = 'Choose whether monitoring is active.';
        }

        $buildingId = (int) $form['building_id'];

        $check = $pdo->prepare('SELECT COUNT(*) FROM buildings WHERE id = :id');
        $check->execute([':id' => $buildingId]);

        if ($buildingId === 0 || (int) $check->fetchColumn() === 0) {
            $errors[] = 'Choose a building.';
        }

        if ($form['ip_address'] !== ''
            && filter_var($form['ip_address'], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            $errors[] = 'Enter a valid IPv4 address such as 192.168.1.1, or leave the field empty.';
        }

        if (!$errors) {
            $zabbixHost = $form['zabbix_host'] === '' ? null : $form['zabbix_host'];
            $ip         = $form['ip_address'] === '' ? null : $form['ip_address'];
            $purpose    = $form['purpose'] === '' ? null : $form['purpose'];

            if ($editingId > 0) {
                $current = $pdo->prepare('SELECT zabbix_host FROM network_devices WHERE id = :id');
                $current->execute([':id' => $editingId]);
                $oldZabbixHost = $current->fetchColumn();   // false when the device does not exist

                if ($oldZabbixHost === false) {
                    $errors[] = 'That device no longer exists.';
                } else {
                    $update = $pdo->prepare(
                        'UPDATE network_devices
                         SET name = :name, zabbix_host = :zabbix_host, building_id = :building_id,
                             purpose = :purpose, ip_address = :ip, monitoring_status = :monitoring
                         WHERE id = :id'
                    );
                    $update->execute([
                        ':name'        => $form['name'],
                        ':zabbix_host' => $zabbixHost,
                        ':building_id' => $buildingId,
                        ':purpose'     => $purpose,
                        ':ip'          => $ip,
                        ':monitoring'  => $form['monitoring_status'],
                        ':id'          => $editingId,
                    ]);

                    // A different Zabbix host has its own history, so import it from the start.
                    if ($oldZabbixHost !== $zabbixHost) {
                        $reset = $pdo->prepare('UPDATE network_devices SET zabbix_last_clock = NULL WHERE id = :id');
                        $reset->execute([':id' => $editingId]);
                    }
                }
            } else {
                $insert = $pdo->prepare(
                    "INSERT INTO network_devices
                        (building_id, name, zabbix_host, device_type, purpose, ip_address, monitoring_status)
                     VALUES (:building_id, :name, :zabbix_host, 'router', :purpose, :ip, :monitoring)"
                );
                $insert->execute([
                    ':building_id' => $buildingId,
                    ':name'        => $form['name'],
                    ':zabbix_host' => $zabbixHost,
                    ':purpose'     => $purpose,
                    ':ip'          => $ip,
                    ':monitoring'  => $form['monitoring_status'],
                ]);
            }

            if (!$errors) {
                update_building_statuses($pdo);

                add_flash('success', 'Device saved.');
                redirect('devices.php');
            }
        }
    }
}

// Load a device into the form when editing
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && isset($_GET['edit'])) {
    $editingId = (int) $_GET['edit'];

    $stmt = $pdo->prepare(
        'SELECT name, zabbix_host, building_id, purpose, ip_address, monitoring_status
         FROM network_devices WHERE id = :id'
    );
    $stmt->execute([':id' => $editingId]);
    $row = $stmt->fetch();

    if ($row) {
        $form = [
            'name'              => $row['name'],
            'zabbix_host'       => (string) $row['zabbix_host'],
            'building_id'       => (string) $row['building_id'],
            'purpose'           => (string) $row['purpose'],
            'ip_address'        => (string) $row['ip_address'],
            'monitoring_status' => $row['monitoring_status'],
        ];
    } else {
        $editingId = 0;
        $errors[] = 'That device no longer exists.';
    }
}

$buildings = $pdo->query('SELECT id, code, name FROM buildings ORDER BY code')->fetchAll();

$devices = $pdo->query(
    'SELECT d.id, d.name, d.zabbix_host, d.purpose, d.ip_address, d.status, d.latency_ms,
            d.monitoring_status, b.code AS building_code
     FROM network_devices d
     JOIN buildings b ON b.id = d.building_id
     ORDER BY b.code, d.name'
)->fetchAll();

$adminTitle = 'Devices';

include __DIR__ . '/../lib/admin_header.php';
?>

        <?php if ($errors): ?>

        <div class="flash flash-error">
            <?php foreach ($errors as $problem): ?>
                <div><?= e($problem) ?></div>
            <?php endforeach; ?>
        </div>

        <?php endif; ?>

        <h2><?= $editingId > 0 ? 'Edit device' : 'Add a device' ?></h2>

        <form method="post" action="devices.php" class="admin-form">

            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" value="<?= (int) $editingId ?>">

            <div class="form-row">
                <label for="name">Name</label>
                <input id="name" name="name" type="text" maxlength="100" value="<?= e($form['name']) ?>" required>
            </div>

            <div class="form-row">
                <label for="zabbix_host">Zabbix host name</label>
                <input id="zabbix_host" name="zabbix_host" type="text" maxlength="128" value="<?= e($form['zabbix_host']) ?>">
                <span class="form-help">
                    The host name exactly as it appears in Zabbix. Leave empty to use the name above.
                </span>
            </div>

            <div class="form-row">
                <label for="building_id">Building</label>
                <select id="building_id" name="building_id" required>
                    <option value="">Choose a building</option>
                    <?php foreach ($buildings as $building): ?>
                    <option value="<?= (int) $building['id'] ?>"<?= $form['building_id'] === (string) $building['id'] ? ' selected' : '' ?>><?= e($building['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-row">
                <label for="purpose">Purpose</label>
                <input id="purpose" name="purpose" type="text" maxlength="255" value="<?= e($form['purpose']) ?>">
            </div>

            <div class="form-row">
                <label for="ip_address">IP address (for your reference)</label>
                <input id="ip_address" name="ip_address" type="text" maxlength="15"
                       placeholder="e.g. 192.168.1.1" value="<?= e($form['ip_address']) ?>">
                <span class="form-help">
                    This is not used for checks. Set the address on the host in Zabbix.
                </span>
            </div>

            <div class="form-row">
                <label for="monitoring_status">Monitoring</label>
                <select id="monitoring_status" name="monitoring_status">
                    <?php foreach ($monitoringLabels as $value => $label): ?>
                    <option value="<?= e($value) ?>"<?= $form['monitoring_status'] === $value ? ' selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-actions">
                <button type="submit" class="main-button">Save device</button>
                <?php if ($editingId > 0): ?>
                <a href="devices.php" class="link-button">Cancel</a>
                <?php endif; ?>
            </div>

        </form>


        <h2>All devices</h2>

        <div class="table-wrap">
        <table class="admin-table">
            <thead>
                <tr>
                    <th>Device</th>
                    <th>Building</th>
                    <th>Zabbix host</th>
                    <th>Monitoring</th>
                    <th>Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$devices): ?>
                <tr><td colspan="6">No devices yet.</td></tr>
            <?php endif; ?>
            <?php foreach ($devices as $device): ?>
                <tr>
                    <td>
                        <?= e($device['name']) ?>
                        <div class="form-help"><?= e($device['purpose'] ?: '') ?></div>
                    </td>
                    <td><?= e($device['building_code']) ?></td>
                    <td>
                        <?= e(zabbix_host_name($device)) ?>
                        <?php if (trim((string) $device['zabbix_host']) === ''): ?>
                        <div class="form-help">Same as name</div>
                        <?php endif; ?>
                    </td>
                    <td><?= $device['monitoring_status'] === 'active' ? 'Active' : 'Inactive' ?></td>
                    <td>
                        <span class="status-pill <?= e(status_pill_class($device['status'])) ?>">
                            <?= e(device_status_label($device['status'])) ?>
                        </span>
                        <?php if ($device['status'] !== 'unknown'): ?>
                        <span class="form-help"><?= e(latency_label($device['latency_ms'])) ?></span>
                        <?php endif; ?>
                    </td>
                    <td class="row-actions">
                        <a href="devices.php?edit=<?= (int) $device['id'] ?>" class="link-button">Edit</a>
                        <form method="post" action="devices.php" class="inline-form"
                              onsubmit="return confirm('Delete this device and its check history? This cannot be undone.');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int) $device['id'] ?>">
                            <button type="submit" class="link-button danger-text">Delete</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>

<?php include __DIR__ . '/../lib/admin_footer.php'; ?>
