<?php
require_once __DIR__ . '/../lib/auth.php';

$currentAdmin = require_login();
$pdo = db();

$statusLabels = ['good' => 'Good', 'fair' => 'Fair', 'poor' => 'Poor', 'needs_repair' => 'Needs Repair'];
$statusPill   = ['good' => 'operational', 'fair' => 'unstable', 'poor' => 'problem', 'needs_repair' => 'problem'];

// "2026-09" becomes "2026-09-01". An empty value gives null. Anything else that is not a month gives false.
function month_to_date(string $value)
{
    if ($value === '') {
        return null;
    }

    return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) ? $value . '-01' : false;
}

$errors    = [];
$editingId = 0;
$form = [
    'building_id'      => '',
    'location'         => '',
    'cable_type'       => 'Ethernet Cable',
    'status'           => 'good',
    'last_inspection'  => '',
    'next_inspection'  => '',
    'notes'            => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'delete') {
        $stmt = $pdo->prepare('DELETE FROM cable_records WHERE id = :id');
        $stmt->execute([':id' => (int) ($_POST['id'] ?? 0)]);

        add_flash('success', 'Cable record deleted.');
        redirect('cable-records.php');
    }

    if ($action === 'save') {
        $editingId = (int) ($_POST['id'] ?? 0);

        $form = [
            'building_id'     => trim((string) ($_POST['building_id'] ?? '')),
            'location'        => trim((string) ($_POST['location'] ?? '')),
            'cable_type'      => trim((string) ($_POST['cable_type'] ?? '')),
            'status'          => (string) ($_POST['status'] ?? ''),
            'last_inspection' => trim((string) ($_POST['last_inspection'] ?? '')),
            'next_inspection' => trim((string) ($_POST['next_inspection'] ?? '')),
            'notes'           => trim((string) ($_POST['notes'] ?? '')),
        ];

        $buildingId = (int) $form['building_id'];

        $check = $pdo->prepare('SELECT COUNT(*) FROM buildings WHERE id = :id');
        $check->execute([':id' => $buildingId]);

        if ($buildingId === 0 || (int) $check->fetchColumn() === 0) {
            $errors[] = 'Choose a building.';
        }

        if ($form['location'] === '' || mb_strlen($form['location']) > 150) {
            $errors[] = 'Enter a location of up to 150 characters.';
        }

        if ($form['cable_type'] === '' || mb_strlen($form['cable_type']) > 50) {
            $errors[] = 'Enter a cable type of up to 50 characters.';
        }

        if (!isset($statusLabels[$form['status']])) {
            $errors[] = 'Choose a status.';
        }

        $lastInspection = month_to_date($form['last_inspection']);
        $nextInspection = month_to_date($form['next_inspection']);

        if ($lastInspection === false) {
            $errors[] = 'The last inspection must be a month, such as 2026-09.';
        }

        if ($nextInspection === false) {
            $errors[] = 'The next inspection must be a month, such as 2026-12.';
        }

        if (!$errors) {
            $values = [
                ':building_id'      => $buildingId,
                ':location'         => $form['location'],
                ':cable_type'       => $form['cable_type'],
                ':status'           => $form['status'],
                ':last_inspection'  => $lastInspection,
                ':next_inspection'  => $nextInspection,
                ':notes'            => $form['notes'] === '' ? null : $form['notes'],
            ];

            if ($editingId > 0) {
                $stmt = $pdo->prepare(
                    'UPDATE cable_records
                     SET building_id = :building_id, location = :location, cable_type = :cable_type,
                         status = :status, last_inspection = :last_inspection,
                         next_inspection = :next_inspection, notes = :notes
                     WHERE id = :id'
                );
                $stmt->execute($values + [':id' => $editingId]);
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO cable_records
                        (building_id, location, cable_type, status, last_inspection, next_inspection, notes)
                     VALUES
                        (:building_id, :location, :cable_type, :status, :last_inspection, :next_inspection, :notes)'
                );
                $stmt->execute($values);
            }

            add_flash('success', 'Cable record saved.');
            redirect('cable-records.php');
        }
    }
}

