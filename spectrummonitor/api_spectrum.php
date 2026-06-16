<?php
// ============================================================
// SPECTRUM MONITOR API - COMPLETE VERSION
// Includes: ESP32 Data Reception, ML Training, Predictions, User Auth
// ============================================================

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200);
    exit();
}

// ============================================================
// DATABASE CONFIGURATION
// ============================================================
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'SpectrumMonitorDB');

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if ($conn->connect_error) {
    die(json_encode(["status" => "error", "message" => "DB connection failed: " . $conn->connect_error]));
}

$conn->set_charset("utf8mb4");
$action = $_GET['action'] ?? $_POST['action'] ?? '';

// ============================================================
// HELPER FUNCTIONS
// ============================================================

function rfDensityToScore($density) {
    $mapping = ['LOW' => 0, 'MEDIUM' => 1, 'HIGH' => 2];
    return $mapping[$density] ?? 0;
}

function determineThreatLevel($score, $interferenceScore) {
    if ($score >= 90 || $interferenceScore > 120) return 'CRITICAL';
    if ($score >= 60 || $interferenceScore > 90) return 'HIGH';
    if ($score >= 30 || $interferenceScore > 50) return 'MEDIUM';
    return 'LOW';
}

// ============================================================
// ACTION: POST SPECTRUM DATA (from ESP32)
// ============================================================
if ($action == 'post_spectrum') {
    $input = json_decode(file_get_contents('php://input'), true);
    
    // Extract data matching ESP32 JSON structure
    $device_id = isset($input['device_id']) ? $input['device_id'] : 'ESP32_01';
    $frequency_mhz = isset($input['frequency_mhz']) ? (float)$input['frequency_mhz'] : 2400;
    $signal_strength_dbm = isset($input['signal_strength_dbm']) ? (int)$input['signal_strength_dbm'] : -100;
    $snr_db = isset($input['snr_db']) ? (int)$input['snr_db'] : null;
    $bandwidth_khz = isset($input['bandwidth_khz']) ? (int)$input['bandwidth_khz'] : 20;
    $frequency_occupancy = isset($input['frequency_occupancy']) ? (int)$input['frequency_occupancy'] : 0;
    $signal_type = isset($input['signal_type']) ? $input['signal_type'] : 'wifi';
    $is_interference = isset($input['is_interference']) ? (int)$input['is_interference'] : 0;
    
    // WiFi/BLE/NRF Data
    $wifi_devices = isset($input['wifi_devices']) ? (int)$input['wifi_devices'] : 0;
    $ble_devices = isset($input['ble_devices']) ? (int)$input['ble_devices'] : 0;
    $interference_score = isset($input['interference_score']) ? (int)$input['interference_score'] : 0;
    $threat_level = isset($input['threat_level']) ? $input['threat_level'] : 'LOW';
    $threat_score = isset($input['threat_score']) ? (int)$input['threat_score'] : 0;
    $busiest_channel = isset($input['busiest_channel']) ? (int)$input['busiest_channel'] : 0;
    $strongest_ssid = isset($input['strongest_ssid']) ? $input['strongest_ssid'] : null;
    $strongest_mac = isset($input['strongest_mac']) ? $input['strongest_mac'] : null;
    $rf_density = isset($input['rf_density']) ? $input['rf_density'] : 'LOW';
    $estimated_distance = isset($input['estimated_distance']) ? (float)$input['estimated_distance'] : null;
    
    // NRF24L01 Specific Data
    $nrf_devices_detected = isset($input['nrf_devices_detected']) ? (int)$input['nrf_devices_detected'] : 0;
    $nrf_max_signal_dbm = isset($input['nrf_max_signal_dbm']) ? (int)$input['nrf_max_signal_dbm'] : null;
    $nrf_max_channel_mhz = isset($input['nrf_max_channel_mhz']) ? (int)$input['nrf_max_channel_mhz'] : null;
    $nrf_avg_noise_dbm = isset($input['nrf_avg_noise_dbm']) ? (int)$input['nrf_avg_noise_dbm'] : null;
    
    // Environmental Data
    $temperature = isset($input['temperature']) ? (float)$input['temperature'] : null;
    $humidity = isset($input['humidity']) ? (float)$input['humidity'] : null;
    $latitude = isset($input['latitude']) ? (float)$input['latitude'] : null;
    $longitude = isset($input['longitude']) ? (float)$input['longitude'] : null;
    $altitude_meters = isset($input['altitude_meters']) ? (float)$input['altitude_meters'] : null;
    $speed_kmh = isset($input['speed_kmh']) ? (float)$input['speed_kmh'] : null;
    $satellites = isset($input['satellites']) ? (int)$input['satellites'] : 0;
    $gps_fixed = isset($input['gps_fixed']) ? (int)$input['gps_fixed'] : 0;
    
    // Frequency bands data
    $frequency_bands = isset($input['frequency_bands']) ? json_encode($input['frequency_bands']) : null;
    
    // ML Prediction (call Python ML server)
    $ml_prediction = null;
    $ml_features = [
        $frequency_mhz,
        $signal_strength_dbm,
        $snr_db ?? 20,
        $bandwidth_khz,
        $frequency_occupancy,
        $wifi_devices,
        $ble_devices,
        $nrf_devices_detected,
        $interference_score,
        rfDensityToScore($rf_density)
    ];
    
    // Call ML server for prediction (optional, non-blocking)
    $ml_result = callMLPrediction($ml_features, $rf_density);
    if ($ml_result) {
        $ml_prediction = json_encode($ml_result);
        // Update threat level from ML if more confident
        if (isset($ml_result['threat_level']) && $ml_result['confidence'] > 0.7) {
            $ml_threat_level = $ml_result['threat_level'];
            $ml_levels = ['LOW' => 1, 'MEDIUM' => 2, 'HIGH' => 3, 'CRITICAL' => 4];
            $current_level_num = $ml_levels[$threat_level] ?? 1;
            $ml_level_num = $ml_levels[$ml_threat_level] ?? 1;
            if ($ml_level_num > $current_level_num) {
                $threat_level = $ml_threat_level;
                $is_interference = ($ml_threat_level == 'HIGH' || $ml_threat_level == 'CRITICAL') ? 1 : $is_interference;
            }
        }
    }
    
    // Insert into database
    $sql = "INSERT INTO spectrum_readings 
            (device_id, frequency_mhz, signal_strength_dbm, snr_db, 
             bandwidth_khz, frequency_occupancy, signal_type, is_interference,
             wifi_devices, ble_devices, nrf_devices_detected, interference_score,
             threat_level, threat_score, busiest_channel, strongest_ssid,
             strongest_mac, rf_density, estimated_distance, temperature,
             humidity, latitude, longitude, altitude_meters, speed_kmh,
             satellites, gps_fixed, nrf_max_signal_dbm, nrf_max_channel_mhz,
             nrf_avg_noise_dbm, frequency_bands, ml_prediction) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("siiiiisiiiiissssidddddiidiiiiiss", 
        $device_id, $frequency_mhz, $signal_strength_dbm, $snr_db,
        $bandwidth_khz, $frequency_occupancy, $signal_type, $is_interference,
        $wifi_devices, $ble_devices, $nrf_devices_detected, $interference_score,
        $threat_level, $threat_score, $busiest_channel, $strongest_ssid,
        $strongest_mac, $rf_density, $estimated_distance, $temperature,
        $humidity, $latitude, $longitude, $altitude_meters, $speed_kmh,
        $satellites, $gps_fixed, $nrf_max_signal_dbm, $nrf_max_channel_mhz,
        $nrf_avg_noise_dbm, $frequency_bands, $ml_prediction
    );
    
    if ($stmt->execute()) {
        $insertId = $conn->insert_id;
        
        // Save to ML training data
        $features_json = json_encode([
            'frequency_mhz' => $frequency_mhz,
            'signal_strength_dbm' => $signal_strength_dbm,
            'snr_db' => $snr_db,
            'bandwidth_khz' => $bandwidth_khz,
            'frequency_occupancy' => $frequency_occupancy,
            'wifi_devices' => $wifi_devices,
            'ble_devices' => $ble_devices,
            'nrf_devices' => $nrf_devices_detected,
            'interference_score' => $interference_score,
            'rf_density' => $rf_density
        ]);
        
        $mlDataSql = "INSERT INTO ml_training_data (features, is_interference, threat_level, source) VALUES (?, ?, ?, 'esp32')";
        $mlStmt = $conn->prepare($mlDataSql);
        $mlStmt->bind_param("sis", $features_json, $is_interference, $threat_level);
        $mlStmt->execute();
        $mlStmt->close();
        
        // Create interference event if threat is HIGH or CRITICAL
        if (in_array($threat_level, ['HIGH', 'CRITICAL'])) {
            $checkSql = "SELECT id FROM interference_events 
                        WHERE device_id = ? AND resolved = 0 
                        AND start_time >= DATE_SUB(NOW(), INTERVAL 5 MINUTE)";
            $checkStmt = $conn->prepare($checkSql);
            $checkStmt->bind_param("s", $device_id);
            $checkStmt->execute();
            $checkResult = $checkStmt->get_result();
            
            if ($checkResult->num_rows == 0) {
                $insertSql = "INSERT INTO interference_events 
                              (device_id, start_time, peak_signal_dbm, threat_level, threat_type, avg_signal_dbm) 
                              VALUES (?, NOW(), ?, ?, ?, ?)";
                $insertStmt = $conn->prepare($insertSql);
                $threat_type = $signal_type ?? 'RF_INTERFERENCE';
                $insertStmt->bind_param("sissi", $device_id, $signal_strength_dbm, $threat_level, $threat_type, $interference_score);
                $insertStmt->execute();
                $insertStmt->close();
            }
            $checkStmt->close();
        }
        
        echo json_encode([
            "status" => "success", 
            "message" => "Data recorded", 
            "id" => $insertId,
            "ml_prediction" => $ml_result
        ]);
    } else {
        echo json_encode([
            "status" => "error", 
            "message" => $stmt->error
        ]);
    }
    $stmt->close();
}

