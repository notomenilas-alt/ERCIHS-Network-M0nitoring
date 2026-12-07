<?php
// lib/monitor.php: device status from Zabbix, the status rules, uptime,
// and the status snapshot used by the pages and the API.

require_once __DIR__ . '/zabbix.php';

const SCAN_COOLDOWN_SECONDS   = 30;   // Minimum time between syncs run from the website
const UPTIME_WINDOW_DAYS      = 30;   // Days of history used for building uptime
const UNSTABLE_LATENCY_MS     = 100;  // An online device that replies slower than this is unstable
const UNSTABLE_WINDOW_MINUTES = 60;   // An online device that was offline within this window is unstable

/**
 * Works out a device's status from its newest result and its recent history.
 *   offline  - the newest ping failed
 *   unstable - the newest ping worked, but there was a failure recently or the reply was slow
 *   online   - the newest ping worked, with no recent problems
 */
function device_health(bool $answered, ?int $latencyMs, int $offlineChecksInWindow): string
{
    if (!$answered) {
        return 'offline';
    }

    if ($offlineChecksInWindow > 0) {
        return 'unstable';
    }

    if ($latencyMs !== null && $latencyMs > UNSTABLE_LATENCY_MS) {
        return 'unstable';
    }

    return 'online';
}

// The Zabbix host for a device: its own override, or the device name.
function zabbix_host_name(array $device): string
{
    $override = trim((string) ($device['zabbix_host'] ?? ''));

    return $override !== '' ? $override : (string) $device['name'];
}

/**
 * Copies new ping results from Zabbix into device_checks. Each device remembers the
 * newest result it has imported, so nothing is counted twice.
 * Returns the number of results imported.
 */
function import_zabbix_samples(PDO $pdo, array $devices): int
{
    $hostNames = [];

    foreach ($devices as $device) {
        $hostNames[] = zabbix_host_name($device);
    }

    $hostIds = zabbix_find_hosts(array_values(array_unique($hostNames)));   // name => id
    $items   = zabbix_find_ping_items(array_values($hostIds));              // id => items

    $insertCheck = $pdo->prepare(
        'INSERT INTO device_checks (device_id, status, latency_ms, checked_at)
         VALUES (:device_id, :status, :latency, FROM_UNIXTIME(:clock))'
    );

    $updateCursor = $pdo->prepare(
        'UPDATE network_devices SET zabbix_last_clock = :clock WHERE id = :id'
    );

    $imported = 0;

    foreach ($devices as $device) {
        $hostId = $hostIds[zabbix_host_name($device)] ?? null;

        if ($hostId === null || !isset($items[$hostId]['icmpping'])) {
            continue;
        }

        $since = $device['zabbix_last_clock'] !== null
            ? (int) $device['zabbix_last_clock']
            : time() - ZABBIX_FIRST_IMPORT_SECONDS;

        $pingItem = $items[$hostId]['icmpping'];
        $samples  = zabbix_history($pingItem['value_type'], $pingItem['itemid'], $since);

        // Reply times, keyed by the time of the ping they belong to.
        $latencyByClock = [];

        if (isset($items[$hostId]['icmppingsec'])) {
            $secItem = $items[$hostId]['icmppingsec'];

            foreach (zabbix_history($secItem['value_type'], $secItem['itemid'], $since) as $row) {
                $latencyByClock[$row['clock']] = (int) round((float) $row['value'] * 1000);
            }
        }

        $newest = $since;

        foreach ($samples as $sample) {
            // icmpping returns 1 when the host answered and 0 when it did not.
            if ($sample['clock'] <= $since || !in_array($sample['value'], ['0', '1'], true)) {
                continue;
            }

            $insertCheck->execute([
                ':device_id' => $device['id'],
                ':status'    => $sample['value'] === '1' ? 'online' : 'offline',
                ':latency'   => $latencyByClock[$sample['clock']] ?? null,
                ':clock'     => $sample['clock'],
            ]);

            $newest = max($newest, $sample['clock']);
            $imported++;
        }

        if ($newest !== $since) {
            $updateCursor->execute([':clock' => $newest, ':id' => $device['id']]);
        }
    }

    return $imported;
}

/**
 * Sets each device's status from its newest stored result. A device with no result
 * in the last ZABBIX_STALE_SECONDS, or with no Zabbix host, is "unknown".
 * Returns the number of devices in each status.
 */
