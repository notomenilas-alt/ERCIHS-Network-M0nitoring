<?php
// Creates an admin account from the command line. Run it on the server:
//   php bin/create_admin.php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Command line only.\n");
}

require_once __DIR__ . '/../lib/auth.php';

// Reads one line. When $hidden is true, the typed text is not shown (on Linux/macOS terminals).
function prompt_line(string $label, bool $hidden = false): string
{
    echo $label;

    $canHide = $hidden && stream_isatty(STDIN) && PHP_OS_FAMILY !== 'Windows';

    if ($canHide) {
        shell_exec('stty -echo');
    }

    $line = fgets(STDIN);

    if ($canHide) {
        shell_exec('stty echo');
        echo PHP_EOL;
    }

    return rtrim((string) $line, "\r\n");
}

$username = trim(prompt_line('Username: '));
$password = prompt_line('Password (at least 12 characters): ', true);
$confirm  = prompt_line('Repeat password: ', true);

if ($password !== $confirm) {
    fwrite(STDERR, "The passwords do not match.\n");
    exit(1);
}

$error = create_admin_user(db(), $username, $password);

if ($error !== null) {
    fwrite(STDERR, $error . PHP_EOL);
    exit(1);
}

echo "Admin account '{$username}' created. Sign in at admin/login.php\n";
exit(0);
