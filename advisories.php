<?php
require_once __DIR__ . '/../lib/auth.php';

$currentAdmin = require_login();
$pdo = db();

$severityLabels = ['info' => 'Info', 'warning' => 'Warning', 'critical' => 'Critical'];
$severityPill   = ['info' => 'operational', 'warning' => 'unstable', 'critical' => 'problem'];

$errors    = [];
$editingId = 0;
$form      = ['title' => '', 'message' => '', 'severity' => 'info', 'building_id' => '', 'is_active' => 1];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'delete') {
        $stmt = $pdo->prepare('DELETE FROM advisories WHERE id = :id');
        $stmt->execute([':id' => (int) ($_POST['id'] ?? 0)]);

        add_flash('success', 'Advisory deleted.');
        redirect('advisories.php');
    }

    if ($action === 'save') {
        $editingId = (int) ($_POST['id'] ?? 0);

        $form = [
            'title'       => trim((string) ($_POST['title'] ?? '')),
            'message'     => trim((string) ($_POST['message'] ?? '')),
            'severity'    => (string) ($_POST['severity'] ?? ''),
            'building_id' => trim((string) ($_POST['building_id'] ?? '')),
            'is_active'   => isset($_POST['is_active']) ? 1 : 0,
        ];

        if ($form['title'] === '' || mb_strlen($form['title']) > 150) {
            $errors[] = 'Enter a title of up to 150 characters.';
        }

        if ($form['message'] === '') {
            $errors[] = 'Enter a message.';
        }

        if (!isset($severityLabels[$form['severity']])) {
            $errors[] = 'Choose a severity.';
        }

        $buildingId = null;

        if ($form['building_id'] !== '') {
            $buildingId = (int) $form['building_id'];

            $check = $pdo->prepare('SELECT COUNT(*) FROM buildings WHERE id = :id');
            $check->execute([':id' => $buildingId]);

            if ((int) $check->fetchColumn() === 0) {
                $errors[] = 'Choose a valid building, or leave it set to all monitored areas.';
            }
        }

        if (!$errors) {
            $active = $form['is_active'];

            if ($editingId > 0) {
                $stmt = $pdo->prepare(
                    'UPDATE advisories
                     SET building_id = :building_id, title = :title, message = :message,
                         severity = :severity, is_active = :active,
                         resolved_at = IF(:active_check = 1, NULL, COALESCE(resolved_at, NOW()))
                     WHERE id = :id'
                );
                $stmt->execute([
                    ':building_id'  => $buildingId,
                    ':title'        => $form['title'],
                    ':message'      => $form['message'],
                    ':severity'     => $form['severity'],
                    ':active'       => $active,
                    ':active_check' => $active,
                    ':id'           => $editingId,
                ]);
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO advisories (building_id, title, message, severity, is_active, resolved_at)
                     VALUES (:building_id, :title, :message, :severity, :active,
                             IF(:active_check = 1, NULL, NOW()))'
                );
                $stmt->execute([
                    ':building_id'  => $buildingId,
                    ':title'        => $form['title'],
                    ':message'      => $form['message'],
                    ':severity'     => $form['severity'],
                    ':active'       => $active,
                    ':active_check' => $active,
                ]);
            }

            add_flash('success', 'Advisory saved.');
            redirect('advisories.php');
        }
    }
}

// Load an advisory into the form when editing
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && isset($_GET['edit'])) {
    $editingId = (int) $_GET['edit'];

    $stmt = $pdo->prepare('SELECT title, message, severity, building_id, is_active FROM advisories WHERE id = :id');
    $stmt->execute([':id' => $editingId]);
    $row = $stmt->fetch();

    if ($row) {
        $form = [
            'title'       => $row['title'],
            'message'     => $row['message'],
            'severity'    => $row['severity'],
            'building_id' => $row['building_id'] === null ? '' : (string) $row['building_id'],
            'is_active'   => (int) $row['is_active'],
        ];
    } else {
        $editingId = 0;
        $errors[] = 'That advisory no longer exists.';
    }
}

