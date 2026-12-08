<?php
/**
 * Zabbix connection settings.
 *
 * 1. In Zabbix go to: Users -> API tokens -> Create API token. Copy the token.
 * 2. Paste it below and set the URL of YOUR Zabbix frontend.
 *
 * IMPORTANT: do not commit your real token to GitHub.
 */
return [
    // Example: 'http://192.168.1.50/zabbix/api_jsonrpc.php'
    'url'         => 'http://YOUR-ZABBIX-IP/zabbix/api_jsonrpc.php',
    'token'       => '599af95dfa2e38c421bee17dff606ca321e9d57568a4c24d057e0f366b67be1f',
    'verify_ssl'  => false,  // set true if you use HTTPS with a valid certificate
    'legacy_auth' => false,  // set true if your Zabbix is OLDER than 6.4
];