// ============================================================
// ACTION: GET LATEST READINGS
// ============================================================
elseif ($action == 'get_recent') {
    $limit = min(intval($_GET['limit'] ?? 50), 500);
    $sql = "SELECT * FROM spectrum_readings ORDER BY reading_time DESC LIMIT ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $limit);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = [];
    while ($row = $result->fetch_assoc()) {
        if ($row['frequency_bands']) {
            $row['frequency_bands'] = json_decode($row['frequency_bands'], true);
        }
        if ($row['ml_prediction']) {
            $row['ml_prediction'] = json_decode($row['ml_prediction'], true);
        }
        $data[] = $row;
    }
    echo json_encode(["status" => "success", "data" => $data]);
    $stmt->close();
}

// ============================================================
// ACTION: GET STATISTICS
// ============================================================
elseif ($action == 'get_stats') {
    $hours = intval($_GET['hours'] ?? 24);
    
    $sql = "SELECT 
                COUNT(*) as total_readings,
                ROUND(AVG(signal_strength_dbm), 2) as avg_signal,
                MAX(signal_strength_dbm) as max_signal,
                MIN(signal_strength_dbm) as min_signal,
                ROUND(AVG(wifi_devices), 1) as avg_wifi,
                ROUND(AVG(ble_devices), 1) as avg_ble,
                ROUND(AVG(nrf_devices_detected), 1) as avg_nrf,
                SUM(CASE WHEN is_interference = 1 THEN 1 ELSE 0 END) as interference_count,
                MAX(CASE WHEN threat_level = 'CRITICAL' THEN 1 ELSE 0 END) as has_critical,
                MAX(CASE WHEN threat_level = 'HIGH' THEN 1 ELSE 0 END) as has_high,
                ROUND(AVG(interference_score), 2) as avg_interference_score,
                MAX(reading_time) as last_reading
            FROM spectrum_readings 
            WHERE reading_time >= DATE_SUB(NOW(), INTERVAL ? HOUR)";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $hours);
    $stmt->execute();
    $result = $stmt->get_result();
    $stats = $result->fetch_assoc();
    
    echo json_encode(["status" => "success", "data" => $stats]);
    $stmt->close();
}

