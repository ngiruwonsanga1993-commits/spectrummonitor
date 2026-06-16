<?php
// ============================================================
// SPECTRUM MONITOR API - RENDER DEPLOYMENT VERSION
// Reads credentials from environment variables
// ============================================================

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200);
    exit();
}

error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/api_errors.log');

// ========== READ CREDENTIALS FROM ENVIRONMENT ==========
$db_host = getenv('MYSQL_HOST') ?: 'localhost';
$db_user = getenv('MYSQL_USER') ?: 'root';
$db_pass = getenv('MYSQL_PASSWORD') ?: '';
$db_name = getenv('MYSQL_DATABASE') ?: 'SpectrumMonitorDB';

$conn = new mysqli($db_host, $db_user, $db_pass, $db_name);
if ($conn->connect_error) {
    die(json_encode(["status" => "error", "message" => "DB connection failed: " . $conn->connect_error]));
}
$conn->set_charset("utf8mb4");

$action = $_GET['action'] ?? $_POST['action'] ?? '';

// ========== POST SPECTRUM DATA ==========
if ($action == 'post_spectrum') {
    $input = json_decode(file_get_contents('php://input'), true);
    
    // Extract fields
    $device_id = $input['device_id'] ?? 'ESP32_01';
    $signal_strength_dbm = $input['signal_strength_dbm'] ?? -100;
    $snr_db = $input['snr_db'] ?? 20;
    $bandwidth_khz = $input['bandwidth_khz'] ?? 20;
    
    // RF occupancy: float from ESP32 (rf_occupancy_percent)
    $rf_occupancy_float = isset($input['rf_occupancy_percent']) ? (float)$input['rf_occupancy_percent'] : 0;
    // Also the integer version (frequency_occupancy) for backward compatibility
    $frequency_occupancy = (int)$rf_occupancy_float;
    
    $signal_type = $input['signal_type'] ?? 'wifi';
    $is_interference = $input['is_interference'] ?? 0;
    $wifi_devices = $input['wifi_devices'] ?? 0;
    $ble_devices = $input['ble_devices'] ?? 0;
    $nrf_devices_detected = $input['nrf_devices_detected'] ?? 0;
    $interference_score = $input['interference_score'] ?? 0;
    $threat_level = $input['threat_level'] ?? 'LOW';
    $threat_score = $input['threat_score'] ?? 0;
    $busiest_channel = $input['busiest_channel'] ?? 0;
    $strongest_ssid = $input['strongest_ssid'] ?? null;
    $strongest_mac = $input['strongest_mac'] ?? null;
    $rf_density = $input['rf_density'] ?? 'LOW';
    $estimated_distance = $input['estimated_distance'] ?? null;
    $temperature = $input['temperature'] ?? null;
    $humidity = $input['humidity'] ?? null;
    $latitude = $input['latitude'] ?? null;
    $longitude = $input['longitude'] ?? null;
    $altitude_meters = $input['altitude_meters'] ?? null;
    $speed_kmh = $input['speed_kmh'] ?? null;
    $satellites = $input['satellites'] ?? 0;
    $gps_fixed = $input['gps_fixed'] ?? 0;
    $nrf_max_signal_dbm = $input['nrf_max_signal_dbm'] ?? null;
    $nrf_max_channel_mhz = $input['nrf_max_channel_mhz'] ?? null;
    $nrf_avg_noise_dbm = $input['nrf_avg_noise_dbm'] ?? null;
    
    $channel_occupancy = isset($input['channel_occupancy']) ? json_encode($input['channel_occupancy']) : null;
    $frequency_bands = isset($input['frequency_bands']) ? json_encode($input['frequency_bands']) : null;
    
    // ========== ML PREDICTION (9 features) ==========
    $features = [
        (float)2400,
        (float)$signal_strength_dbm,
        (float)$snr_db,
        (float)$bandwidth_khz,
        (float)$frequency_occupancy,
        (int)$wifi_devices,
        (int)$ble_devices,
        (int)$nrf_devices_detected,
        (int)$interference_score
    ];
    
    // Read ML server URL from environment, fallback to PythonAnywhere
    $ml_server_url = getenv('ML_SERVER_URL') ?: 'https://ngiruwonsanga.pythonanywhere.com/predict';
    $ml_result = callMLPrediction($features, $ml_server_url);
    $ml_prediction = null;
    if ($ml_result && isset($ml_result['threat_level']) && ($ml_result['confidence'] ?? 0) > 80) {
        $ml_prediction = json_encode($ml_result);
        $level_order = ['LOW'=>1, 'MEDIUM'=>2, 'HIGH'=>3, 'CRITICAL'=>4];
        if (($level_order[$ml_result['threat_level']] ?? 1) > ($level_order[$threat_level] ?? 1)) {
            $threat_level = $ml_result['threat_level'];
            $is_interference = ($threat_level == 'HIGH' || $threat_level == 'CRITICAL') ? 1 : 0;
        }
    }
    
    // ========== INSERT INTO DATABASE ==========
    $sql = "INSERT INTO spectrum_readings 
            (device_id, frequency_mhz, signal_strength_dbm, snr_db, bandwidth_khz,
             frequency_occupancy, signal_type, is_interference, wifi_devices, ble_devices,
             nrf_devices_detected, interference_score, threat_level, threat_score,
             busiest_channel, strongest_ssid, strongest_mac, rf_density, estimated_distance,
             temperature, humidity, latitude, longitude, altitude_meters, speed_kmh,
             satellites, gps_fixed, nrf_max_signal_dbm, nrf_max_channel_mhz, nrf_avg_noise_dbm,
             frequency_bands, ml_prediction, channel_occupancy, rf_occupancy_percent)
            VALUES (?, 2400, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("siiiiisiiiiissssidddddiidiiiiissd",
        $device_id, $signal_strength_dbm, $snr_db, $bandwidth_khz,
        $frequency_occupancy, $signal_type, $is_interference,
        $wifi_devices, $ble_devices, $nrf_devices_detected, $interference_score,
        $threat_level, $threat_score, $busiest_channel, $strongest_ssid,
        $strongest_mac, $rf_density, $estimated_distance, $temperature,
        $humidity, $latitude, $longitude, $altitude_meters, $speed_kmh,
        $satellites, $gps_fixed, $nrf_max_signal_dbm, $nrf_max_channel_mhz,
        $nrf_avg_noise_dbm, $frequency_bands, $ml_prediction, $channel_occupancy,
        $rf_occupancy_float
    );
    
    if ($stmt->execute()) {
        // Store in ml_training_data (optional)
        $features_json = json_encode([
            'frequency_mhz' => 2400,
            'signal_strength_dbm' => $signal_strength_dbm,
            'snr_db' => $snr_db,
            'bandwidth_khz' => $bandwidth_khz,
            'frequency_occupancy' => $frequency_occupancy,
            'wifi_devices' => $wifi_devices,
            'ble_devices' => $ble_devices,
            'nrf_devices' => $nrf_devices_detected,
            'interference_score' => $interference_score
        ]);
        $mlDataSql = "INSERT INTO ml_training_data (features, is_interference, threat_level, source) VALUES (?, ?, ?, 'esp32')";
        $mlStmt = $conn->prepare($mlDataSql);
        $mlStmt->bind_param("sis", $features_json, $is_interference, $threat_level);
        $mlStmt->execute();
        $mlStmt->close();
        
        echo json_encode(["status" => "success", "message" => "Data recorded", "id" => $conn->insert_id]);
    } else {
        echo json_encode(["status" => "error", "message" => $stmt->error]);
    }
    $stmt->close();
}

// ========== GET RECENT READINGS ==========
elseif ($action == 'get_recent') {
    $limit = min(intval($_GET['limit'] ?? 50), 500);
    $sql = "SELECT * FROM spectrum_readings ORDER BY reading_time DESC LIMIT ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $limit);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = [];
    while ($row = $result->fetch_assoc()) {
        if ($row['frequency_bands']) $row['frequency_bands'] = json_decode($row['frequency_bands'], true);
        if ($row['ml_prediction']) $row['ml_prediction'] = json_decode($row['ml_prediction'], true);
        if ($row['channel_occupancy']) $row['channel_occupancy'] = json_decode($row['channel_occupancy'], true);
        $row['rf_occupancy_percent'] = (float)$row['rf_occupancy_percent'];
        $data[] = $row;
    }
    echo json_encode(["status" => "success", "data" => $data]);
    $stmt->close();
}

// ========== CLEAR OLD CRITICAL READINGS ==========
elseif ($action == 'clear_old_critical') {
    $hours = intval($_GET['hours'] ?? 1);
    $sql = "DELETE FROM spectrum_readings WHERE threat_level IN ('HIGH','CRITICAL') AND reading_time < DATE_SUB(NOW(), INTERVAL ? HOUR)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $hours);
    $stmt->execute();
    $deleted = $stmt->affected_rows;
    echo json_encode(["status" => "success", "deleted_rows" => $deleted, "message" => "Old critical entries removed"]);
    $stmt->close();
}

// ========== GET STATISTICS ==========
elseif ($action == 'get_stats') {
    $hours = intval($_GET['hours'] ?? 24);
    $sql = "SELECT 
                COUNT(*) as total_readings,
                ROUND(AVG(signal_strength_dbm), 2) as avg_signal,
                SUM(CASE WHEN is_interference = 1 THEN 1 ELSE 0 END) as interference_count,
                MAX(CASE WHEN threat_level = 'CRITICAL' THEN 1 ELSE 0 END) as has_critical,
                MAX(CASE WHEN threat_level = 'HIGH' THEN 1 ELSE 0 END) as has_high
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

// ========== ACTIVE INTERFERENCE EVENTS ==========
elseif ($action == 'get_active_events') {
    $sql = "SELECT * FROM interference_events WHERE resolved = 0 ORDER BY start_time DESC";
    $result = $conn->query($sql);
    $events = [];
    while ($row = $result->fetch_assoc()) $events[] = $row;
    echo json_encode(["status" => "success", "data" => $events]);
}
elseif ($action == 'resolve_event') {
    $id = intval($_GET['id'] ?? 0);
    $notes = $_GET['notes'] ?? 'Resolved';
    $sql = "UPDATE interference_events SET resolved = 1, end_time = NOW(), resolution_notes = ? WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("si", $notes, $id);
    $stmt->execute();
    echo json_encode(["status" => "success"]);
    $stmt->close();
}
else {
    echo json_encode(["status" => "error", "message" => "Invalid action. Available: post_spectrum, get_recent, get_stats, get_active_events, resolve_event, clear_old_critical"]);
}

$conn->close();

// ========== HELPER: Call ML Prediction Service ==========
function callMLPrediction($features, $ml_server_url) {
    $data = ['features' => $features];
    $ch = curl_init($ml_server_url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 2);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($httpCode == 200 && $response) {
        $result = json_decode($response, true);
        if (isset($result['threat_level']) && isset($result['confidence'])) {
            return $result;
        }
    }
    error_log("ML prediction failed: HTTP $httpCode, response: " . substr($response, 0, 200));
    return null;
}
?>