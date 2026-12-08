<?php
/**
 * JSON endpoint for the website.
 *   zabbix_data.php?action=version
 *   zabbix_data.php?action=hosts
 *   zabbix_data.php?action=problems
 *   zabbix_data.php?action=items&hostid=10084
 */
header('Content-Type: application/json');

// Optional: only logged-in users may read monitoring data.
// If your auth.php starts the session / defines a check function, enable this:
// require __DIR__ . '/auth.php';

require __DIR__ . '/zabbix_api.php';

$cfgFile = __DIR__ . '/zabbix_config.php';
if (!file_exists($cfgFile)) {
    http_response_code(500);
    echo json_encode(['error' => 'zabbix_config.php not found']);
    exit;
}
$cfg = require $cfgFile;
if (!is_array($cfg) || empty($cfg['url']) || empty($cfg['token'])) {
    http_response_code(500);
    echo json_encode(['error' => 'zabbix_config.php must return an array with url and token']);
    exit;
}

$api    = new ZabbixAPI($cfg);
$action = $_GET['action'] ?? 'hosts';

try {
    switch ($action) {
        case 'version':
            $out = ['version' => $api->call('apiinfo.version')];
            break;

        case 'hosts':
            $out = $api->call('host.get', [
                'output'           => ['hostid', 'host', 'name', 'status'],
                'selectInterfaces' => ['ip', 'available'],
                'sortfield'        => 'name',
            ]);
            break;

        case 'problems':
            $out = $api->call('problem.get', [
                'output'    => ['eventid', 'name', 'severity', 'clock', 'acknowledged'],
                'sortfield' => ['eventid'],
                'sortorder' => 'DESC',
                'limit'     => 50,
            ]);
            break;

        case 'items':
            $hostid = $_GET['hostid'] ?? '';
            if (!ctype_digit((string)$hostid)) {
                http_response_code(400);
                $out = ['error' => 'hostid is required and must be a number'];
                break;
            }
            $out = $api->call('item.get', [
                'hostids' => $hostid,
                'output'  => ['itemid', 'name', 'lastvalue', 'units', 'lastclock'],
                'limit'   => 100,
            ]);
            break;

        default:
            http_response_code(400);
            $out = ['error' => 'Unknown action'];
    }
    echo json_encode($out);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
