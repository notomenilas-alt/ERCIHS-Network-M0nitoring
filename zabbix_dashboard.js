// Loads Zabbix data from zabbix_data.php and fills the dashboard tables.
const SEVERITY = ['Not classified', 'Information', 'Warning', 'Average', 'High', 'Disaster'];

function esc(s) {
  const d = document.createElement('div');
  d.textContent = s ?? '';
  return d.innerHTML;
}

async function getJSON(action) {
  const res = await fetch('zabbix_data.php?action=' + action);
  const data = await res.json();
  if (!res.ok || data.error) throw new Error(data.error || 'Request failed');
  return data;
}

async function loadHosts() {
  const hosts = await getJSON('hosts');
  const rows = hosts.map(h => {
    const iface = (h.interfaces && h.interfaces[0]) || {};
    // available: 0 = unknown, 1 = available, 2 = unavailable
    const avail = iface.available === '1' ? '<span class="up">Up</span>'
                : iface.available === '2' ? '<span class="down">Down</span>'
                : '<span class="muted">Unknown</span>';
    const mon = h.status === '0' ? 'Enabled' : 'Disabled';
    return `<tr><td>${esc(h.name)}</td><td>${esc(iface.ip || '-')}</td><td>${avail}</td><td>${mon}</td></tr>`;
  });
  document.getElementById('hosts').innerHTML =
    rows.join('') || '<tr><td colspan="4" class="muted">No hosts found</td></tr>';
}

async function loadProblems() {
  const problems = await getJSON('problems');
  const rows = problems.map(p => {
    const time = new Date(Number(p.clock) * 1000).toLocaleString();
    const sev = Number(p.severity);
    return `<tr><td>${esc(time)}</td><td>${esc(p.name)}</td>` +
           `<td class="sev-${sev}">${SEVERITY[sev] || sev}</td></tr>`;
  });
  document.getElementById('problems').innerHTML =
    rows.join('') || '<tr><td colspan="3" class="muted">No active problems</td></tr>';
}

async function refresh() {
  const status = document.getElementById('status');
  try {
    await Promise.all([loadHosts(), loadProblems()]);
    status.textContent = 'Last updated: ' + new Date().toLocaleTimeString();
    status.className = 'muted';
  } catch (e) {
    status.textContent = 'Error: ' + e.message;
    status.className = 'down';
  }
}

refresh();
setInterval(refresh, 30000); // auto-refresh every 30 seconds
