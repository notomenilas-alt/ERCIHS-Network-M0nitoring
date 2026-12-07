<?php
// Shared page header and navigation.
// Before including, set $pageTitle. Set $navPrefix to 'index.php#' on sub-pages.
$navPrefix = $navPrefix ?? '#';
?>
<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= e($pageTitle) ?></title>

    <link rel="stylesheet" href="styles.css">

</head>

<body>


    <!-- HEADER -->
    <header class="topbar">

        <div class="brand">

            <div class="logo">ER</div>

            <div>

                <strong>ERCIHS NETWORK MONITORING</strong>

                <small>Network Availability and Alert System</small>

            </div>

        </div>


        <div class="header-status">

            <span class="status-dot"></span>

            System Prototype

        </div>

    </header>


    <!-- NAVIGATION -->
    <nav class="navbar">

        <a href="<?= e($navPrefix) ?>home">Home</a>
        <a href="<?= e($navPrefix) ?>monitoring">Network Monitoring</a>
        <a href="<?= e($navPrefix) ?>advisories">Advisories</a>
        <a href="<?= e($navPrefix) ?>sensor">Network Sensor</a>
        <a href="<?= e($navPrefix) ?>maintenance">Maintenance</a>
        <a href="<?= e($navPrefix) ?>help">Help</a>

    </nav>
