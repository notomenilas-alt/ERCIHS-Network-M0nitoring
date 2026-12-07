<?php
// lib/zabbix_config.php: Zabbix connection settings.
// Keep this file private. lib/.htaccess blocks web access to it.

// Address of the Zabbix API (your Zabbix web address followed by /api_jsonrpc.php).
const ZABBIX_URL = 'https://zabbix.example.edu/api_jsonrpc.php';

// API token from Zabbix: User settings > API tokens. Give it read-only access
// to the host group that holds the routers.
const ZABBIX_API_TOKEN = 'change_me';

// A device counts as "unknown" if its newest Zabbix result is older than this (seconds).
const ZABBIX_STALE_SECONDS = 600;

// On the first sync, import this much Zabbix history (seconds).
const ZABBIX_FIRST_IMPORT_SECONDS = 86400;