// ============================================================
// ACTION: GET ACTIVE INTERFERENCE EVENTS
// ============================================================
elseif ($action == 'get_active_events') {
    $sql = "SELECT * FROM interference_events WHERE resolved = 0 ORDER BY start_time DESC";
    $result = $conn->query($sql);
    $events = [];
    while ($row = $result->fetch_assoc()) {
        $events[] = $row;
    }
    echo json_encode(["status" => "success", "data" => $events]);
}

// ============================================================
// ACTION: RESOLVE INTERFERENCE EVENT
// ============================================================
elseif ($action == 'resolve_event') {
    $id = intval($_GET['id'] ?? 0);
    $notes = $_GET['notes'] ?? 'Resolved by operator';
    
    $sql = "UPDATE interference_events SET resolved = 1, end_time = NOW(), resolution_notes = ? WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("si", $notes, $id);
    
    if ($stmt->execute()) {
        echo json_encode(["status" => "success", "message" => "Event resolved"]);
    } else {
        echo json_encode(["status" => "error", "message" => $stmt->error]);
    }
    $stmt->close();
}

// ============================================================
// ACTION: GET THREAT SUMMARY
// ============================================================
elseif ($action == 'get_threat_summary') {
    $hours = intval($_GET['hours'] ?? 24);
    $sql = "SELECT 
                threat_level,
                COUNT(*) as count,
                ROUND(AVG(signal_strength_dbm), 2) as avg_signal
            FROM spectrum_readings 
            WHERE reading_time >= DATE_SUB(NOW(), INTERVAL ? HOUR)
            GROUP BY threat_level
            ORDER BY FIELD(threat_level, 'CRITICAL', 'HIGH', 'MEDIUM', 'LOW')";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $hours);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = [];
    while ($row = $result->fetch_assoc()) {
        $data[] = $row;
    }
    echo json_encode(["status" => "success", "data" => $data]);
    $stmt->close();
}

