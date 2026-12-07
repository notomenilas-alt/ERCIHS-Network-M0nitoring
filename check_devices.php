<?php
// Scheduled sync with Zabbix. Run from cron, for example every 5 minutes:
//   */5 * * * * /usr/bin/php /var/www/html/ercihs/cron/check_devices.php >> /var/log/ercihs-checks.log 2>&1

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Command line only.');
}

require_once __DIR__ . '/../lib/bootstrap.php';

try {
    $result = run_device_checks(db(), true);
    $line   = date('Y-m-d H:i:s') . ' ' . $result['message'];

    if ($result['zabbix_ok'] === false) {
        fwrite(STDERR, $line . PHP_EOL);
        exit(1);
    }

    echo $line . PHP_EOL;
    exit(0);
} catch (Throwable $error) {
    fwrite(STDERR, date('Y-m-d H:i:s') . ' Device sync failed: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