// Load a record into the form when editing
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && isset($_GET['edit'])) {
    $editingId = (int) $_GET['edit'];

    $stmt = $pdo->prepare(
        'SELECT building_id, location, cable_type, status, last_inspection, next_inspection, notes
         FROM cable_records WHERE id = :id'
    );
    $stmt->execute([':id' => $editingId]);
    $row = $stmt->fetch();

    if ($row) {
        $form = [
            'building_id'     => (string) $row['building_id'],
            'location'        => $row['location'],
            'cable_type'      => $row['cable_type'],
            'status'          => $row['status'],
            'last_inspection' => $row['last_inspection'] ? substr($row['last_inspection'], 0, 7) : '',
            'next_inspection' => $row['next_inspection'] ? substr($row['next_inspection'], 0, 7) : '',
            'notes'           => (string) $row['notes'],
        ];
    } else {
        $editingId = 0;
        $errors[] = 'That cable record no longer exists.';
    }
}

$buildings = $pdo->query('SELECT id, code, name FROM buildings ORDER BY code')->fetchAll();

$records = $pdo->query(
    'SELECT c.id, c.location, c.cable_type, c.status, c.last_inspection, c.next_inspection,
            b.name AS building_name
     FROM cable_records c
     JOIN buildings b ON b.id = c.building_id
     ORDER BY b.code, c.id'
)->fetchAll();

$adminTitle = 'Cable Records';

include __DIR__ . '/../lib/admin_header.php';
?>

        <?php if ($errors): ?>

        <div class="flash flash-error">
            <?php foreach ($errors as $problem): ?>
                <div><?= e($problem) ?></div>
            <?php endforeach; ?>
        </div>

        <?php endif; ?>

        <h2><?= $editingId > 0 ? 'Edit cable record' : 'Add a cable record' ?></h2>

        <form method="post" action="cable-records.php" class="admin-form">

            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" value="<?= (int) $editingId ?>">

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
                <label for="location">Location</label>
                <input id="location" name="location" type="text" maxlength="150" value="<?= e($form['location']) ?>" required>
            </div>

            <div class="form-row">
                <label for="cable_type">Cable type</label>
                <input id="cable_type" name="cable_type" type="text" maxlength="50" value="<?= e($form['cable_type']) ?>" required>
            </div>

            <div class="form-row">
                <label for="status">Condition</label>
                <select id="status" name="status">
                    <?php foreach ($statusLabels as $value => $label): ?>
                    <option value="<?= e($value) ?>"<?= $form['status'] === $value ? ' selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-row">
                <label for="last_inspection">Last inspection</label>
                <input id="last_inspection" name="last_inspection" type="month" value="<?= e($form['last_inspection']) ?>">
            </div>

            <div class="form-row">
                <label for="next_inspection">Next inspection</label>
                <input id="next_inspection" name="next_inspection" type="month" value="<?= e($form['next_inspection']) ?>">
            </div>

            <div class="form-row">
                <label for="notes">Notes (not shown on the public site)</label>
                <textarea id="notes" name="notes"><?= e($form['notes']) ?></textarea>
            </div>

            <div class="form-actions">
                <button type="submit" class="main-button">Save record</button>
                <?php if ($editingId > 0): ?>
                <a href="cable-records.php" class="link-button">Cancel</a>
                <?php endif; ?>
            </div>

        </form>


        <h2>All cable records</h2>

        <div class="table-wrap">
        <table class="admin-table">
            <thead>
                <tr>
                    <th>Building</th>
                    <th>Location</th>
                    <th>Cable type</th>
                    <th>Condition</th>
                    <th>Last inspection</th>
                    <th>Next inspection</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$records): ?>
                <tr><td colspan="7">No cable records yet.</td></tr>
            <?php endif; ?>
            <?php foreach ($records as $record): ?>
                <tr>
                    <td><?= e($record['building_name']) ?></td>
                    <td><?= e($record['location']) ?></td>
                    <td><?= e($record['cable_type']) ?></td>
                    <td>
                        <span class="status-pill <?= e($statusPill[$record['status']] ?? 'unknown') ?>">
                            <?= e($statusLabels[$record['status']] ?? $record['status']) ?>
                        </span>
                    </td>
                    <td><?= e(format_month($record['last_inspection'])) ?></td>
                    <td><?= e(format_month($record['next_inspection'])) ?></td>
                    <td class="row-actions">
                        <a href="cable-records.php?edit=<?= (int) $record['id'] ?>" class="link-button">Edit</a>
                        <form method="post" action="cable-records.php" class="inline-form"
                              onsubmit="return confirm('Delete this cable record? This cannot be undone.');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int) $record['id'] ?>">
                            <button type="submit" class="link-button danger-text">Delete</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>

<?php include __DIR__ . '/../lib/admin_footer.php'; ?>
