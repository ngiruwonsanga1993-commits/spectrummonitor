<?php
session_start();
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: login.php');
    exit;
}
$username = $_SESSION['username'] ?? 'User';
$full_name = $_SESSION['full_name'] ?? $username;
$role = $_SESSION['role'] ?? 'viewer';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=no">
    <title>Spectrum Monitor | AI Recommendations</title>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/moment@2.29.4/moment.min.js"></script>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', 'Courier New', monospace;
            background: linear-gradient(135deg, #0a0e27 0%, #1a1f3a 100%);
            color: #00ff9d;
            padding: 20px;
        }
        .container { max-width: 1600px; margin: 0 auto; }
        .header {
            display: flex; justify-content: space-between; align-items: center;
            background: rgba(0,255,157,0.08); border-radius: 15px;
            padding: 15px 25px; margin-bottom: 30px;
            border: 1px solid rgba(0,255,157,0.3);
            flex-wrap: wrap; gap: 15px;
        }
        .logo h1 { font-size: 1.5rem; text-shadow: 0 0 10px rgba(0,255,157,0.5); }
        .logo p { font-size: 0.7rem; color: #888; }
        .user-info { display: flex; gap: 15px; align-items: center; flex-wrap: wrap; }
        .role-badge, .status-badge, .gps-badge {
            padding: 5px 12px; border-radius: 20px; font-size: 0.8rem;
        }
        .role-badge { background: rgba(0,255,157,0.2); border: 1px solid rgba(0,255,157,0.3); }
        .status-badge { background: rgba(0,255,157,0.2); border: 1px solid #00ff9d; }
        .gps-badge { background: rgba(255,193,7,0.2); border: 1px solid #ffc107; color: #ffc107; }
        .nav a {
            color: #00ff9d; text-decoration: none; padding: 8px 15px;
            background: rgba(0,255,157,0.1); border-radius: 10px;
            transition: 0.3s;
        }
        .nav a:hover { background: rgba(0,255,157,0.3); transform: translateY(-2px); }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px,1fr)); gap: 20px; margin-bottom: 20px; }
        .card {
            background: rgba(10,14,39,0.8); border-radius: 20px; padding: 20px;
            border: 1px solid rgba(0,255,157,0.3); transition: 0.3s;
        }
        .card:hover { transform: translateY(-3px); border-color: #00ff9d; }
        .card-title {
            font-size: 1rem; margin-bottom: 15px; padding-left: 12px;
            border-left: 3px solid #00ff9d; text-transform: uppercase;
        }
        .kpi-value { font-size: 2rem; font-weight: bold; margin: 10px 0; }
        .kpi-label { font-size: 0.75rem; color: #888; }
        .threat-critical { color: #ff4444; }
        .threat-high { color: #ff8800; }
        .threat-medium { color: #ffcc00; }
        .threat-low { color: #00ff9d; }
        .progress-bar { width: 100%; height: 6px; background: rgba(0,255,157,0.2); border-radius: 3px; overflow: hidden; margin: 8px 0; }
        .progress-fill { height: 100%; background: #00ff9d; transition: width 0.5s; }
        .map-container { height: 300px; border-radius: 12px; overflow: hidden; margin-top: 10px; }
        .recommendation-box {
            background: rgba(0,0,0,0.5);
            border-left: 4px solid #ffcc00;
            padding: 15px;
            margin: 10px 0;
            border-radius: 8px;
        }
        .recommendation-critical { border-left-color: #ff4444; background: rgba(255,68,68,0.1); }
        .recommendation-high { border-left-color: #ff8800; }
        .recommendation-medium { border-left-color: #ffcc00; }
        .recommendation-low { border-left-color: #00ff9d; }
        .ml-badge {
            background: rgba(0,255,157,0.15);
            border-radius: 12px;
            padding: 8px 12px;
            margin-top: 10px;
            font-size: 0.8rem;
        }
        .table-container { overflow-x: auto; max-height: 300px; border-radius: 10px; }
        table { width: 100%; border-collapse: collapse; font-size: 0.75rem; }
        th, td { padding: 8px 6px; text-align: left; border-bottom: 1px solid rgba(0,255,157,0.15); }
        th { background: rgba(0,255,157,0.05); position: sticky; top: 0; }
        .refresh-indicator {
            position: fixed; bottom: 20px; right: 20px;
            background: rgba(0,0,0,0.7); padding: 5px 10px; border-radius: 20px;
            font-size: 0.7rem; color: #888;
        }
        @media (max-width: 768px) {
            body { padding: 10px; }
            .kpi-value { font-size: 1.5rem; }
        }
    </style>
</head>
<body>
<div class="container">
    <div class="header">
        <div class="logo">
            <h1>📡 SPECTRUM MONITOR</h1>
            <p>AI‑Powered RF Monitoring & Recommendations</p>
        </div>
        <div class="user-info">
            <span>👋 <?php echo htmlspecialchars($full_name); ?></span>
            <span class="role-badge"><?php echo strtoupper(htmlspecialchars($role)); ?></span>
            <span class="status-badge" id="connectionStatus">● LIVE</span>
            <span class="gps-badge" id="gpsStatus">📍 GPS: WAITING</span>
            <div class="nav">
                <a href="dashboard.php">📊 Dashboard</a>
                <?php if ($role == 'admin' || $role == 'operator'): ?>
                <a href="ml_training.php">🤖 ML Studio</a>
                <?php endif; ?>
                <a href="logout.php">🚪 Logout</a>
            </div>
        </div>
    </div>

    <!-- KPI Cards -->
    <div class="grid">
        <div class="card"><div class="card-title">📊 INTERFERENCE ALERTS</div><div class="kpi-value" id="interferenceCount">0</div><div class="kpi-label">Last 24h</div></div>
        <div class="card"><div class="card-title">📶 AVG SIGNAL STRENGTH</div><div class="kpi-value" id="avgSignal">-- dBm</div><div class="progress-bar"><div class="progress-fill" id="signalProgress"></div></div></div>
        <div class="card"><div class="card-title">🎯 RF OCCUPANCY</div><div class="kpi-value" id="rfDensity">0%</div><div class="kpi-label">Composite (carrier + WiFi + BLE)</div><div class="progress-bar"><div class="progress-fill" id="rfDensityProgress"></div></div></div>
        <div class="card"><div class="card-title">🚨 CURRENT THREAT LEVEL</div><div class="kpi-value" id="threatLevel">LOW</div><div class="kpi-label">Real‑time assessment</div></div>
    </div>
    <div class="grid">
        <div class="card"><div class="card-title">📡 WIFI DEVICES</div><div class="kpi-value" id="wifiCount">0</div><div class="progress-bar"><div class="progress-fill" id="wifiProgress"></div></div></div>
        <div class="card"><div class="card-title">🔵 BLE DEVICES</div><div class="kpi-value" id="bleCount">0</div><div class="progress-bar"><div class="progress-fill" id="bleProgress"></div></div></div>
        <div class="card"><div class="card-title">📻 ACTIVE NRF CHANNELS</div><div class="kpi-value" id="nrfCount">0</div><div class="progress-bar"><div class="progress-fill" id="nrfProgressBar"></div></div></div>
        <div class="card"><div class="card-title">🌡️ ENVIRONMENT</div><div class="kpi-value" id="tempHumid">--°C / --%</div></div>
    </div>

    <!-- Recommendations Card (includes ML output) -->
    <div class="card" id="recommendationsCard">
        <div class="card-title">🤖 AI RECOMMENDATIONS</div>
        <div id="recommendationsContent">Loading...</div>
    </div>

    <!-- GPS Map -->
    <div class="card">
        <div class="card-title">📍 GPS LOCATION</div>
        <div id="map" class="map-container"></div>
        <div class="kpi-label" id="mapCoords">Lat: --, Lng: -- | Last update: --</div>
    </div>

    <!-- Charts -->
    <div class="grid">
        <div class="card"><div class="card-title">📈 SIGNAL TREND</div><canvas id="signalChart"></canvas></div>
        <div class="card"><div class="card-title">📊 DEVICE BREAKDOWN</div><canvas id="devicesChart"></canvas></div>
    </div>

    <!-- Recent Readings Table -->
    <div class="card">
        <div class="card-title">📋 RECENT READINGS (last 20)</div>
        <div class="table-container">
            <table>
                <thead>
                    <tr><th>Time</th><th>Signal</th><th>WiFi</th><th>BLE</th><th>Active NRF</th><th>Occ%</th><th>Threat</th></tr>
                </thead>
                <tbody id="tableBody"><tr><td colspan="7">Loading...</td></tr></tbody>
            </table>
        </div>
    </div>
</div>
<div class="refresh-indicator">Last updated: <span id="lastRefresh">--</span></div>

<script>
const API_URL = 'api_spectrum.php';
let signalChart = null, devicesChart = null;
let map = null, mapMarker = null;

function initMap(lat, lng) {
    if (map === null) {
        map = L.map('map').setView([lat || 0, lng || 0], 13);
        L.tileLayer('https://{s}.basemaps.cartocdn.com/light_all/{z}/{x}/{y}{r}.png', {
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OSM</a> &copy; CartoDB',
            subdomains: 'abcd',
            maxZoom: 19
        }).addTo(map);
    }
    if (mapMarker === null && lat && lng) {
        mapMarker = L.marker([lat, lng]).addTo(map);
    } else if (mapMarker && lat && lng) {
        mapMarker.setLatLng([lat, lng]);
    }
    if (lat && lng) map.setView([lat, lng], 15);
}

// Enhanced recommendation generator with ML integration
function generateRecommendations(latest, mlPred) {
    const occ = latest.rf_occupancy_percent || 0;
    const ruleThreat = latest.threat_level || 'LOW';
    const wifi = latest.wifi_devices || 0;
    const ble = latest.ble_devices || 0;
    const nrf = latest.nrf_devices_detected || 0;
    const signal = latest.signal_strength_dbm || -100;
    const lat = latest.latitude;
    const lng = latest.longitude;
    const hasGPS = (lat && lat !== 0 && lng && lng !== 0);
    
    let effectiveThreat = ruleThreat;
    let mlInfo = '';
    if (mlPred && mlPred.threat_level && mlPred.confidence) {
        const mlThreat = mlPred.threat_level;
        const mlConf = mlPred.confidence;
        const threatLevels = { 'LOW':1, 'MEDIUM':2, 'HIGH':3, 'CRITICAL':4 };
        if (mlConf > 80 && (threatLevels[mlThreat] > threatLevels[ruleThreat])) {
            effectiveThreat = mlThreat;
            mlInfo = `<br><strong>🤖 ML Model:</strong> Predicts ${mlThreat} with ${mlConf}% confidence (higher than rule‑based).`;
        } else if (mlConf > 80) {
            mlInfo = `<br><strong>🤖 ML Model:</strong> Predicts ${mlThreat} with ${mlConf}% confidence (consistent).`;
        } else if (mlConf > 50) {
            mlInfo = `<br><strong>🤖 ML Model:</strong> Prediction available (${mlThreat}, ${mlConf}% confidence).`;
        } else {
            mlInfo = `<br><strong>🤖 ML Model:</strong> Prediction confidence low (${mlConf}%). Train with more data.`;
        }
    } else {
        mlInfo = `<br><strong>🤖 ML Model:</strong> No ML prediction available – please train a model in ML Studio.`;
    }
    
    let recClass = 'recommendation-low';
    let recHtml = '';
    
    if (effectiveThreat === 'CRITICAL') {
        recClass = 'recommendation-critical';
        recHtml = `<strong>⚠️ CRITICAL INTERFERENCE DETECTED</strong><br>
        • Immediate action required.<br>
        • ${hasGPS ? `Location: ${lat.toFixed(6)}, ${lng.toFixed(6)}. ` : ''}Move towards the strongest signal (RSSI ${signal} dBm).<br>
        • Check for continuous RF sources (jammers, microwave ovens, faulty equipment).<br>
        • Consider shutting down non‑critical wireless devices.<br>
        • If interference persists, contact radio authority.`;
    } else if (effectiveThreat === 'HIGH') {
        recClass = 'recommendation-high';
        recHtml = `<strong>⚠️ HIGH INTERFERENCE LEVEL</strong><br>
        • Investigate the spectrum. ${hasGPS ? `GPS: ${lat.toFixed(6)}, ${lng.toFixed(6)}. ` : ''}<br>
        • ${occ > 70 ? 'High occupancy suggests a continuous carrier. Look for nearby 2.4 GHz transmitters.' : 'Occupancy is moderate but threat is high due to many devices.'}<br>
        • Try changing WiFi channel to ${(latest.busiest_channel % 3) + 1} (1,6,11) to avoid congestion.<br>
        • Document the event for future analysis.`;
    } else if (effectiveThreat === 'MEDIUM') {
        recClass = 'recommendation-medium';
        recHtml = `<strong>📡 MEDIUM INTERFERENCE / CONGESTION</strong><br>
        • The 2.4 GHz band is moderately busy. ${occ > 40 ? `Occupancy: ${occ}%.` : `Device density: ${wifi} WiFi APs, ${ble} BLE devices.`}<br>
        • Consider moving critical devices to 5 GHz.<br>
        • Reduce transmit power of local APs if possible.<br>
        • Monitor for any increase in interference.`;
    } else {
        recClass = 'recommendation-low';
        recHtml = `<strong>✅ LOW INTERFERENCE – NORMAL OPERATION</strong><br>
        • Spectrum is quiet. No immediate action required.<br>
        • Continue periodic monitoring.<br>
        • ${occ === 0 ? 'No continuous carrier detected.' : `Occupancy ${occ}% - low but present.`}<br>
        • If you experience performance issues, check for hidden interference sources.`;
    }
    
    if (nrf > 10) recHtml += `<br>• Many NRF active channels (${nrf}) – possible flood of 2.4 GHz remote controls.`;
    if (wifi > 25) recHtml += `<br>• High number of WiFi APs (${wifi}) – channel congestion likely.`;
    if (ble > 40) recHtml += `<br>• High BLE device count (${ble}) – check for BLE beacons or spam.`;
    if (signal > -40) recHtml += `<br>• Very strong signal (${signal} dBm) – source is extremely close.`;
    
    recHtml += mlInfo;
    document.getElementById('recommendationsContent').innerHTML = `<div class="recommendation-box ${recClass}">${recHtml}</div>`;
}

function updateRefreshTime() {
    document.getElementById('lastRefresh').innerHTML = new Date().toLocaleTimeString();
}

async function fetchData() {
    try {
        const res = await fetch(`${API_URL}?action=get_recent&limit=30`);
        const data = await res.json();
        if (data.status !== 'success' || !data.data || data.data.length === 0) return;
        const readings = data.data.sort((a,b) => new Date(b.reading_time) - new Date(a.reading_time));
        const latest = readings[0];
        
        // Read ML prediction if available
        let mlPred = null;
        if (latest.ml_prediction && typeof latest.ml_prediction === 'object') {
            mlPred = latest.ml_prediction;
        } else if (latest.ml_prediction && typeof latest.ml_prediction === 'string') {
            try {
                mlPred = JSON.parse(latest.ml_prediction);
            } catch(e) { console.warn('Failed to parse ml_prediction'); }
        }
        
        // Update KPIs
        document.getElementById('wifiCount').innerHTML = latest.wifi_devices || 0;
        document.getElementById('bleCount').innerHTML = latest.ble_devices || 0;
        let nrfCh = latest.nrf_devices_detected || 0;
        document.getElementById('nrfCount').innerHTML = nrfCh;
        
        // --- UPDATED: Show RF occupancy with one decimal (no rounding) ---
        let occ = latest.rf_occupancy_percent !== undefined ? latest.rf_occupancy_percent : (latest.frequency_occupancy || 0);
        // occ is a float (e.g., 1.587)
        let occDisplay = occ.toFixed(1);               // "1.6"
        document.getElementById('rfDensity').innerHTML = occDisplay + '%';
        // Progress bar uses the raw number (clamped)
        let occPercent = Math.min(100, Math.max(0, occ));
        document.getElementById('rfDensityProgress').style.width = occPercent + '%';
        // -------------------------------------------------------------
        
        document.getElementById('wifiProgress').style.width = Math.min(100, (latest.wifi_devices/100)*100) + '%';
        document.getElementById('bleProgress').style.width = Math.min(100, (latest.ble_devices/100)*100) + '%';
        document.getElementById('nrfProgressBar').style.width = Math.min(100, (nrfCh/126)*100) + '%';
        let signal = latest.signal_strength_dbm || -100;
        document.getElementById('avgSignal').innerHTML = signal + ' dBm';
        let signalPercent = ((signal + 100)/80)*100;
        document.getElementById('signalProgress').style.width = Math.min(100, Math.max(0, signalPercent)) + '%';
        let threat = latest.threat_level;
        if (threat === 0 || threat === '0') threat = 'LOW';
        document.getElementById('threatLevel').innerHTML = threat;
        document.getElementById('threatLevel').className = `kpi-value threat-${threat.toLowerCase()}`;
        if (latest.temperature) {
            document.getElementById('tempHumid').innerHTML = `${parseFloat(latest.temperature).toFixed(1)}°C / ${(latest.humidity || 0).toFixed(0)}%`;
        }
        
        generateRecommendations(latest, mlPred);
        
        // --- UPDATED: Table occupancy column with one decimal ---
        let tbody = document.getElementById('tableBody');
        let html = '';
        readings.slice(0, 20).forEach(r => {
            let occVal = (r.rf_occupancy_percent !== undefined) ? r.rf_occupancy_percent : (r.frequency_occupancy || 0);
            let threatStr = r.threat_level;
            if (threatStr === 0 || threatStr === '0') threatStr = 'LOW';
            html += `<tr>
                        <td>${moment(r.reading_time).format('HH:mm:ss')}</td>
                        <td>${r.signal_strength_dbm || '--'}</td>
                        <td><strong>${r.wifi_devices || 0}</strong></td>
                        <td><strong>${r.ble_devices || 0}</strong></td>
                        <td><strong>${r.nrf_devices_detected || 0}</strong></td>
                        <td>${occVal.toFixed(1)}%</td>
                        <td class="threat-${threatStr.toLowerCase()}"><strong>${threatStr}</strong></td>
                     </tr>`;
        });
        tbody.innerHTML = html;
        
        updateCharts(readings);
        
        const hasValidGPS = latest.latitude && latest.latitude !== 0 && latest.longitude && latest.longitude !== 0;
        if (hasValidGPS) {
            const lat = parseFloat(latest.latitude);
            const lng = parseFloat(latest.longitude);
            initMap(lat, lng);
            document.getElementById('mapCoords').innerHTML = `📍 Lat: ${lat.toFixed(6)}, Lng: ${lng.toFixed(6)} | Last update: ${moment(latest.reading_time).fromNow()}`;
            document.getElementById('gpsStatus').innerHTML = '📍 GPS: FIXED';
            document.getElementById('gpsStatus').style.borderColor = '#00ff9d';
            document.getElementById('gpsStatus').style.color = '#00ff9d';
        } else {
            document.getElementById('mapCoords').innerHTML = '⏳ No GPS fix yet. Waiting for coordinates...';
            document.getElementById('gpsStatus').innerHTML = '📍 GPS: WAITING';
            document.getElementById('gpsStatus').style.borderColor = '#ff8800';
            document.getElementById('gpsStatus').style.color = '#ff8800';
            initMap(0,0);
        }
        
        const lastTime = new Date(latest.reading_time);
        const diffSec = (new Date() - lastTime) / 1000;
        const connEl = document.getElementById('connectionStatus');
        if (diffSec < 30) {
            connEl.innerHTML = '● LIVE';
            connEl.style.color = '#00ff9d';
        } else if (diffSec < 60) {
            connEl.innerHTML = '● DELAYED';
            connEl.style.color = '#ffcc00';
        } else {
            connEl.innerHTML = '● OFFLINE';
            connEl.style.color = '#ff4444';
        }
    } catch(e) { console.error('Fetch error:', e); }
}

function updateCharts(readings) {
    if (!readings || readings.length === 0) return;
    const reversed = [...readings].reverse();
    const labels = reversed.map(r => moment(r.reading_time).format('HH:mm'));
    const signals = reversed.map(r => r.signal_strength_dbm || -100);
    if (signalChart) signalChart.destroy();
    const ctx = document.getElementById('signalChart').getContext('2d');
    signalChart = new Chart(ctx, {
        type: 'line',
        data: { labels: labels.slice(-30), datasets: [{ label: 'Signal (dBm)', data: signals.slice(-30), borderColor: '#00ff9d', fill: false }] },
        options: { responsive: true, plugins: { legend: { labels: { color: '#00ff9d' } } } }
    });
    const latest = readings[0];
    if (devicesChart) devicesChart.destroy();
    const ctx2 = document.getElementById('devicesChart').getContext('2d');
    devicesChart = new Chart(ctx2, {
        type: 'bar',
        data: { labels: ['WiFi', 'BLE', 'Active NRF Ch'], datasets: [{ label: 'Count', data: [latest.wifi_devices||0, latest.ble_devices||0, latest.nrf_devices_detected||0], backgroundColor: ['#2196f3','#9c27b0','#ff9800'] }] },
        options: { responsive: true, plugins: { legend: { labels: { color: '#00ff9d' } } } }
    });
}

async function fetchStats() {
    try {
        const res = await fetch(`${API_URL}?action=get_stats&hours=24`);
        const data = await res.json();
        if (data.status === 'success' && data.data) {
            document.getElementById('interferenceCount').innerHTML = data.data.interference_count || 0;
        }
    } catch(e) { console.error('Stats error:', e); }
}

async function refreshAll() {
    updateRefreshTime();
    await fetchStats();
    await fetchData();
}

refreshAll();
setInterval(refreshAll, 5000);
</script>
</body>
</html>