function apply_device_statuses(PDO $pdo, array $devices): array
{
    $stateRows = $pdo->query(
        "SELECT d.id,
            (SELECT c.status FROM device_checks c WHERE c.device_id = d.id
             ORDER BY c.checked_at DESC, c.id DESC LIMIT 1) AS latest_status,
            (SELECT c.latency_ms FROM device_checks c WHERE c.device_id = d.id
             ORDER BY c.checked_at DESC, c.id DESC LIMIT 1) AS latest_latency,
            (SELECT TIMESTAMPDIFF(SECOND, c.checked_at, NOW()) FROM device_checks c WHERE c.device_id = d.id
             ORDER BY c.checked_at DESC, c.id DESC LIMIT 1) AS latest_age,
            (SELECT MAX(c.checked_at) FROM device_checks c
             WHERE c.device_id = d.id AND c.status = 'online') AS last_online_at,
            (SELECT COUNT(*) FROM device_checks c
             WHERE c.device_id = d.id AND c.status = 'offline'
               AND c.checked_at >= NOW() - INTERVAL " . (int) UNSTABLE_WINDOW_MINUTES . " MINUTE) AS offline_recent
         FROM network_devices d
         WHERE d.monitoring_status = 'active'"
    )->fetchAll();

    $states = [];

    foreach ($stateRows as $row) {
        $states[$row['id']] = $row;
    }

    $update = $pdo->prepare(
        'UPDATE network_devices
         SET status = :status, latency_ms = :latency,
             last_checked_at = NOW(), last_seen_at = :last_seen
         WHERE id = :id'
    );

    $counts = ['online' => 0, 'unstable' => 0, 'offline' => 0, 'unknown' => 0];

    foreach ($devices as $device) {
        $state = $states[$device['id']] ?? null;

        $fresh = $state !== null
            && $state['latest_status'] !== null
            && (int) $state['latest_age'] <= ZABBIX_STALE_SECONDS;

        $latency = null;
        $status  = 'unknown';

        if ($fresh) {
            $latency = $state['latest_latency'] === null ? null : (int) $state['latest_latency'];
            $status  = device_health(
                $state['latest_status'] === 'online',
                $latency,
                (int) $state['offline_recent']
            );
        }

        $update->execute([
            ':status'    => $status,
            ':latency'   => $latency,
            ':last_seen' => $state['last_online_at'] ?? null,
            ':id'        => $device['id'],
        ]);

        $counts[$status]++;
    }

    return $counts;
}

/**
 * Runs a sync: imports new results from Zabbix, then updates device and building status.
 * If Zabbix can't be reached, the last known results are still re-evaluated, and the
 * summary has zabbix_ok = false with a message.
 */
function run_device_checks(PDO $pdo, bool $force = false): array
{
    if (!$force) {
        $secondsSinceLast = $pdo->query(
            'SELECT TIMESTAMPDIFF(SECOND, MAX(last_checked_at), NOW()) FROM network_devices'
        )->fetchColumn();

        if ($secondsSinceLast !== null && (int) $secondsSinceLast < SCAN_COOLDOWN_SECONDS) {
            return [
                'ran'       => false,
                'zabbix_ok' => true,
                'imported'  => 0,
                'checked'   => 0,
                'online'    => 0,
                'unstable'  => 0,
                'offline'   => 0,
                'unknown'   => 0,
                'message'   => 'Devices were checked moments ago. Showing the latest results.',
            ];
        }
    }

    $devices = $pdo->query(
        "SELECT id, name, zabbix_host, zabbix_last_clock FROM network_devices
         WHERE monitoring_status = 'active' ORDER BY id"
    )->fetchAll();

    $result = [
        'ran'       => true,
        'zabbix_ok' => true,
        'imported'  => 0,
        'checked'   => 0,
        'online'    => 0,
        'unstable'  => 0,
        'offline'   => 0,
        'unknown'   => 0,
        'message'   => '',
    ];

    if (!$devices) {
        $result['message'] = 'There are no active monitored devices.';
        return $result;
    }

    $zabbixError = null;

    try {
        $result['imported'] = import_zabbix_samples($pdo, $devices);
    } catch (DeviceCheckException $error) {
        $zabbixError = $error->getMessage();
    }

    $counts = apply_device_statuses($pdo, $devices);

    update_building_statuses($pdo);
    update_building_uptime($pdo);

    foreach (['online', 'unstable', 'offline', 'unknown'] as $key) {
        $result[$key] = $counts[$key];
    }

    $result['checked'] = count($devices) - $counts['unknown'];

    if ($zabbixError !== null) {
        $result['zabbix_ok'] = false;
        $result['message']   = $zabbixError . ' Showing the last known results.';
        return $result;
    }

    if ($result['checked'] > 0) {
        $online = $counts['online'] + $counts['unstable'];

        $result['message'] = sprintf('%d of %d monitored devices are online', $online, $result['checked']);

        if ($counts['unstable'] > 0) {
            $result['message'] .= sprintf(', %d unstable', $counts['unstable']);
        }

        $result['message'] .= '.';
    } else {
        $result['message'] = 'Zabbix has no current results for any monitored device.';
    }

    if ($counts['unknown'] > 0 && $result['checked'] > 0) {
        $result['message'] .= sprintf(' %d device(s) have no current results.', $counts['unknown']);
    }

    return $result;
}

