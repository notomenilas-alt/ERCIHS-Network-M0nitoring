<?php
/**
 * Live Zabbix dashboard page.
 * Add your site's header/footer here if you want, for example:
 *   require __DIR__ . '/header.php';  ...  require __DIR__ . '/footer.php';
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Zabbix Monitoring</title>
  <style>
    body { font-family: system-ui, sans-serif; margin: 20px; background: #0d1117; color: #e6edf3; }
    h1, h2 { margin: 0 0 12px; }
    section { margin-bottom: 32px; }
    table { border-collapse: collapse; width: 100%; }
    th, td { padding: 8px 10px; border-bottom: 1px solid #30363d; text-align: left; }
    th { background: #161b22; }
    .up { color: #3fb950; font-weight: 600; }
    .down { color: #f85149; font-weight: 600; }
    .muted { color: #8b949e; }
    .sev-0,.sev-1 { color: #8b949e; } .sev-2 { color: #d29922; }
    .sev-3 { color: #db6d28; } .sev-4,.sev-5 { color: #f85149; font-weight: 600; }
    #status { margin-bottom: 16px; }
  </style>
</head>
<body>
  <h1>Zabbix Monitoring</h1>
  <div id="status" class="muted">Loading...</div>

  <section>
    <h2>Hosts</h2>
    <table>
      <thead><tr><th>Name</th><th>IP</th><th>Availability</th><th>Monitoring</th></tr></thead>
      <tbody id="hosts"><tr><td colspan="4" class="muted">Loading...</td></tr></tbody>
    </table>
  </section>

  <section>
    <h2>Current problems</h2>
    <table>
      <thead><tr><th>Time</th><th>Problem</th><th>Severity</th></tr></thead>
      <tbody id="problems"><tr><td colspan="3" class="muted">Loading...</td></tr></tbody>
    </table>
  </section>

  <script src="zabbix_dashboard.js"></script>
</body>
</html>
