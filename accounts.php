<?php
require_once __DIR__ . '/../lib/auth.php';

$currentAdmin = require_login();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'change_password') {
        $current = (string) ($_POST['current_password'] ?? '');
        $new     = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');

        $stmt = $pdo->prepare('SELECT password_hash FROM admin_users WHERE id = :id');
        $stmt->execute([':id' => $currentAdmin['id']]);
        $hash = $stmt->fetchColumn();

        if ($hash === false || !password_verify($current, $hash)) {
            $problem = 'Your current password is incorrect.';
        } elseif ($new !== $confirm) {
            $problem = 'The new passwords do not match.';
        } else {
            $problem = validate_admin_password($new);
        }

        if ($problem !== null) {
            add_flash('error', $problem);
        } else {
            $update = $pdo->prepare('UPDATE admin_users SET password_hash = :hash WHERE id = :id');
            $update->execute([
                ':hash' => password_hash($new, PASSWORD_DEFAULT),
                ':id'   => $currentAdmin['id'],
            ]);

            add_flash('success', 'Your password has been changed.');
        }

        redirect('accounts.php');
    }

    if ($action === 'add_admin') {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $confirm  = (string) ($_POST['confirm_password'] ?? '');

        if ($password !== $confirm) {
            add_flash('error', 'The passwords do not match.');
        } else {
            $error = create_admin_user($pdo, $username, $password);

            if ($error === null) {
                add_flash('success', "Admin account '{$username}' created.");
            } else {
                add_flash('error', $error);
            }
        }

        redirect('accounts.php');
    }

    if ($action === 'delete_admin') {
        $id = (int) ($_POST['id'] ?? 0);

        if ($id === $currentAdmin['id']) {
            add_flash('error', "You can't delete the account you are signed in with.");
        } else {
            $stmt = $pdo->prepare('DELETE FROM admin_users WHERE id = :id');
            $stmt->execute([':id' => $id]);

            add_flash('success', 'Admin account deleted.');
        }

        redirect('accounts.php');
    }
}

$admins = $pdo->query(
    'SELECT id, username, created_at, last_login_at FROM admin_users ORDER BY username'
)->fetchAll();

$adminTitle = 'Accounts';

include __DIR__ . '/../lib/admin_header.php';
?>

        <h2>Change your password</h2>

        <form method="post" action="accounts.php" class="admin-form">

            <?= csrf_field() ?>
            <input type="hidden" name="action" value="change_password">

            <div class="form-row">
                <label for="current_password">Current password</label>
                <input id="current_password" name="current_password" type="password" required autocomplete="current-password">
            </div>

            <div class="form-row">
                <label for="new_password">New password</label>
                <input id="new_password" name="new_password" type="password" minlength="12" maxlength="72" required autocomplete="new-password">
                <span class="form-help">At least 12 characters.</span>
            </div>

            <div class="form-row">
                <label for="confirm_password">Repeat new password</label>
                <input id="confirm_password" name="confirm_password" type="password" minlength="12" maxlength="72" required autocomplete="new-password">
            </div>

            <button type="submit" class="main-button">Change password</button>

        </form>


        <h2>Add an admin account</h2>

        <form method="post" action="accounts.php" class="admin-form">

            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add_admin">

            <div class="form-row">
                <label for="username">Username</label>
                <input id="username" name="username" type="text" maxlength="50" required>
                <span class="form-help">3 to 50 characters: letters, numbers, dots, dashes, or underscores.</span>
            </div>

            <div class="form-row">
                <label for="password">Password</label>
                <input id="password" name="password" type="password" minlength="12" maxlength="72" required autocomplete="new-password">
            </div>

            <div class="form-row">
                <label for="new_confirm">Repeat password</label>
                <input id="new_confirm" name="confirm_password" type="password" minlength="12" maxlength="72" required autocomplete="new-password">
            </div>

            <button type="submit" class="main-button">Add admin</button>

        </form>


        <h2>Admin accounts</h2>

        <div class="table-wrap">
        <table class="admin-table">
            <thead>
                <tr>
                    <th>Username</th>
                    <th>Created</th>
                    <th>Last sign-in</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($admins as $admin): ?>
                <tr>
                    <td>
                        <?= e($admin['username']) ?>
                        <?php if ((int) $admin['id'] === $currentAdmin['id']): ?>
                        <span class="form-help">(you)</span>
                        <?php endif; ?>
                    </td>
                    <td><?= e(date('M j, Y', strtotime($admin['created_at']))) ?></td>
                    <td><?= e($admin['last_login_at'] ? date('M j, Y g:i A', strtotime($admin['last_login_at'])) : 'Never') ?></td>
                    <td class="row-actions">
                        <?php if ((int) $admin['id'] !== $currentAdmin['id']): ?>
                        <form method="post" action="accounts.php" class="inline-form"
                              onsubmit="return confirm('Delete this admin account?');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete_admin">
                            <input type="hidden" name="id" value="<?= (int) $admin['id'] ?>">
                            <button type="submit" class="link-button danger-text">Delete</button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>

<?php include __DIR__ . '/../lib/admin_footer.php'; ?>
