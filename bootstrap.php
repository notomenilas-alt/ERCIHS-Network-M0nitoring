<?php
// lib/bootstrap.php: loads the database connection and shared helpers.
// Every page and API file includes this.

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/monitor.php';

// Escape text for HTML output.
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// Send a JSON response and stop.
function send_json(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// Building or device status to the CSS class used for its pill.
function status_pill_class(string $status): string
{
    $map = [
        'operational' => 'operational',
        'online'      => 'operational',
        'good'        => 'operational',
        'unstable'    => 'unstable',
        'fair'        => 'unstable',
        'problem'     => 'problem',
        'offline'     => 'problem',
        'poor'        => 'problem',
        'needs_repair' => 'problem',
        'unknown'     => 'unknown',
    ];

    return $map[$status] ?? 'unknown';
}

function building_status_label(string $status): string
{
    $labels = [
        'operational' => 'Operational',
        'unstable'    => 'Unstable',
        'problem'     => 'Problem Detected',
    ];

    return $labels[$status] ?? 'Unknown';
}

function device_status_label(string $status): string
{
    $labels = [
        'online'  => 'Online',
        'offline'  => 'Offline',
        'unstable' => 'Unstable',
        'unknown' => 'No data yet',
    ];

    return $labels[$status] ?? 'Unknown';
}

function cable_status_label(string $status): string
{
    $labels = [
        'good'         => 'Good',
        'fair'         => 'Fair',
        'poor'         => 'Poor',
        'needs_repair' => 'Needs Repair',
    ];

    return $labels[$status] ?? 'Unknown';
}

function latency_label($latency): string
{
    return $latency === null ? '—' : ((int) $latency) . ' ms';
}

// Month and year only, e.g. "September 2026".
function format_month(?string $date): string
{
    return $date ? date('F Y', strtotime($date)) : 'Not scheduled';
}

// 100 -> "100", 66.67 -> "66.67", 99.50 -> "99.5"
function format_percent($value): string
{
    return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
}

// Class for the home page banner, based on the overall status text.
function overall_state_class(string $overall): string
{
    if ($overall === 'PROBLEM DETECTED') {
        return 'state-problem';
    }

    if ($overall === 'UNSTABLE') {
        return 'state-unstable';
    }

    return '';
}
