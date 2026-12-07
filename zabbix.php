<?php
// lib/zabbix.php: reads ping results from Zabbix through its JSON-RPC API.
// Zabbix does the pinging. This file only reads what Zabbix has recorded.

require_once __DIR__ . '/zabbix_config.php';
require_once __DIR__ . '/errors.php';

// Sends one JSON-RPC request to Zabbix and returns its "result".
function zabbix_request(string $method, array $params)
{
    if (ZABBIX_URL === '' || ZABBIX_API_TOKEN === 'change_me') {
        throw new DeviceCheckException(
            'Zabbix is not set up yet. Add its address and API token in lib/zabbix_config.php.'
        );
    }

    if (!function_exists('curl_init')) {
        throw new DeviceCheckException('The PHP cURL extension is needed to reach Zabbix.');
    }

    $ch = curl_init(ZABBIX_URL);

    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode([
            'jsonrpc' => '2.0',
            'method'  => $method,
            'params'  => $params,
            'id'      => 1,
        ]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json-rpc',
            'Authorization: Bearer ' . ZABBIX_API_TOKEN,
        ],
    ]);

    $body   = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $error  = curl_error($ch);

    if ($body === false) {
        error_log('ERCIHS Zabbix connection: ' . $error);
        throw new DeviceCheckException('Could not reach Zabbix. Check its address and the network.');
    }

    $data = json_decode((string) $body, true);

    if ($status !== 200 || !is_array($data)) {
        error_log('ERCIHS Zabbix: unexpected response, HTTP ' . $status);
        throw new DeviceCheckException('Zabbix sent an unexpected response (HTTP ' . $status . ').');
    }

    if (isset($data['error'])) {
        $detail = $data['error']['data'] ?? $data['error']['message'] ?? 'unknown error';
        error_log('ERCIHS Zabbix API error: ' . $detail);
        throw new DeviceCheckException('Zabbix refused the request. Check the API token and its permissions.');
    }

    return $data['result'] ?? [];
}

// Returns [host name => host id] for the names that exist in Zabbix.
function zabbix_find_hosts(array $hostNames): array
{
    if (!$hostNames) {
        return [];
    }

    $hosts = zabbix_request('host.get', [
        'output' => ['hostid', 'host'],
        'filter' => ['host' => array_values($hostNames)],
    ]);

    $map = [];

    foreach ($hosts as $host) {
        $map[$host['host']] = $host['hostid'];
    }

    return $map;
}

// Returns [host id => ['icmpping' => [...], 'icmppingsec' => [...]]] for hosts with those items.
// Each item is ['itemid' => string, 'value_type' => int].
function zabbix_find_ping_items(array $hostIds): array
{
    if (!$hostIds) {
        return [];
    }

    $items = zabbix_request('item.get', [
        'output'  => ['itemid', 'hostid', 'key_', 'value_type'],
        'hostids' => array_values($hostIds),
        'filter'  => ['key_' => ['icmpping', 'icmppingsec']],
    ]);

    $map = [];

    foreach ($items as $item) {
        $map[$item['hostid']][$item['key_']] = [
            'itemid'     => $item['itemid'],
            'value_type' => (int) $item['value_type'],
        ];
    }

    return $map;
}

// Returns one item's recorded values since a Unix time, oldest first.
// Each row is ['clock' => int, 'value' => string].
function zabbix_history(int $valueType, string $itemId, int $since): array
{
    $rows = zabbix_request('history.get', [
        'output'    => ['itemid', 'clock', 'value'],
        'history'   => $valueType,
        'itemids'   => [$itemId],
        'time_from' => $since,
        'sortfield' => 'clock',
        'sortorder' => 'ASC',
        'limit'     => 10000,
    ]);

    return array_map(static function (array $row): array {
        return ['clock' => (int) $row['clock'], 'value' => (string) $row['value']];
    }, $rows);
}
