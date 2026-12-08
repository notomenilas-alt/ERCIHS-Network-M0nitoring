# Zabbix API add-on

New files (nothing existing is overwritten):

| File | Purpose |
|------|---------|
| `zabbix_api.php` | Reusable Zabbix JSON-RPC client |
| `zabbix_data.php` | JSON endpoint (`?action=hosts`, `problems`, `items`, `version`) |
| `zabbix_dashboard.php` | Live page showing hosts and problems |
| `zabbix_dashboard.js` | Fetches the data and refreshes every 30s |
| `zabbix_config.sample.php` | Template for your settings |
| `.gitignore` | Keeps your real `zabbix_config.php` (with token) out of GitHub |

## Setup
1. In Zabbix: **Users -> API tokens -> Create API token**, copy the token.
2. Copy `zabbix_config.sample.php` to `zabbix_config.php` on your **server** and fill in the URL and token.
3. Zabbix older than 6.4? Set `'legacy_auth' => true`.
4. Open `zabbix_dashboard.php` in your browser.

## Test
Open `zabbix_data.php?action=version`. You should see the Zabbix version.
