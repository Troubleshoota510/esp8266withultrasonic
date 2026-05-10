<?php
// ─────────────────────────────────────────────
//  dashboard.php  –  Distance Monitor Dashboard
// ─────────────────────────────────────────────
define('DB_HOST', 'localhost');
define('DB_NAME', 'arduino_iot');
define('DB_USER', 'root');
define('DB_PASS', '');

// Fetch last 100 readings server-side for initial render
$readings = [];
try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $stmt = $pdo->query(
        "SELECT distance_cm, recorded_at FROM distance_readings
         ORDER BY recorded_at DESC LIMIT 100"
    );
    $readings = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { /* silently fallback to empty */ }

$latest    = $readings[0]['distance_cm'] ?? null;
$chartData = array_reverse(array_slice($readings, 0, 60)); // oldest→newest for chart
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ESP32 Distance Monitor</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Share+Tech+Mono&family=Barlow:wght@300;500;700&display=swap" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<style>
  :root {
    --bg:      #0b0e14;
    --surface: #111620;
    --card:    #161c28;
    --border:  #1e2840;
    --accent:  #00e5ff;
    --accent2: #ff6b35;
    --ok:      #00e676;
    --warn:    #ffca28;
    --danger:  #ff1744;
    --text:    #c8d6e8;
    --muted:   #4a5568;
    --mono:    'Share Tech Mono', monospace;
    --sans:    'Barlow', sans-serif;
  }
  *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
  body {
    background: var(--bg);
    color: var(--text);
    font-family: var(--sans);
    font-weight: 300;
    min-height: 100vh;
  }

  /* ── header ── */
  header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 18px 32px;
    border-bottom: 1px solid var(--border);
    background: var(--surface);
  }
  header h1 {
    font-family: var(--mono);
    font-size: 1.1rem;
    color: var(--accent);
    letter-spacing: 0.12em;
  }
  #live-badge {
    display: flex; align-items: center; gap: 8px;
    font-size: 0.72rem; letter-spacing: 0.1em; color: var(--muted);
    font-family: var(--mono);
  }
  #live-dot {
    width: 8px; height: 8px; border-radius: 50%;
    background: var(--ok);
    box-shadow: 0 0 6px var(--ok);
    animation: pulse 1.8s ease-in-out infinite;
  }
  @keyframes pulse { 0%,100%{opacity:1} 50%{opacity:.35} }

  /* ── layout ── */
  main { padding: 28px 32px; display: grid; gap: 24px; }
  .top-row { display: grid; grid-template-columns: 280px 1fr; gap: 24px; }
  @media (max-width: 700px) { .top-row { grid-template-columns: 1fr; } }

  /* ── cards ── */
  .card {
    background: var(--card);
    border: 1px solid var(--border);
    border-radius: 10px;
    padding: 24px;
  }
  .card-label {
    font-family: var(--mono);
    font-size: 0.65rem;
    letter-spacing: 0.18em;
    color: var(--muted);
    text-transform: uppercase;
    margin-bottom: 10px;
  }

  /* ── big distance display ── */
  #dist-value {
    font-family: var(--mono);
    font-size: 4.2rem;
    font-weight: 700;
    color: var(--accent);
    line-height: 1;
    transition: color .4s;
  }
  #dist-unit { font-size: 1.2rem; color: var(--muted); margin-left: 4px; }
  #status-bar {
    margin-top: 14px;
    font-size: 0.78rem;
    font-family: var(--mono);
    letter-spacing: 0.08em;
  }

  /* ── radar-style arc gauge ── */
  #gauge-wrap { position: relative; width: 100%; padding-top: 56%; }
  #gauge-canvas { position: absolute; top: 0; left: 0; width: 100%; height: 100%; }

  /* ── chart ── */
  #chart-wrap { height: 220px; }

  /* ── table ── */
  .tbl-wrap { overflow-x: auto; }
  table { width: 100%; border-collapse: collapse; font-size: 0.82rem; }
  thead th {
    font-family: var(--mono);
    font-size: 0.65rem;
    letter-spacing: 0.14em;
    color: var(--muted);
    text-transform: uppercase;
    text-align: left;
    padding: 10px 14px;
    border-bottom: 1px solid var(--border);
  }
  tbody tr { border-bottom: 1px solid var(--border); transition: background .15s; }
  tbody tr:hover { background: rgba(255,255,255,.03); }
  tbody td { padding: 9px 14px; font-family: var(--mono); color: var(--text); }
  td.dist { color: var(--accent); font-weight: 500; }
  td.badge {
    display: inline-block;
    font-size: 0.65rem; padding: 2px 8px;
    border-radius: 20px; letter-spacing: .06em;
  }

  /* ── refresh note ── */
  #refresh-info {
    font-size: 0.72rem; color: var(--muted);
    font-family: var(--mono);
    text-align: right;
  }
