<?php
// POST /api/scan.php: pings the monitored devices, then returns the new status.
// Limited by a cooldown so repeated clicks do not flood the network.
require_once __DIR__ . '/../lib/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json(['error' => 'Use POST to run a scan.'], 405);
}

try {
    $pdo = db();
    $result = run_device_checks($pdo, false);
    $result['snapshot'] = get_status_snapshot($pdo);
    send_json($result);
} catch (DeviceCheckException $error) {
    send_json(['error' => $error->getMessage()], 500);
} catch (Throwable $error) {
    error_log('ERCIHS scan API: ' . $error->getMessage());
    send_json(['error' => 'The network scan could not run. Check the server log.'], 500);
}