// ============================================================
// ACTION: GET ALERTS (last 5 minutes)
// ============================================================
elseif ($action == 'get_alerts') {
    $sql = "SELECT id, device_id, reading_time, signal_strength_dbm, wifi_devices, 
                   ble_devices, nrf_devices_detected, threat_level, threat_score, 
                   signal_type, latitude, longitude, rf_density
            FROM spectrum_readings 
            WHERE (threat_level IN ('HIGH', 'CRITICAL') OR is_interference = 1)
            AND reading_time >= DATE_SUB(NOW(), INTERVAL 5 MINUTE)
            ORDER BY reading_time DESC";
    
    $result = $conn->query($sql);
    $alerts = [];
    while ($row = $result->fetch_assoc()) {
        $alerts[] = $row;
    }
    echo json_encode(["status" => "success", "alerts" => $alerts, "count" => count($alerts)]);
}

// ============================================================
// ACTION: GET DEVICE INFO
// ============================================================
elseif ($action == 'get_devices') {
    $sql = "SELECT DISTINCT device_id, MIN(reading_time) as first_seen, 
                   MAX(reading_time) as last_seen, COUNT(*) as readings_count,
                   MAX(threat_level) as max_threat
            FROM spectrum_readings 
            GROUP BY device_id";
    $result = $conn->query($sql);
    $devices = [];
    while ($row = $result->fetch_assoc()) {
        $devices[] = $row;
    }
    echo json_encode(["status" => "success", "devices" => $devices]);
}

