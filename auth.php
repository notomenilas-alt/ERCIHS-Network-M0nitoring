<?php
// lib/auth.php: admin sign-in, sessions, CSRF protection, flash messages,
// and admin account helpers. Used by everything under admin/.

require_once __DIR__ . '/bootstrap.php';

const SESSION_IDLE_SECONDS = 1800;  // Sign out after 30 minutes without activity
const LOGIN_MAX_FAILURES   = 5;     // Failed sign-ins allowed per IP address ...
const LOGIN_WINDOW_MINUTES = 15;    // ... within this many minutes

/* ----- Sessions and redirects ----- */

function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    session_name('ercihs_admin');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();

    // Sent once, when the session starts. Every admin page starts it before any output.
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
}

function redirect(string $location): void
{
    header('Location: ' . $location);
    exit;
}

function client_ip(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

/* ----- Flash messages (shown once, after a redirect) ----- */

function add_flash(string $type, string $message): void
{
    start_secure_session();
    $_SESSION['flashes'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    start_secure_session();
    $flashes = $_SESSION['flashes'] ?? [];
    unset($_SESSION['flashes']);

    return $flashes;
}

/* ----- CSRF protection: every form posts a token that must match the session ----- */

function csrf_token(): string
{
    start_secure_session();

    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function csrf_verify(): void
{
    $sent = $_POST['csrf_token'] ?? '';

    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(400);
        exit('Your form expired or could not be verified. Go back, reload the page, and try again.');
    }
}

/* ----- Sign in and out ----- */

function login_user(int $adminId): void
{
    start_secure_session();
    session_regenerate_id(true);

    $_SESSION['admin_id'] = $adminId;
    $_SESSION['last_activity'] = time();
}

function logout_user(): void
{
    start_secure_session();

    $_SESSION = [];

    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );

    session_destroy();
}

// Returns the signed-in admin as ['id' => int, 'username' => string], or null.
function current_admin(): ?array
{
    start_secure_session();

    if (empty($_SESSION['admin_id'])) {
        return null;
    }

    $idleFor = time() - (int) ($_SESSION['last_activity'] ?? 0);

    if ($idleFor > SESSION_IDLE_SECONDS) {
        logout_user();
        return null;
    }

    // Make sure the account still exists (it may have been deleted).
    $stmt = db()->prepare('SELECT username FROM admin_users WHERE id = :id');
    $stmt->execute([':id' => (int) $_SESSION['admin_id']]);
    $username = $stmt->fetchColumn();

    if ($username === false) {
        logout_user();
        return null;
    }

    $_SESSION['last_activity'] = time();

    return ['id' => (int) $_SESSION['admin_id'], 'username' => (string) $username];
}

// Call at the top of every admin page. Sends signed-out visitors to the sign-in page.
function require_login(): array
{
    $admin = current_admin();

    if ($admin === null) {
        redirect('login.php');
    }

    return $admin;
}

/* ----- Login rate limiting ----- */

function login_is_blocked(PDO $pdo, string $ip): bool
{
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM login_attempts
         WHERE ip_address = :ip
           AND succeeded = 0
           AND attempted_at >= NOW() - INTERVAL " . (int) LOGIN_WINDOW_MINUTES . " MINUTE"
    );
    $stmt->execute([':ip' => $ip]);

    return (int) $stmt->fetchColumn() >= LOGIN_MAX_FAILURES;
}

function record_login_attempt(PDO $pdo, string $ip, bool $succeeded): void
{
    $insert = $pdo->prepare('INSERT INTO login_attempts (ip_address, succeeded) VALUES (:ip, :ok)');
    $insert->execute([':ip' => $ip, ':ok' => $succeeded ? 1 : 0]);

    $pdo->exec("DELETE FROM login_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY");
}

/* ----- Admin accounts ----- */

// Returns an error message, or null if the username is acceptable.
function validate_admin_username(string $username): ?string
{
    if (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $username)) {
        return 'Usernames must be 3 to 50 characters: letters, numbers, dots, dashes, or underscores.';
    }

    return null;
}

// Returns an error message, or null if the password is acceptable.
// bcrypt, which PHP uses by default, only looks at the first 72 bytes.
function validate_admin_password(string $password): ?string
{
    if (strlen($password) < 12) {
        return 'Passwords must be at least 12 characters long.';
    }

    if (strlen($password) > 72) {
        return 'Passwords must be 72 characters or fewer.';
    }

    return null;
}

function admin_username_exists(PDO $pdo, string $username): bool
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM admin_users WHERE username = :username');
    $stmt->execute([':username' => $username]);

    return (int) $stmt->fetchColumn() > 0;
}

// Creates an admin account. Returns an error message, or null on success.
function create_admin_user(PDO $pdo, string $username, string $password): ?string
{
    $error = validate_admin_username($username) ?? validate_admin_password($password);

    if ($error !== null) {
        return $error;
    }

    if (admin_username_exists($pdo, $username)) {
        return 'That username is already taken.';
    }

    $insert = $pdo->prepare('INSERT INTO admin_users (username, password_hash) VALUES (:username, :hash)');
    $insert->execute([
        ':username' => $username,
        ':hash'     => password_hash($password, PASSWORD_DEFAULT),
    ]);

    return null;
}
