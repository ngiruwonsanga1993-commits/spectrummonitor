<?php
session_start();

// Check if user is logged in
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: login.php');
    exit;
}

// Get user info
$username = $_SESSION['username'] ?? 'User';
$full_name = $_SESSION['full_name'] ?? $username;
$role = $_SESSION['role'] ?? 'viewer';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=no">
    <title>Spectrum Monitor | RF Command Center</title>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/moment@2.29.4/moment.min.js"></script>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', 'Courier New', monospace;
            background: linear-gradient(135deg, #0a0e27 0%, #1a1f3a 100%);
            color: #00ff9d;
            min-height: 100vh;
            padding: 20px;
        }
        .container { max-width: 1600px; margin: 0 auto; }
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding: 15px 25px;
            background: rgba(0, 255, 157, 0.08);
            border-radius: 15px;
            border: 1px solid rgba(0, 255, 157, 0.3);
            flex-wrap: wrap;
            gap: 15px;
        }
        .logo h1 { color: #00ff9d; text-shadow: 0 0 10px rgba(0, 255, 157, 0.5); font-size: 1.5rem; }
        .logo p { font-size: 0.7rem; color: #888; }
        .user-info { display: flex; gap: 15px; align-items: center; flex-wrap: wrap; }
        .role-badge, .status-badge, .gps-badge {
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
        }
        .role-badge { background: rgba(0, 255, 157, 0.2); border: 1px solid rgba(0, 255, 157, 0.3); }
        .status-badge { background: rgba(0, 255, 157, 0.2); border: 1px solid #00ff9d; }
        .gps-badge { background: rgba(255, 193, 7, 0.2); border: 1px solid #ffc107; color: #ffc107; }
        .nav { display: flex; gap: 10px; }
        .nav a {
            color: #00ff9d;
            text-decoration: none;
            padding: 8px 15px;
            border-radius: 10px;
            background: rgba(0, 255, 157, 0.1);
            transition: all 0.3s;
            font-size: 0.9rem;
        }
        .nav a:hover { background: rgba(0, 255, 157, 0.3); transform: translateY(-2px); }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 20px; margin-bottom: 20px; }
        .card {
            background: rgba(10, 14, 39, 0.8);
            border-radius: 20px;
            padding: 20px;
            border: 1px solid rgba(0, 255, 157, 0.3);
            transition: all 0.3s;
        }
        .card:hover { transform: translateY(-3px); border-color: #00ff9d; box-shadow: 0 5px 20px rgba(0, 255, 157, 0.1); }
        .card-title {
            font-size: 1rem;
            margin-bottom: 15px;
            padding-left: 12px;
            border-left: 3px solid #00ff9d;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
        .kpi-value { font-size: 2.2rem; font-weight: bold; margin: 10px 0; }
        .kpi-label { font-size: 0.8rem; color: #888; }
        .threat-critical { color: #ff4444; text-shadow: 0 0 5px rgba(255,68,68,0.5); }
        .threat-high { color: #ff8800; text-shadow: 0 0 5px rgba(255,136,0,0.5); }
        .threat-medium { color: #ffcc00; text-shadow: 0 0 5px rgba(255,204,0,0.5); }
        .threat-low { color: #00ff9d; text-shadow: 0 0 5px rgba(0,255,157,0.5); }
        .rf-high { color: #ff4444; text-shadow: 0 0 5px rgba(255,68,68,0.5); }
        .rf-medium { color: #ffcc00; text-shadow: 0 0 5px rgba(255,204,0,0.5); }
        .rf-low { color: #00ff9d; text-shadow: 0 0 5px rgba(0,255,157,0.5); }
        .alert-banner {
            background: rgba(255, 68, 68, 0.15);
            border: 2px solid #ff4444;
            border-radius: 15px;
            padding: 15px 20px;
            margin-bottom: 20px;
            display: none;
            animation: pulse 2s infinite;
        }
        @keyframes pulse {
            0% { box-shadow: 0 0 0 0 rgba(255, 68, 68, 0.4); }
            70% { box-shadow: 0 0 0 10px rgba(255, 68, 68, 0); }
            100% { box-shadow: 0 0 0 0 rgba(255, 68, 68, 0); }
        }
        canvas { max-height: 280px; width: 100%; }
        .table-container { overflow-x: auto; max-height: 400px; border-radius: 10px; }
        table { width: 100%; border-collapse: collapse; font-size: 0.8rem; }
        th, td { padding: 12px 10px; text-align: left; border-bottom: 1px solid rgba(0, 255, 157, 0.15); }
        th { color: #00ff9d; font-weight: 600; background: rgba(0, 255, 157, 0.05); position: sticky; top: 0; }
        tr:hover { background: rgba(0, 255, 157, 0.05); }
        .signal-badge {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 10px;
            font-size: 0.7rem;
            font-weight: bold;
        }
        .signal-wifi { background: #2196f3; color: white; }
        .signal-ble { background: #9c27b0; color: white; }
        .signal-nrf { background: #ff9800; color: white; }
        .signal-interference { background: #f44336; color: white; }
        .signal-unknown { background: #757575; color: white; }
        .progress-bar { width: 100%; height: 8px; background: rgba(0, 255, 157, 0.2); border-radius: 4px; overflow: hidden; margin: 10px 0; }
        .progress-fill { height: 100%; background: #00ff9d; transition: width 0.5s; border-radius: 4px; }
        .btn {
            background: linear-gradient(135deg, #00ff9d, #00cc7d);
            color: #0a0e27;
            border: none;
            padding: 8px 16px;
            border-radius: 8px;
            cursor: pointer;
            font-weight: bold;
            font-size: 0.8rem;
            transition: all 0.2s;
        }
        .btn:hover { transform: scale(0.98); opacity: 0.9; }
        .btn-danger { background: linear-gradient(135deg, #ff4444, #cc0000); color: white; }
        .loading {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.8);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 1000;
            visibility: hidden;
        }
        .spinner { width: 50px; height: 50px; border: 3px solid rgba(0, 255, 157, 0.3); border-top-color: #00ff9d; border-radius: 50%; animation: spin 1s linear infinite; }
        @keyframes spin { to { transform: rotate(360deg); } }
        @media (max-width: 768px) {
            body { padding: 10px; }
            .kpi-value { font-size: 1.5rem; }
            .header { flex-direction: column; text-align: center; }
            .user-info { justify-content: center; }
        }
        ::-webkit-scrollbar { width: 8px; height: 8px; }
        ::-webkit-scrollbar-track { background: rgba(0, 255, 157, 0.1); border-radius: 4px; }
        ::-webkit-scrollbar-thumb { background: #00ff9d; border-radius: 4px; }
        .refresh-indicator {
            position: fixed;
            bottom: 20px;
            right: 20px;
            background: rgba(0, 0, 0, 0.7);
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.7rem;
            color: #888;
            z-index: 99;
        }
        .device-count { font-size: 2.5rem; font-weight: bold; background: linear-gradient(135deg, #00ff9d, #00cc7d); -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text; }
        .gps-coord { font-family: monospace; font-size: 0.9rem; color: #00ff9d; }
    </style>
</head>
<body>
<div class="container">
    <div class="header">
        <div class="logo">
            <h1>📡 SPECTRUM MONITOR</h1>
            <p>RF Interference Detection & Analysis System</p>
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

    <div id="alertBanner" class="alert-banner">
        <strong>⚠️ INTERFERENCE DETECTED!</strong>
        <span id="alertMessage"></span>
    </div>

    <!-- KPI Row 1 -->
    <div class="grid">
        <div class="card"><div class="card-title">📊 INTERFERENCE ALERTS</div><div class="kpi-value" id="interferenceCount">0</div><div class="kpi-label">Last 24 hours</div></div>
        <div class="card"><div class="card-title">📶 AVG SIGNAL STRENGTH</div><div class="kpi-value" id="avgSignal">-- dBm</div><div class="progress-bar"><div class="progress-fill" id="signalProgress" style="width: 0%"></div></div></div>
        <div class="card"><div class="card-title">🎯 RF DENSITY</div><div class="kpi-value" id="rfDensity">--</div><div class="kpi-label">Current spectrum occupancy</div><div class="progress-bar"><div class="progress-fill" id="rfDensityProgress" style="width: 0%"></div></div></div>
        <div class="card"><div class="card-title">🚨 CURRENT THREAT LEVEL</div><div class="kpi-value" id="threatLevel">LOW</div><div class="kpi-label">AI-powered assessment</div></div>
    </div>

    <!-- KPI Row 2 - DEVICE COUNTS -->
    <div class="grid">
        <div class="card">
            <div class="card-title">📡 WIFI DEVICES</div>
            <div class="kpi-value device-count" id="wifiCount">0</div>
            <div class="kpi-label">Access points detected</div>
            <div class="progress-bar"><div class="progress-fill" id="wifiProgress" style="width: 0%"></div></div>
        </div>
        <div class="card">
            <div class="card-title">🔵 BLE DEVICES</div>
            <div class="kpi-value device-count" id="bleCount">0</div>
            <div class="kpi-label">Bluetooth devices</div>
            <div class="progress-bar"><div class="progress-fill" id="bleProgress" style="width: 0%"></div></div>
        </div>
        <div class="card">
            <div class="card-title">📻 NRF24L01 DEVICES</div>
            <div class="kpi-value device-count" id="nrfCount">0</div>
            <div class="kpi-label">2.4GHz transmitters</div>
            <div class="progress-bar"><div class="progress-fill" id="nrfProgressBar" style="width: 0%"></div></div>
        </div>
        <div class="card">
            <div class="card-title">🌡️ ENVIRONMENT</div>
            <div class="kpi-value" id="tempHumid">--°C / --%</div>
            <div class="kpi-label">Temperature / Humidity</div>
        </div>
    </div>

    <!-- Charts Row -->
    <div class="grid">
        <div class="card"><div class="card-title">📈 SIGNAL STRENGTH TREND</div><canvas id="signalChart"></canvas></div>
        <div class="card"><div class="card-title">📊 DEVICE BREAKDOWN</div><canvas id="devicesChart"></canvas></div>
    </div>

    <!-- Location & NRF Row -->
    <div class="grid">
        <div class="card">
            <div class="card-title">📍 GPS LOCATION & TRACKING</div>
            <div id="gpsInfo">
                <div>Latitude: <strong id="lastLat" class="gps-coord">--</strong></div>
                <div>Longitude: <strong id="lastLng" class="gps-coord">--</strong></div>
                <div>Altitude: <strong id="lastAlt">--</strong> m</div>
                <div>Speed: <strong id="lastSpeed">--</strong> km/h</div>
                <div>Satellites: <strong id="lastSats">--</strong></div>
                <div>Last Update: <strong id="lastUpdate">--</strong></div>
            </div>
            <button class="btn" onclick="centerMap()" style="margin-top: 10px;">🗺️ Center Map</button>
        </div>
        <div class="card">
            <div class="card-title">🎛️ NRF24L01 SPECTRUM ANALYSIS</div>
            <div id="nrfInfo">
                <div>📡 NRF Devices: <strong id="nrfDevices">0</strong></div>
                <div>📶 Max Signal: <strong id="nrfMaxSignal">--</strong> dBm</div>
                <div>📻 Max Channel: <strong id="nrfMaxChannel">--</strong> MHz</div>
                <div>🔊 Noise Floor: <strong id="nrfNoiseFloor">--</strong> dBm</div>
                <div class="progress-bar" style="margin-top: 15px;"><div class="progress-fill" id="nrfSpectrumProgress" style="width: 0%"></div></div>
                <div class="kpi-label">2.4GHz spectrum occupancy</div>
            </div>
        </div>
    </div>

    <!-- Threat & ML -->
    <div class="grid">
        <div class="card"><div class="card-title">⚠️ THREAT LEVEL DISTRIBUTION</div><canvas id="threatChart" height="200"></canvas></div>
        <div class="card">
            <div class="card-title">🤖 ML REAL-TIME PREDICTION</div>
            <div id="mlPredictionPanel">
                <div>🤖 AI Status: <strong id="aiStatus">Loading...</strong></div>
                <div>🎯 Interference Probability: <strong id="interferenceProb">--%</strong></div>
                <div>📊 Confidence: <strong id="confidence">--%</strong></div>
                <div>⚠️ Predicted Threat: <strong id="aiThreatLevel">--</strong></div>
                <div class="progress-bar" style="margin-top: 15px;"><div class="progress-fill" id="mlProgress" style="width: 0%"></div></div>
                <button class="btn" onclick="runMLPrediction()" style="margin-top: 15px; width: 100%;">🔄 Refresh Prediction</button>
            </div>
        </div>
    </div>

    <!-- Recent Readings Table -->
    <div class="card">
        <div class="card-title">📋 RECENT SPECTRUM READINGS</div>
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Time</th>
                        <th>Signal (dBm)</th>
                        <th>WiFi</th>
                        <th>BLE</th>
                        <th>NRF</th>
                        <th>Interference Score</th>
                        <th>Threat Level</th>
                        <th>RF Density</th>
                        <th>Type</th>
                    </tr>
                </thead>
                <tbody id="tableBody">
                    <tr><td colspan="9" style="text-align: center;">Loading data...</td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Active Events -->
    <div class="card" style="margin-top: 20px;">
        <div class="card-title">🚨 ACTIVE INTERFERENCE EVENTS</div>
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Started</th>
                        <th>Device</th>
                        <th>Peak Signal</th>
                        <th>Threat Level</th>
                        <th>Type</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody id="eventsBody">
                    <tr><td colspan="6" style="text-align: center;">No active events</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div id="loading" class="loading"><div class="spinner"></div></div>
<div class="refresh-indicator">Last updated: <span id="lastRefresh">--</span></div>

<script>
const API_URL = 'api_spectrum.php';
let signalChart = null, devicesChart = null, threatChart = null;

function updateRefreshTime() {
    document.getElementById('lastRefresh').innerHTML = new Date().toLocaleTimeString();
}

// Fetch stats
async function fetchStats() {
    try {
        const res = await fetch(`${API_URL}?action=get_stats&hours=24`);
        const data = await res.json();
        if (data.status === 'success' && data.data) {
            document.getElementById('interferenceCount').innerHTML = data.data.interference_count || 0;
            const avgSignal = data.data.avg_signal || -100;
            document.getElementById('avgSignal').innerHTML = avgSignal + ' dBm';
            const signalPercent = ((avgSignal + 100) / 80) * 100;
            document.getElementById('signalProgress').style.width = Math.min(100, Math.max(0, signalPercent)) + '%';
            
            let level = 'LOW';
            if (data.data.has_critical) level = 'CRITICAL';
            else if (data.data.has_high) level = 'HIGH';
            const threatEl = document.getElementById('threatLevel');
            threatEl.innerHTML = level;
            threatEl.className = `kpi-value threat-${level.toLowerCase()}`;
        }
    } catch(e) { console.error('Stats error:', e); }
}

// Update GPS Location - FIXED
function updateLocationInfo(readings) {
    if (!readings || readings.length === 0) {
        console.log('No readings available');
        return;
    }
    
    // Find the first reading with valid GPS data
    let gpsReading = null;
    for (let i = 0; i < readings.length; i++) {
        const r = readings[i];
        // Check if latitude exists, is not null, and not 0
        if (r.latitude && r.latitude !== null && r.latitude !== 0 && 
            r.longitude && r.longitude !== null && r.longitude !== 0) {
            gpsReading = r;
            break;
        }
    }
    
    // If no GPS reading found, use the latest reading
    if (!gpsReading) {
        gpsReading = readings[0];
    }
    
    console.log('GPS Reading Found:', {
        lat: gpsReading.latitude,
        lng: gpsReading.longitude,
        alt: gpsReading.altitude_meters,
        sats: gpsReading.satellites,
        fixed: gpsReading.gps_fixed
    });
    
    // Check for valid GPS coordinates
    const hasValidGPS = gpsReading.latitude && 
                        gpsReading.latitude !== 0 && 
                        gpsReading.latitude !== null &&
                        gpsReading.longitude && 
                        gpsReading.longitude !== 0 && 
                        gpsReading.longitude !== null;
    
    if (hasValidGPS) {
        // Update GPS display
        document.getElementById('lastLat').innerHTML = parseFloat(gpsReading.latitude).toFixed(6);
        document.getElementById('lastLng').innerHTML = parseFloat(gpsReading.longitude).toFixed(6);
        document.getElementById('lastAlt').innerHTML = gpsReading.altitude_meters ? parseFloat(gpsReading.altitude_meters).toFixed(1) : '--';
        document.getElementById('lastSpeed').innerHTML = gpsReading.speed_kmh ? parseFloat(gpsReading.speed_kmh).toFixed(1) : '--';
        document.getElementById('lastSats').innerHTML = gpsReading.satellites || '--';
        
        // Update GPS status badge
        const gpsStatus = document.getElementById('gpsStatus');
        gpsStatus.innerHTML = '📍 GPS: FIXED';
        gpsStatus.style.borderColor = '#00ff9d';
        gpsStatus.style.color = '#00ff9d';
        
        console.log('✅ GPS Display Updated');
    } else {
        console.log('⚠️ No valid GPS data in reading');
        document.getElementById('lastLat').innerHTML = '--';
        document.getElementById('lastLng').innerHTML = '--';
        document.getElementById('lastAlt').innerHTML = '--';
        document.getElementById('lastSpeed').innerHTML = '--';
        document.getElementById('lastSats').innerHTML = '--';
        
        const gpsStatus = document.getElementById('gpsStatus');
        gpsStatus.innerHTML = '📍 GPS: WAITING';
        gpsStatus.style.borderColor = '#ff8800';
        gpsStatus.style.color = '#ff8800';
    }
    
    // Update last update time
    if (gpsReading.reading_time) {
        document.getElementById('lastUpdate').innerHTML = moment(gpsReading.reading_time).fromNow();
    }
}

// Center Map - FIXED
function centerMap() {
    let lat = document.getElementById('lastLat').innerHTML;
    let lng = document.getElementById('lastLng').innerHTML;
    
    console.log('Center Map - Lat:', lat, 'Lng:', lng);
    
    if (lat && lng && lat !== '--' && lng !== '--') {
        // Open Google Maps
        window.open(`https://www.google.com/maps?q=${lat},${lng}&z=15`, '_blank');
    } else {
        // Try to get from the latest reading directly
        fetch(`${API_URL}?action=get_recent&limit=1`)
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success' && data.data.length > 0) {
                    const latest = data.data[0];
                    if (latest.latitude && latest.latitude !== 0) {
                        window.open(`https://www.google.com/maps?q=${latest.latitude},${latest.longitude}&z=15`, '_blank');
                    } else {
                        alert('No GPS coordinates available yet. Waiting for GPS fix.');
                    }
                } else {
                    alert('No GPS coordinates available yet. Waiting for GPS fix.');
                }
            })
            .catch(() => {
                alert('No GPS coordinates available yet. Waiting for GPS fix.');
            });
    }
}

// Fetch readings and update ALL displays
async function fetchReadings() {
    try {
        const res = await fetch(`${API_URL}?action=get_recent&limit=100`);
        const data = await res.json();
        
        if (data.status === 'success' && data.data && data.data.length > 0) {
            // Sort by reading_time descending
            const readings = data.data.sort((a, b) => new Date(b.reading_time) - new Date(a.reading_time));
            
            // Get the LATEST reading
            const latest = readings[0];
            
            console.log('=== LATEST READING ===');
            console.log('Raw GPS Data:', {
                latitude: latest.latitude,
                longitude: latest.longitude,
                altitude: latest.altitude_meters,
                satellites: latest.satellites,
                gps_fixed: latest.gps_fixed
            });
            
            // UPDATE DEVICE COUNTS
            const wifiCount = latest.wifi_devices || 0;
            const bleCount = latest.ble_devices || 0;
            const nrfCount = latest.nrf_devices_detected || 0;
            
            document.getElementById('wifiCount').innerHTML = wifiCount;
            document.getElementById('bleCount').innerHTML = bleCount;
            document.getElementById('nrfCount').innerHTML = nrfCount;
            
            // Update progress bars
            document.getElementById('wifiProgress').style.width = Math.min(100, (wifiCount / 100) * 100) + '%';
            document.getElementById('bleProgress').style.width = Math.min(100, (bleCount / 100) * 100) + '%';
            document.getElementById('nrfProgressBar').style.width = Math.min(100, (nrfCount / 100) * 100) + '%';
            
            // UPDATE RF DENSITY
            let rfDensityValue = latest.rf_density;
            let interferenceScore = latest.interference_score || 0;
            
            if (!rfDensityValue || rfDensityValue === '--') {
                if (interferenceScore >= 80) rfDensityValue = 'HIGH';
                else if (interferenceScore >= 40) rfDensityValue = 'MEDIUM';
                else rfDensityValue = 'LOW';
            }
            
            document.getElementById('rfDensity').innerHTML = rfDensityValue;
            
            // Color code RF Density
            const rfDensityEl = document.getElementById('rfDensity');
            rfDensityEl.className = `kpi-value rf-${rfDensityValue.toLowerCase()}`;
            
            // Set RF Density percentage
            let densityPercent = 20;
            if (rfDensityValue === 'HIGH') densityPercent = 100;
            else if (rfDensityValue === 'MEDIUM') densityPercent = 60;
            document.getElementById('rfDensityProgress').style.width = densityPercent + '%';
            
            // Update environment
            if (latest.temperature) {
                document.getElementById('tempHumid').innerHTML = `${parseFloat(latest.temperature).toFixed(1)}°C / ${(latest.humidity || 0).toFixed(0)}%`;
            }
            
            // UPDATE GPS LOCATION (FIXED)
            updateLocationInfo(readings);
            
            // Update connection status
            const lastReadingTime = new Date(latest.reading_time);
            const now = new Date();
            const diffSeconds = (now - lastReadingTime) / 1000;
            if (diffSeconds < 30) {
                document.getElementById('connectionStatus').innerHTML = '● LIVE';
                document.getElementById('connectionStatus').style.color = '#00ff9d';
            } else if (diffSeconds < 60) {
                document.getElementById('connectionStatus').innerHTML = '● DELAYED';
                document.getElementById('connectionStatus').style.color = '#ffcc00';
            } else {
                document.getElementById('connectionStatus').innerHTML = '● OFFLINE';
                document.getElementById('connectionStatus').style.color = '#ff4444';
            }
            
            // Update all displays
            updateTable(readings);
            updateCharts(readings);
            updateNRFInfo(readings);
            
            // Check for alerts
            const hasThreat = readings.some(r => r.threat_level === 'HIGH' || r.threat_level === 'CRITICAL');
            if (hasThreat) {
                const alertBanner = document.getElementById('alertBanner');
                alertBanner.style.display = 'block';
                document.getElementById('alertMessage').innerHTML = 'High interference detected in the spectrum! Check active events.';
                setTimeout(() => { alertBanner.style.display = 'none'; }, 10000);
            }
        } else {
            console.log('No readings found in database');
        }
    } catch(e) { 
        console.error('Readings error:', e); 
    }
}

function updateTable(readings) {
    const tbody = document.getElementById('tableBody');
    if (!readings || readings.length === 0) {
        tbody.innerHTML = '<tr><td colspan="9" style="text-align: center;">No readings available</td></tr>';
        return;
    }
    
    let html = '';
    readings.slice(0, 30).forEach(r => {
        const threatClass = r.threat_level === 'CRITICAL' ? 'threat-critical' :
                          (r.threat_level === 'HIGH' ? 'threat-high' :
                          (r.threat_level === 'MEDIUM' ? 'threat-medium' : ''));
        
        let rfDensityClass = '';
        if (r.rf_density === 'HIGH') rfDensityClass = 'threat-high';
        else if (r.rf_density === 'MEDIUM') rfDensityClass = 'threat-medium';
        
        let signalClass = 'signal-unknown';
        const signalType = (r.signal_type || 'unknown').toLowerCase();
        if (signalType.includes('wifi')) signalClass = 'signal-wifi';
        else if (signalType.includes('ble')) signalClass = 'signal-ble';
        else if (signalType.includes('nrf')) signalClass = 'signal-nrf';
        else if (r.is_interference) signalClass = 'signal-interference';
        
        html += `<tr>
                    <td>${moment(r.reading_time).format('HH:mm:ss')}</td>
                    <td class="${threatClass}">${r.signal_strength_dbm || '--'}</td>
                    <td><strong>${r.wifi_devices || 0}</strong></td>
                    <td><strong>${r.ble_devices || 0}</strong></td>
                    <td><strong>${r.nrf_devices_detected || 0}</strong></td>
                    <td>${r.interference_score || 0}</td>
                    <td class="${threatClass}"><strong>${r.threat_level || 'LOW'}</strong></td>
                    <td class="${rfDensityClass}">${r.rf_density || '--'}</td>
                    <td><span class="signal-badge ${signalClass}">${r.signal_type || 'unknown'}</span></td>
                </tr>`;
    });
    tbody.innerHTML = html;
}

function updateCharts(readings) {
    if (!readings || readings.length === 0) return;
    
    const reversed = [...readings].reverse();
    const labels = reversed.map(r => moment(r.reading_time).format('HH:mm'));
    const signals = reversed.map(r => r.signal_strength_dbm || -100);
    
    // Signal Chart
    if (signalChart) signalChart.destroy();
    const ctx = document.getElementById('signalChart').getContext('2d');
    signalChart = new Chart(ctx, {
        type: 'line',
        data: {
            labels: labels.slice(-30),
            datasets: [{
                label: 'Signal Strength (dBm)',
                data: signals.slice(-30),
                borderColor: '#00ff9d',
                backgroundColor: 'rgba(0, 255, 157, 0.1)',
                fill: true,
                tension: 0.3,
                pointRadius: 2,
                pointBackgroundColor: '#00ff9d'
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: { legend: { labels: { color: '#00ff9d' } } },
            scales: {
                y: { grid: { color: 'rgba(0, 255, 157, 0.1)' }, title: { display: true, text: 'dBm', color: '#00ff9d' } },
                x: { grid: { color: 'rgba(0, 255, 157, 0.1)' }, ticks: { maxRotation: 45, minRotation: 45 } }
            }
        }
    });
    
    // Device Chart - Use latest reading
    const latest = readings[0];
    if (devicesChart) devicesChart.destroy();
    const ctx2 = document.getElementById('devicesChart').getContext('2d');
    devicesChart = new Chart(ctx2, {
        type: 'bar',
        data: {
            labels: ['WiFi APs', 'BLE Devices', 'NRF24L01'],
            datasets: [{
                label: 'Devices Detected',
                data: [latest.wifi_devices || 0, latest.ble_devices || 0, latest.nrf_devices_detected || 0],
                backgroundColor: ['#2196f3', '#9c27b0', '#ff9800'],
                borderRadius: 8
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: { legend: { labels: { color: '#00ff9d' } } },
            scales: { y: { beginAtZero: true, grid: { color: 'rgba(0, 255, 157, 0.1)' } } }
        }
    });
    
    // Threat Distribution
    const threatCounts = { LOW: 0, MEDIUM: 0, HIGH: 0, CRITICAL: 0 };
    readings.forEach(r => {
        const level = r.threat_level || 'LOW';
        threatCounts[level] = (threatCounts[level] || 0) + 1;
    });
    
    if (threatChart) threatChart.destroy();
    const ctx3 = document.getElementById('threatChart').getContext('2d');
    threatChart = new Chart(ctx3, {
        type: 'doughnut',
        data: {
            labels: ['LOW', 'MEDIUM', 'HIGH', 'CRITICAL'],
            datasets: [{
                data: [threatCounts.LOW, threatCounts.MEDIUM, threatCounts.HIGH, threatCounts.CRITICAL],
                backgroundColor: ['#00ff9d', '#ffcc00', '#ff8800', '#ff4444'],
                borderWidth: 0
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: { legend: { position: 'bottom', labels: { color: '#00ff9d' } } }
        }
    });
}

function updateNRFInfo(readings) {
    if (!readings || readings.length === 0) return;
    const latest = readings[0];
    document.getElementById('nrfDevices').innerHTML = latest.nrf_devices_detected || 0;
    document.getElementById('nrfMaxSignal').innerHTML = latest.nrf_max_signal_dbm || '--';
    document.getElementById('nrfMaxChannel').innerHTML = latest.nrf_max_channel_mhz || '--';
    document.getElementById('nrfNoiseFloor').innerHTML = latest.nrf_avg_noise_dbm || '--';
    
    const maxSignal = latest.nrf_max_signal_dbm || -100;
    const nrfPercent = ((maxSignal + 100) / 80) * 100;
    document.getElementById('nrfSpectrumProgress').style.width = Math.min(100, Math.max(0, nrfPercent)) + '%';
}

async function fetchActiveEvents() {
    try {
        const res = await fetch(`${API_URL}?action=get_active_events`);
        const data = await res.json();
        if (data.status === 'success') {
            const tbody = document.getElementById('eventsBody');
            if (!data.data || data.data.length === 0) {
                tbody.innerHTML = '<tr><td colspan="6" style="text-align: center;">No active interference events</td></tr>';
                return;
            }
            let html = '';
            data.data.forEach(e => {
                const threatClass = e.threat_level === 'CRITICAL' ? 'threat-critical' : (e.threat_level === 'HIGH' ? 'threat-high' : 'threat-medium');
                html += `<tr>
                            <td>${moment(e.start_time).format('HH:mm:ss MMM D')}</td>
                            <td>${e.device_id || 'ESP32_01'}</td>
                            <td class="${threatClass}">${e.peak_signal_dbm || '--'} dBm</td>
                            <td class="${threatClass}"><strong>${e.threat_level || 'UNKNOWN'}</strong></td>
                            <td>${e.threat_type || 'RF_INTERFERENCE'}</td>
                            <td><button class="btn btn-danger" onclick="resolveEvent(${e.id})" style="padding: 4px 12px; font-size: 0.7rem;">Resolve</button></td>
                        </tr>`;
            });
            tbody.innerHTML = html;
        }
    } catch(e) { console.error('Events error:', e); }
}

async function resolveEvent(id) {
    if (confirm('Mark this interference event as resolved?')) {
        try {
            const res = await fetch(`${API_URL}?action=resolve_event&id=${id}&notes=Resolved by operator`);
            const data = await res.json();
            if (data.status === 'success') fetchActiveEvents();
        } catch(e) { console.error('Resolve error:', e); }
    }
}

async function runMLPrediction() {
    try {
        const res = await fetch(`${API_URL}?action=get_recent&limit=1`);
        const data = await res.json();
        if (data.status === 'success' && data.data.length > 0) {
            const latest = data.data[0];
            document.getElementById('aiStatus').innerHTML = '🔄 Analyzing...';
            
            // Calculate local prediction based on interference score
            const interferenceProb = Math.min(100, Math.max(0, (latest.interference_score || 0) / 2));
            const confidence = Math.min(100, Math.max(0, 50 + (latest.interference_score || 0) / 4));
            
            document.getElementById('aiStatus').innerHTML = '✅ Active (Local)';
            document.getElementById('interferenceProb').innerHTML = interferenceProb.toFixed(1) + '%';
            document.getElementById('confidence').innerHTML = confidence.toFixed(1) + '%';
            document.getElementById('aiThreatLevel').innerHTML = latest.threat_level || 'LOW';
            document.getElementById('mlProgress').style.width = interferenceProb + '%';
            
            const threatEl = document.getElementById('aiThreatLevel');
            threatEl.className = `threat-${(latest.threat_level || 'LOW').toLowerCase()}`;
        }
    } catch(e) {
        console.error('ML Prediction error:', e);
        document.getElementById('aiStatus').innerHTML = '⚠️ Local Mode';
    }
}

async function refreshAll() {
    updateRefreshTime();
    await fetchStats();
    await fetchReadings();
    await fetchActiveEvents();
    await runMLPrediction();
}

// Initial load
refreshAll();
// Auto-refresh every 5 seconds
setInterval(refreshAll, 5000);
</script>
</body>
</html>