// ============================================================
// ACTION: GET GPS HISTORY
// ============================================================
elseif ($action == 'get_gps_history') {
    $hours = intval($_GET['hours'] ?? 24);
    $sql = "SELECT id, reading_time, latitude, longitude, altitude_meters, 
                   speed_kmh, satellites, gps_fixed, signal_strength_dbm, threat_level
            FROM spectrum_readings 
            WHERE latitude IS NOT NULL AND latitude != 0
            AND reading_time >= DATE_SUB(NOW(), INTERVAL ? HOUR)
            ORDER BY reading_time DESC";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $hours);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = [];
    while ($row = $result->fetch_assoc()) {
        $data[] = $row;
    }
    echo json_encode(["status" => "success", "data" => $data]);
    $stmt->close();
}

// ============================================================
// ACTION: TRAIN ML MODEL
// ============================================================
elseif ($action == 'train_ml_model') {
    $result = trainMLModel($conn);
    echo json_encode($result);
}

// ============================================================
// ACTION: GET TRAINING STATS
// ============================================================
elseif ($action == 'get_training_stats') {
    $sql = "SELECT 
                COUNT(*) as total_samples,
                SUM(CASE WHEN is_interference = 1 THEN 1 ELSE 0 END) as interference_samples,
                SUM(CASE WHEN is_interference = 0 THEN 1 ELSE 0 END) as normal_samples,
                COUNT(DISTINCT threat_level) as threat_levels,
                MAX(created_at) as last_sample
            FROM ml_training_data";
    $result = $conn->query($sql);
    $stats = $result->fetch_assoc();
    
    // Get class distribution
    $classSql = "SELECT threat_level, COUNT(*) as count FROM ml_training_data GROUP BY threat_level";
    $classResult = $conn->query($classSql);
    $classDistribution = [];
    while ($row = $classResult->fetch_assoc()) {
        $classDistribution[] = $row;
    }
    
    echo json_encode([
        "status" => "success", 
        "total_samples" => $stats['total_samples'] ?? 0,
        "interference_samples" => $stats['interference_samples'] ?? 0,
        "normal_samples" => $stats['normal_samples'] ?? 0,
        "class_distribution" => $classDistribution,
        "last_sample" => $stats['last_sample']
    ]);
}

// ============================================================
// ACTION: GET MODEL PERFORMANCE
// ============================================================
elseif ($action == 'get_model_performance') {
    $sql = "SELECT * FROM ml_models WHERE is_active = 1 ORDER BY trained_at DESC LIMIT 1";
    $result = $conn->query($sql);
    $model = $result->fetch_assoc();
    
    if ($model) {
        if ($model['parameters']) {
            $model['parameters'] = json_decode($model['parameters'], true);
        }
        echo json_encode(["status" => "success", "model" => $model]);
    } else {
        echo json_encode(["status" => "success", "model" => null, "message" => "No trained model found"]);
    }
}

// ============================================================
// ACTION: LOG PREDICTION
// ============================================================
elseif ($action == 'log_prediction') {
    $input = json_decode(file_get_contents('php://input'), true);
    $features = json_encode($input['features'] ?? []);
    $prediction = $input['prediction'] ?? 'LOW';
    $confidence = $input['confidence'] ?? 0;
    $probability = $input['probability'] ?? 0;
    
    $sql = "INSERT INTO ml_predictions (features, threat_level, confidence, probability, created_at) VALUES (?, ?, ?, ?, NOW())";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ssdd", $features, $prediction, $confidence, $probability);
    
    if ($stmt->execute()) {
        echo json_encode(["status" => "success", "id" => $conn->insert_id]);
    } else {
        echo json_encode(["status" => "error", "message" => $stmt->error]);
    }
    $stmt->close();
}