$buildings = $pdo->query('SELECT id, code, name FROM buildings ORDER BY code')->fetchAll();

$advisories = $pdo->query(
    'SELECT a.id, a.title, a.severity, a.is_active, a.created_at, b.name AS building_name
     FROM advisories a
     LEFT JOIN buildings b ON b.id = a.building_id
     ORDER BY a.is_active DESC, a.created_at DESC, a.id DESC'
)->fetchAll();

$adminTitle = 'Advisories';

include __DIR__ . '/../lib/admin_header.php';
?>

        <?php if ($errors): ?>

        <div class="flash flash-error">
            <?php foreach ($errors as $problem): ?>
                <div><?= e($problem) ?></div>
            <?php endforeach; ?>
        </div>

        <?php endif; ?>

        <h2><?= $editingId > 0 ? 'Edit advisory' : 'New advisory' ?></h2>

        <form method="post" action="advisories.php" class="admin-form">

            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" value="<?= (int) $editingId ?>">

            <div class="form-row">
                <label for="title">Title</label>
                <input id="title" name="title" type="text" maxlength="150" value="<?= e($form['title']) ?>" required>
            </div>

            <div class="form-row">
                <label for="message">Message</label>
                <textarea id="message" name="message" required><?= e($form['message']) ?></textarea>
            </div>

            <div class="form-row">
                <label for="severity">Severity</label>
                <select id="severity" name="severity">
                    <?php foreach ($severityLabels as $value => $label): ?>
                    <option value="<?= e($value) ?>"<?= $form['severity'] === $value ? ' selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-row">
                <label for="building_id">Applies to</label>
                <select id="building_id" name="building_id">
                    <option value="">All monitored areas</option>
                    <?php foreach ($buildings as $building): ?>
                    <option value="<?= (int) $building['id'] ?>"<?= $form['building_id'] === (string) $building['id'] ? ' selected' : '' ?>><?= e($building['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-row checkbox-row">
                <input id="is_active" name="is_active" type="checkbox" value="1"<?= $form['is_active'] ? ' checked' : '' ?>>
                <label for="is_active">Show on the public site</label>
            </div>

            <div class="form-actions">
                <button type="submit" class="main-button">Save advisory</button>
                <?php if ($editingId > 0): ?>
                <a href="advisories.php" class="link-button">Cancel</a>
                <?php endif; ?>
            </div>

        </form>


        <h2>All advisories</h2>

        <div class="table-wrap">
        <table class="admin-table">
            <thead>
                <tr>
                    <th>Title</th>
                    <th>Severity</th>
                    <th>Applies to</th>
                    <th>Status</th>
                    <th>Created</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$advisories): ?>
                <tr><td colspan="6">No advisories yet.</td></tr>
            <?php endif; ?>
            <?php foreach ($advisories as $advisory): ?>
                <tr>
                    <td><?= e($advisory['title']) ?></td>
                    <td>
                        <span class="status-pill <?= e($severityPill[$advisory['severity']] ?? 'unknown') ?>">
                            <?= e($severityLabels[$advisory['severity']] ?? $advisory['severity']) ?>
                        </span>
                    </td>
                    <td><?= e($advisory['building_name'] ?? 'All monitored areas') ?></td>
                    <td><?= $advisory['is_active'] ? 'Showing' : 'Hidden' ?></td>
                    <td><?= e(date('M j, Y', strtotime($advisory['created_at']))) ?></td>
                    <td class="row-actions">
                        <a href="advisories.php?edit=<?= (int) $advisory['id'] ?>" class="link-button">Edit</a>
                        <form method="post" action="advisories.php" class="inline-form"
                              onsubmit="return confirm('Delete this advisory? This cannot be undone.');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int) $advisory['id'] ?>">
                            <button type="submit" class="link-button danger-text">Delete</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>

<?php include __DIR__ . '/../lib/admin_footer.php'; ?>
