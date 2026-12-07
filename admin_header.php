<?php
// Shared admin header. Before including, set $adminTitle and $currentAdmin
// (from require_login()).

$flashes     = take_flashes();
$currentFile = basename($_SERVER['PHP_SELF']);

$adminNav = [
    'index.php'         => 'Dashboard',
    'advisories.php'    => 'Advisories',
    'devices.php'       => 'Devices',
    'buildings.php'     => 'Buildings',
    'cable-records.php' => 'Cable Records',
    'accounts.php'      => 'Accounts',
];
?>
<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">

    <title><?= e($adminTitle) ?> - ERCIHS Admin</title>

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

        <div class="header-status">

            Signed in as <?= e($currentAdmin['username']) ?>

        </div>

    </header>


    <nav class="navbar admin-nav">

        <?php foreach ($adminNav as $file => $label): ?>
            <a href="<?= e($file) ?>"<?= $file === $currentFile ? ' class="active"' : '' ?>><?= e($label) ?></a>
        <?php endforeach; ?>

        <a href="../index.php">View Site</a>

        <form method="post" action="logout.php" class="inline-form">
            <?= csrf_field() ?>
            <button type="submit" class="nav-button">Sign out</button>
        </form>

    </nav>


    <section class="section admin-section">

        <?php foreach ($flashes as $flash): ?>

        <div class="flash flash-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>

        <?php endforeach; ?>

        <h1><?= e($adminTitle) ?></h1>