</style>
</head>
<body>

<header>
  <h1>&#9632; ESP32 / DISTANCE MONITOR</h1>
  <div id="live-badge">
    <span id="live-dot"></span>
    <span id="live-ts">refreshes every 5 s</span>
  </div>
</header>

<main>
  <div class="top-row">

    <!-- Big number card -->
    <div class="card">
      <div class="card-label">Latest reading</div>
      <div>
        <span id="dist-value"><?= $latest !== null ? number_format((float)$latest, 1) : '--' ?></span>
        <span id="dist-unit">cm</span>
      </div>
      <div id="status-bar" style="margin-top:12px;"></div>
      <div style="margin-top:14px; font-size:.75rem; color:var(--muted); font-family:var(--mono);">
        device&nbsp;·&nbsp;esp32-01
      </div>
    </div>

    <!-- Arc gauge -->
    <div class="card">
      <div class="card-label">Range gauge &nbsp;(0 – 400 cm)</div>
      <div id="gauge-wrap">
        <canvas id="gauge-canvas"></canvas>
      </div>
    </div>
  </div>

  <!-- Line chart -->
  <div class="card">
    <div class="card-label">Distance over time &nbsp;(last 60 readings)</div>
    <div id="chart-wrap"><canvas id="line-chart"></canvas></div>
  </div>

  <!-- History table -->
  <div class="card">
    <div class="card-label">Reading history</div>
    <div class="tbl-wrap">
      <table>
        <thead>
          <tr>
            <th>#</th>
            <th>Distance (cm)</th>
            <th>Status</th>
            <th>Recorded at</th>
          </tr>
        </thead>
        <tbody id="tbl-body">
          <?php foreach ($readings as $i => $r):
            $d = (float)$r['distance_cm'];
            if ($d < 30)       { $badge = 'CLOSE';  $bc = 'var(--danger)'; }
            elseif ($d < 100)  { $badge = 'NEAR';   $bc = 'var(--warn)';   }
            else               { $badge = 'CLEAR';  $bc = 'var(--ok)';     }
          ?>
          <tr>
            <td style="color:var(--muted)"><?= $i+1 ?></td>
            <td class="dist"><?= number_format($d, 2) ?></td>
            <td><span class="badge" style="background:<?= $bc ?>22;color:<?= $bc ?>;border:1px solid <?= $bc ?>55"><?= $badge ?></span></td>
            <td><?= htmlspecialchars($r['recorded_at']) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div id="refresh-info" style="margin-top:12px;">auto-refreshing every 5 s</div>
  </div>
</main>

<script>
// ── Initial data from PHP ──────────────────────
let chartData = <?= json_encode(array_map(fn($r) => [
  'x' => $r['recorded_at'],
  'y' => (float)$r['distance_cm']
], $chartData)) ?>;

// ── Arc gauge ─────────────────────────────────
const gc   = document.getElementById('gauge-canvas');
const gctx = gc.getContext('2d');
const MAX_DIST = 400;

function drawGauge(value) {
  const W = gc.offsetWidth, H = gc.offsetHeight;
  gc.width = W; gc.height = H;
  const cx = W / 2, cy = H * 0.9;
  const r  = Math.min(W, H * 1.8) * 0.44;
  const startA = Math.PI, endA = 2 * Math.PI;
  const pct    = Math.min(1, Math.max(0, value / MAX_DIST));
  const valA   = startA + pct * Math.PI;
  const color  = value < 30 ? '#ff1744' : value < 100 ? '#ffca28' : '#00e5ff';

  // Track
  gctx.clearRect(0, 0, W, H);
  gctx.beginPath();
  gctx.arc(cx, cy, r, startA, endA);
  gctx.strokeStyle = '#1e2840';
  gctx.lineWidth = 14;
  gctx.lineCap = 'round';
  gctx.stroke();

  // Fill
  gctx.beginPath();
  gctx.arc(cx, cy, r, startA, valA);
  gctx.strokeStyle = color;
  gctx.lineWidth = 14;
  gctx.lineCap = 'round';
  gctx.stroke();

  // Tick labels
  gctx.fillStyle = '#4a5568';
  gctx.font = '10px "Share Tech Mono"';
  gctx.textAlign = 'center';
  [0, 100, 200, 300, 400].forEach(v => {
    const a = Math.PI + (v / MAX_DIST) * Math.PI;
    const lx = cx + (r + 20) * Math.cos(a);
    const ly = cy + (r + 20) * Math.sin(a);
    gctx.fillText(v, lx, ly);
  });

  // Center text
  if (value !== null && !isNaN(value)) {
    gctx.fillStyle = color;
    gctx.font = 'bold 22px "Share Tech Mono"';
    gctx.textAlign = 'center';
    gctx.fillText(value.toFixed(1) + ' cm', cx, cy - r * 0.18);
  }
}