// ============================================================
// ACTION: GET RECENT PREDICTIONS
// ============================================================
elseif ($action == 'get_recent_predictions') {
    $limit = min(intval($_GET['limit'] ?? 50), 200);
    $sql = "SELECT * FROM ml_predictions ORDER BY created_at DESC LIMIT ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $limit);
    $stmt->execute();
    $result = $stmt->get_result();
    $predictions = [];
    while ($row = $result->fetch_assoc()) {
        if ($row['features']) {
            $row['features'] = json_decode($row['features'], true);
        }
        $predictions[] = $row;
    }
    echo json_encode(["status" => "success", "predictions" => $predictions]);
    $stmt->close();
}

// ============================================================
// ACTION: SUBMIT MANUAL OBSERVATION
// ============================================================
elseif ($action == 'post_observation') {
    $input = json_decode(file_get_contents('php://input'), true);
    
    $location = $input['location'] ?? null;
    $noise_description = $input['noise_description'] ?? null;
    $suspected_source = $input['suspected_source'] ?? null;
    $interference_severity = $input['interference_severity'] ?? 3;
    $notes = $input['notes'] ?? null;
    
    $sql = "INSERT INTO manual_observations (location, noise_description, suspected_source, interference_severity, notes) VALUES (?, ?, ?, ?, ?)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("sssis", $location, $noise_description, $suspected_source, $interference_severity, $notes);
    
    if ($stmt->execute()) {
        echo json_encode(["status" => "success", "id" => $conn->insert_id]);
    } else {
        echo json_encode(["status" => "error", "message" => $stmt->error]);
    }
    $stmt->close();
}

// ============================================================
// ACTION: GET DASHBOARD SUMMARY
// ============================================================
elseif ($action == 'get_dashboard_summary') {
    // Get latest reading
    $latestSql = "SELECT * FROM spectrum_readings ORDER BY reading_time DESC LIMIT 1";
    $latestResult = $conn->query($latestSql);
    $latest = $latestResult->fetch_assoc();
    
    // Get today's stats
    $todaySql = "SELECT 
                    COUNT(*) as count,
                    ROUND(AVG(signal_strength_dbm), 2) as avg_signal,
                    SUM(CASE WHEN threat_level IN ('HIGH', 'CRITICAL') THEN 1 ELSE 0 END) as threats
                 FROM spectrum_readings 
                 WHERE DATE(reading_time) = CURDATE()";
    $todayResult = $conn->query($todaySql);
    $today = $todayResult->fetch_assoc();
    
    // Get active events count
    $eventsSql = "SELECT COUNT(*) as active FROM interference_events WHERE resolved = 0";
    $eventsResult = $conn->query($eventsSql);
    $events = $eventsResult->fetch_assoc();
    
    echo json_encode([
        "status" => "success",
        "latest" => $latest,
        "today" => [
            "readings" => $today['count'] ?? 0,
            "avg_signal" => $today['avg_signal'] ?? 0,
            "threats" => $today['threats'] ?? 0
        ],
        "active_events" => $events['active'] ?? 0,
        "timestamp" => date('Y-m-d H:i:s')
    ]);
}

// ============================================================
// DEFAULT ACTION
// ============================================================
else {
    echo json_encode([
        "status" => "error", 
        "message" => "Invalid action. Available actions: post_spectrum, get_recent, get_stats, get_active_events, resolve_event, get_threat_summary, get_alerts, get_devices, get_gps_history, train_ml_model, get_training_stats, get_model_performance, log_prediction, get_recent_predictions, post_observation, get_dashboard_summary"
    ]);
}

$conn->close();

