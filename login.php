<?php
require_once __DIR__ . '/../lib/auth.php';

if (current_admin() !== null) {
    redirect('index.php');
}

$error    = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $pdo      = db();
    $ip       = client_ip();
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if (login_is_blocked($pdo, $ip)) {
        $error = 'Too many failed sign-in attempts. Please wait ' . LOGIN_WINDOW_MINUTES . ' minutes and try again.';
    } else {
        $stmt = $pdo->prepare('SELECT id, password_hash FROM admin_users WHERE username = :username');
        $stmt->execute([':username' => $username]);
        $admin = $stmt->fetch();

        if ($admin && password_verify($password, $admin['password_hash'])) {
            record_login_attempt($pdo, $ip, true);

            if (password_needs_rehash($admin['password_hash'], PASSWORD_DEFAULT)) {
                $rehash = $pdo->prepare('UPDATE admin_users SET password_hash = :hash WHERE id = :id');
                $rehash->execute([
                    ':hash' => password_hash($password, PASSWORD_DEFAULT),
                    ':id'   => $admin['id'],
                ]);
            }

            $touch = $pdo->prepare('UPDATE admin_users SET last_login_at = NOW() WHERE id = :id');
            $touch->execute([':id' => $admin['id']]);

            login_user((int) $admin['id']);
            redirect('index.php');
        }

        record_login_attempt($pdo, $ip, false);
        $error = 'Invalid username or password.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">

    <title>Sign in - ERCIHS Admin</title>

    <link rel="stylesheet" href="../styles.css">

</head>

<body>

    <header class="topbar">

        <div class="brand">

            <div class="logo">ER</div>

            <div>

                <strong>ERCIHS NETWORK MONITORING</strong>

                <small>Administration</small>

            </div>

        </div>

    </header>


    <section class="section login-section">

        <div class="login-box">

            <p class="eyebrow">ADMINISTRATION</p>

            <h1>Sign in</h1>

            <?php if ($error !== ''): ?>

            <div class="flash flash-error"><?= e($error) ?></div>

            <?php endif; ?>

            <form method="post" action="login.php" class="admin-form login-form">

                <?= csrf_field() ?>

                <div class="form-row">

                    <label for="username">Username</label>

                    <input id="username" name="username" type="text" maxlength="50"
                           value="<?= e($username) ?>" required autofocus>

                </div>

                <div class="form-row">

                    <label for="password">Password</label>

                    <input id="password" name="password" type="password" maxlength="72" required>

                </div>

                <button type="submit" class="main-button">Sign in</button>

            </form>

            <p class="back-link"><a href="../index.php">← Back to the public site</a></p>

        </div>

    </section>

</body>

</html>