/**
 * Sets each building's status from its active devices, in priority order:
 *   any offline device   -> "problem"
 *   any unstable device  -> "unstable"
 *   any active device    -> "operational"
 * Buildings with no active devices keep the status set by hand.
 */
function update_building_statuses(PDO $pdo): void
{
    $pdo->exec(
        "UPDATE buildings
         SET status = CASE
             WHEN EXISTS (
                 SELECT 1 FROM network_devices d
                 WHERE d.building_id = buildings.id
                   AND d.monitoring_status = 'active'
                   AND d.status = 'offline'
             ) THEN 'problem'
             WHEN EXISTS (
                 SELECT 1 FROM network_devices d
                 WHERE d.building_id = buildings.id
                   AND d.monitoring_status = 'active'
                   AND d.status = 'unstable'
             ) THEN 'unstable'
             WHEN EXISTS (
                 SELECT 1 FROM network_devices d
                 WHERE d.building_id = buildings.id
                   AND d.monitoring_status = 'active'
             ) THEN 'operational'
             ELSE status
         END"
    );
}

/**
 * Sets each building's uptime from the share of online results in the
 * last UPTIME_WINDOW_DAYS days. Buildings with no results are left alone.
 */
function update_building_uptime(PDO $pdo): void
{
    $rows = $pdo->query(
        "SELECT d.building_id,
                COUNT(*) AS total_checks,
                SUM(c.status = 'online') AS online_checks
         FROM device_checks c
         JOIN network_devices d ON d.id = c.device_id
         WHERE c.checked_at >= NOW() - INTERVAL " . (int) UPTIME_WINDOW_DAYS . " DAY
         GROUP BY d.building_id"
    )->fetchAll();

    $update = $pdo->prepare('UPDATE buildings SET uptime_percent = :uptime WHERE id = :id');

    foreach ($rows as $row) {
        $total  = max(1, (int) $row['total_checks']);
        $online = (int) $row['online_checks'];

        $update->execute([
            ':uptime' => round(100 * $online / $total, 2),
            ':id'     => $row['building_id'],
        ]);
    }
}

/**
 * Everything the pages and the status API show. IP addresses and Zabbix host names are not included.
 */
function get_status_snapshot(PDO $pdo): array
{
    $overall = $pdo->query('SELECT overall_status FROM v_overall_status')->fetchColumn();

    $buildings = $pdo->query(
        'SELECT code, name, status, uptime_percent FROM buildings ORDER BY code'
    )->fetchAll();

    $devices = $pdo->query(
        'SELECT id, name, building_code, purpose, status, latency_ms, last_checked_at
         FROM v_device_status
         ORDER BY building_code, name'
    )->fetchAll();

    $advisories = $pdo->query(
        'SELECT id, title, message, severity, created_at
         FROM advisories
         WHERE is_active = 1
         ORDER BY created_at DESC, id DESC'
    )->fetchAll();

    return [
        'overall_status' => $overall ?: 'NETWORK NORMAL',
        'updated_at'     => date('c'),
        'buildings'      => $buildings,
        'devices'        => $devices,
        'advisories'     => $advisories,
    ];
}
