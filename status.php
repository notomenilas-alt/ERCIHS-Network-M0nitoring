<?php
// GET /api/status.php: current network status as JSON. Read-only, no checks are run.
require_once __DIR__ . '/../lib/bootstrap.php';

try {
    send_json(get_status_snapshot(db()));
} catch (Throwable $error) {
    error_log('ERCIHS status API: ' . $error->getMessage());
    send_json(['error' => 'Network status is temporarily unavailable.'], 500);
}
