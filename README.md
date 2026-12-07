# ERCIHS Network Monitoring: Database, Back End, and Admin

## Requirements

- PHP 8.0 or newer with the PDO MySQL and cURL extensions
- MySQL 8.0.16+ or MariaDB 10.2+
- A Zabbix server (7.0 LTS assumed) that pings the routers. See "Zabbix setup" below.
- Apache 2.4+ with PHP. The `.htaccess` files block web access to `lib/`, `cron/`,
  `bin/`, and `database/`. On Nginx, add equivalent `location` rules.
- HTTPS for the admin area and for the Zabbix API address.

## Setup

1. Create the database user (run once as an admin, and change the password):

   ```sql
   CREATE USER 'ercihs_app'@'localhost' IDENTIFIED BY 'change_me';
   GRANT SELECT, INSERT, UPDATE, DELETE ON ercihs_network.* TO 'ercihs_app'@'localhost';
   ```

2. Build the database and load the starter data:

   ```bash
   mysql -u root -p < database/schema.sql
   ```

   Re-running this file rebuilds everything from scratch and erases all data,
   including admin accounts.

3. Put the same username and password in `db.php`.

4. Create the first admin account on the server:

   ```bash
   php bin/create_admin.php
   ```

   Then sign in at `https://your-site/admin/login.php`.

5. Connect Zabbix. Follow "Zabbix setup" below, then put the API address and token in
   `lib/zabbix_config.php`.

6. Schedule the sync. Add this line with `crontab -e`, changing the path:

   ```
   */5 * * * * /usr/bin/php /var/www/html/ercihs/cron/check_devices.php >> /var/log/ercihs-checks.log 2>&1
   ```

   The Scan Network button, the Refresh button, and the admin "Run device checks
   now" button also sync, with a 30-second cooldown.

## Zabbix setup

ERCIHS doesn't ping anything itself. Zabbix pings each router, and ERCIHS reads the
results through the Zabbix API. The steps below assume Zabbix 7.0 LTS.

1. Install the Zabbix server, frontend, and database using the official Zabbix
   packages for your system. Follow the Zabbix install guide for your version.

2. Install `fping` on the Zabbix server. Zabbix uses it for ICMP ping checks:

   ```bash
   sudo apt install fping        # Debian and Ubuntu
   sudo dnf install fping        # Fedora and RHEL-based systems
   ```

   Check that `FpingLocation` in `zabbix_server.conf` points to it (default `/usr/sbin/fping`).

3. In the Zabbix web interface, create a host group called `ERCIHS Routers`.

4. Create one host for each router:
   - **Host name:** the device name exactly as it appears in ERCIHS, for example
     `Router - Building A`. Use a different name only if you also set "Zabbix host
     name" for that device in the admin area.
   - **Interface:** Agent type, with the router's IP address. No Zabbix agent is needed
     on the router, because the ping checks don't use one.
   - **Group:** `ERCIHS Routers`.
   - **Templates:** link **Module ICMP Ping**. It provides the `icmpping` item (1 when
     the host answers, 0 when it doesn't) and the `icmppingsec` item (reply time in
     seconds). Set both items to update every 1 minute.

5. Create an API token: in Zabbix, open **User settings > API tokens**, create a
   token for a user that can read the `ERCIHS Routers` group, and copy it. Zabbix
   shows it only once.

6. Put the Zabbix API address and the token in `lib/zabbix_config.php`:

   ```php
   const ZABBIX_URL = 'https://zabbix.your-school.edu/api_jsonrpc.php';
   const ZABBIX_API_TOKEN = 'paste-the-token-here';
   ```

7. Test it. Open the admin area and click **Run device checks now**. The message
   should report the devices that are online, and the Devices page should show
   their reply times. If Zabbix can't be reached, the page shows the reason.

How the link works:
- ERCIHS finds each device's Zabbix host by name, or by the "Zabbix host name" field
  when that is set. A device with no matching host shows "No data yet".
- Each sync imports every ping result since the last sync and stores it in
  `device_checks`. The first sync imports the last 24 hours of results.
- A device with no result in the last 10 minutes also shows "No data yet". This
  happens when Zabbix stops collecting, which is the same as a silent failure.
- If Zabbix is down, the site keeps showing the last known results, but a device
  becomes "No data yet" once its results are more than 10 minutes old.

Settings in `lib/zabbix_config.php`:
- `ZABBIX_STALE_SECONDS`: how old a result can be before the device shows "No data yet" (default 600).
- `ZABBIX_FIRST_IMPORT_SECONDS`: how much history the first sync imports (default 86400).

If your Zabbix server uses a self-signed certificate, add its certificate to the
PHP certificate store (`curl.cainfo` in `php.ini`) rather than turning off
certificate checks.

## The admin area

Sign in at `admin/login.php`. Every page below requires a signed-in admin.