// ============================================================
// HELPER FUNCTION: Call ML Server for Prediction
// ============================================================
function callMLPrediction($features, $rf_density) {
    $ml_server_url = 'http://localhost:5002/predict';
    
    $data = [
        'features' => $features,
        'rf_density' => $rf_density
    ];
    
    $ch = curl_init($ml_server_url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 2); // 2 second timeout (non-blocking)
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($httpCode == 200 && $response) {
        return json_decode($response, true);
    }
    
    return null;
}

// ============================================================
// HELPER FUNCTION: Train ML Model
// ============================================================
function trainMLModel($conn) {
    // Fetch training data from database
    $sql = "SELECT features, is_interference, threat_level FROM ml_training_data WHERE used_for_training = 0 LIMIT 5000";
    $result = $conn->query($sql);
    
    $trainingData = [];
    while ($row = $result->fetch_assoc()) {
        $features = json_decode($row['features'], true);
        if ($features) {
            $trainingData[] = [
                'features' => [
                    $features['frequency_mhz'] ?? 2400,
                    $features['signal_strength_dbm'] ?? -60,
                    $features['snr_db'] ?? 20,
                    $features['bandwidth_khz'] ?? 20,
                    $features['frequency_occupancy'] ?? 50,
                    $features['wifi_devices'] ?? 10,
                    $features['ble_devices'] ?? 5,
                    $features['nrf_devices'] ?? 0,
                    $features['interference_score'] ?? 50,
                    rfDensityToScore($features['rf_density'] ?? 'LOW')
                ],
                'is_interference' => $row['is_interference'],
                'threat_level' => $row['threat_level']
            ];
        }
    }
    
    if (empty($trainingData)) {
        return ["status" => "error", "message" => "No training data available. Run ESP32 to collect data first."];
    }
    
    // Save to CSV for Python ML server
    $csvFile = 'training_data_' . date('Ymd_His') . '.csv';
    $fp = fopen($csvFile, 'w');
    fputcsv($fp, ['frequency_mhz', 'signal_strength_dbm', 'snr_db', 'bandwidth_khz', 
                  'frequency_occupancy', 'wifi_devices', 'ble_devices', 'nrf_devices', 
                  'interference_score', 'rf_density_score', 'is_interference', 'threat_level']);
    
    foreach ($trainingData as $data) {
        fputcsv($fp, array_merge($data['features'], [$data['is_interference'], $data['threat_level']]));
    }
    fclose($fp);
    
    // Call Python ML server to train
    $ch = curl_init('http://localhost:5002/train');
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['filepath' => $csvFile]));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 60); // 60 second timeout for training
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($httpCode == 200) {
        $result = json_decode($response, true);
        $accuracy = $result['accuracy'] ?? 0.85;
        $samples = count($trainingData);
        
        // Mark data as used for training
        $update = $conn->prepare("UPDATE ml_training_data SET used_for_training = 1 WHERE used_for_training = 0 LIMIT 5000");
        $update->execute();
        
        // Save model info to database
        $stmt = $conn->prepare("INSERT INTO ml_models (model_name, model_type, accuracy, training_samples, file_path, parameters, is_active) VALUES ('spectrum_model', 'random_forest', ?, ?, ?, ?, 1)");
        $modelName = 'spectrum_model_' . date('Ymd_His');
        $params = json_encode(['algorithm' => 'RandomForest', 'features' => 10, 'samples' => $samples]);
        $stmt->bind_param("siss", $modelName, $accuracy, $samples, $csvFile);
        $stmt->execute();
        $newId = $conn->insert_id;
        
        // Deactivate other models
        $conn->query("UPDATE ml_models SET is_active = 0 WHERE id != $newId");
        
        return [
            "status" => "success", 
            "accuracy" => $accuracy, 
            "samples" => $samples, 
            "model_path" => $csvFile,
            "model_id" => $newId
        ];
    }
    
    return ["status" => "error", "message" => "ML server training failed. Make sure ML server is running on port 5002."];
}
?>