// ── Line chart ────────────────────────────────
const lctx = document.getElementById('line-chart').getContext('2d');
const lineChart = new Chart(lctx, {
  type: 'line',
  data: {
    labels: chartData.map(d => d.x.slice(11, 19)),
    datasets: [{
      data: chartData.map(d => d.y),
      borderColor: '#00e5ff',
      backgroundColor: 'rgba(0,229,255,0.06)',
      borderWidth: 1.5,
      pointRadius: 2,
      pointBackgroundColor: '#00e5ff',
      tension: 0.35,
      fill: true
    }]
  },
  options: {
    responsive: true, maintainAspectRatio: false,
    plugins: { legend: { display: false } },
    scales: {
      x: { ticks: { color: '#4a5568', font: { family: 'Share Tech Mono', size: 10 }, maxTicksLimit: 10 }, grid: { color: '#1e2840' } },
      y: { ticks: { color: '#4a5568', font: { family: 'Share Tech Mono', size: 10 } }, grid: { color: '#1e2840' }, min: 0 }
    }
  }
});

// ── Status label ──────────────────────────────
function setStatus(d) {
  const el = document.getElementById('status-bar');
  const dv = document.getElementById('dist-value');
  if (d < 30)      { el.textContent = '⚠ CLOSE — object very near'; el.style.color = 'var(--danger)'; dv.style.color = 'var(--danger)'; }
  else if (d < 100){ el.textContent = '○ NEAR — object approaching'; el.style.color = 'var(--warn)';   dv.style.color = 'var(--warn)';   }
  else             { el.textContent = '✓ CLEAR — path unobstructed'; el.style.color = 'var(--ok)';     dv.style.color = 'var(--accent)'; }
}

// ── Initial render ────────────────────────────
const initVal = <?= $latest !== null ? (float)$latest : 'null' ?>;
if (initVal !== null) { drawGauge(initVal); setStatus(initVal); }

// ── Auto-refresh via load_distance.php ────────
async function refresh() {
  try {
    const res  = await fetch('load_distance.php?limit=60&stats=1');
    const data = await res.json();
    const rows = data.readings ?? [];
    if (!rows.length) return;

    // Update big number
    const latest = parseFloat(rows[0].distance_cm);
    document.getElementById('dist-value').textContent = latest.toFixed(1);
    setStatus(latest);
    drawGauge(latest);

    // Update chart
    const rev = [...rows].reverse();
    lineChart.data.labels   = rev.map(r => r.recorded_at.slice(11, 19));
    lineChart.data.datasets[0].data = rev.map(r => parseFloat(r.distance_cm));
    lineChart.update('none');

    // Update table
    const tbody = document.getElementById('tbl-body');
    tbody.innerHTML = rows.map((r, i) => {
      const d = parseFloat(r.distance_cm);
      const [badge, bc] = d < 30  ? ['CLOSE','var(--danger)'] :
                          d < 100 ? ['NEAR', 'var(--warn)']   :
                                    ['CLEAR','var(--ok)'];
      return `<tr>
        <td style="color:var(--muted)">${i+1}</td>
        <td class="dist">${d.toFixed(2)}</td>
        <td><span class="badge" style="background:${bc}22;color:${bc};border:1px solid ${bc}55">${badge}</span></td>
        <td>${r.recorded_at}</td>
      </tr>`;
    }).join('');

    document.getElementById('live-ts').textContent =
      'last sync ' + new Date().toLocaleTimeString();

  } catch(e) {
    document.getElementById('live-dot').style.background = 'var(--danger)';
  }
}

setInterval(refresh, 1000);
window.addEventListener('resize', () => drawGauge(parseFloat(document.getElementById('dist-value').textContent) || 0));
</script>
</body>
</html>