| Page | What it does |
| --- | --- |
| Dashboard | Overall status, device counts, building and device status, and a button to run checks now |
| Advisories | Add, edit, show or hide, and delete the alerts shown on the public site |
| Devices | Add, edit, and delete routers, set their IP address, and turn monitoring on or off |
| Buildings | Set the status of a building that has no monitored devices |
| Cable Records | Add, edit, and delete cable installation and inspection records |
| Accounts | Change your password, add admin accounts, and delete other admin accounts |

Security measures:
- Passwords are stored as bcrypt hashes. Passwords must be 12 to 72 characters.
- Five failed sign-ins from one IP address within 15 minutes block that address for the window.
- Sessions end after 30 minutes without activity. Signing in issues a new session ID.
- Every form has a CSRF token, and every change is checked on the server.
- The sign-in cookie is HttpOnly, and is Secure when served over HTTPS.
- Login limits use the connecting IP address (`REMOTE_ADDR`). If the site runs behind a
  reverse proxy, every visitor will appear to come from the proxy's address, so
  the limit would apply to everyone at once. Fix this by configuring the proxy to
  pass the real address, then adjust `client_ip()` in `lib/auth.php` to trust it.

## How the status is calculated

Zabbix provides the ping results. Each active device gets one of four statuses from
its newest result:

- **offline**: the newest ping failed.
- **unstable**: the newest ping worked, but the device failed a ping in the last
  60 minutes, or its reply took longer than 100 ms. A device that comes back online
  stays "unstable" for an hour, so brief outages still show up.
- **online**: the newest ping worked, with no recent problems.
- **unknown** (shown as "No data yet"): there is no matching Zabbix host, or no result
  in the last 10 minutes.

The thresholds are constants at the top of `lib/monitor.php` (`UNSTABLE_LATENCY_MS`,
`UNSTABLE_WINDOW_MINUTES`).

Building status comes from its active devices, in priority order:

- Any offline device: "Problem Detected".
- Otherwise, any unstable device: "Unstable".
- Otherwise, any active device: "Operational". This includes devices with no data yet,
  which matches the starter data.
- Buildings with no active devices keep the status set on the Buildings page.

The overall banner shows the worst building status: "PROBLEM DETECTED", then
"UNSTABLE", otherwise "NETWORK NORMAL".

Uptime is the share of imported results from the last 30 days that were online.
Unstable results count as online.

## Files

| File | Purpose |
| --- | --- |
| `db.php` | Database connection settings and the shared `db()` function |
| `lib/bootstrap.php` | Shared helpers: escaping, labels, and JSON responses |
| `lib/zabbix.php` | Reads host and ping results from the Zabbix API |
| `lib/zabbix_config.php` | Zabbix address, API token, and timing settings |
| `lib/errors.php` | The exception used when device data can't be read |
| `lib/monitor.php` | Device status, the status rules, uptime, and the status snapshot |
| `lib/auth.php` | Admin sessions, sign-in, CSRF protection, rate limiting, and accounts |
| `lib/header.php`, `lib/footer.php` | Public page layout |
| `lib/admin_header.php`, `lib/admin_footer.php` | Admin page layout and navigation |
| `api/status.php` | `GET`: current status as JSON. Doesn't run checks. |
| `api/scan.php` | `POST`: runs device checks (with cooldown), then returns the status |
| `cron/check_devices.php` | Command-line job that syncs with Zabbix on a schedule |
| `bin/create_admin.php` | Command-line tool that creates an admin account |
| `index.php`, `cable-maintenance.php`, `router-information.php`, `maintenance-guide.php` | Public pages, read from the database |
| `admin/` | The admin area |

## Tables

| Table                  | Purpose                                                   |
| ---------------------- | --------------------------------------------------------- |
| `buildings`            | One row per building: status and uptime                   |
| `network_devices`      | Monitored routers: Zabbix host, status, reply time, last sync |
| `device_checks`        | Imported Zabbix ping results (used for uptime and Unstable) |
| `cable_records`        | Cable installation and inspection records                 |
| `advisories`           | Alerts; `building_id` NULL means all areas                |
| `troubleshooting_steps`| Help Center steps for Wi-Fi, Router, and Cable            |
| `maintenance_steps`    | The four steps on the Maintenance Guide page              |
| `admin_users`          | Admin accounts and password hashes                        |
| `login_attempts`       | Recent sign-in attempts, used for rate limiting           |

IP addresses are not included in the public views or the public status API.

## Notes

- Buildings B and D have no cable records or routers yet. The starter data
  doesn't include any, so none were added.
- Inspection dates are stored as the 1st of the month, because the pages show
  only month and year. The cable form takes a month.
- `device_checks` grows by about 1,440 rows per router per day, because Zabbix pings every
  minute. Delete rows older than you need to keep the table small.
- Admin changes take effect on the public site right away. Browsers pick up
  changes within a minute.
- The IP address on each device is for your reference. Zabbix uses the address set
  on its host.
- The admin area has no audit log. Changes are not recorded.
