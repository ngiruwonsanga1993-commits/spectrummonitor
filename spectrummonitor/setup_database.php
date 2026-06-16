<?php
// ============================================================
// SPECTRUM MONITOR - COMPLETE DATABASE SETUP
// Includes users, spectrum readings, ML models
// ============================================================

session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<!DOCTYPE html>
<html>
<head>
    <title>Spectrum Monitor - Database Setup</title>
    <style>
        body { font-family: monospace; background: #0a0e27; color: #00ff9d; padding: 20px; }
        .success { color: #00ff9d; }
        .error { color: #ff4444; }
        .info { color: #ffcc00; }
        pre { background: #1a1f3a; padding: 10px; border-radius: 5px; overflow-x: auto; }
    </style>
</head>
<body>
<h1>📡 SPECTRUM MONITOR - DATABASE SETUP</h1>";

$host = 'localhost';
$user = 'root';
$pass = '';
$db = 'SpectrumMonitorDB';

// Create connection
$conn = new mysqli($host, $user, $pass);

if ($conn->connect_error) {
    die("<p class='error'>Connection failed: " . $conn->connect_error . "</p>");
}

// Create database
$sql = "CREATE DATABASE IF NOT EXISTS $db";
if ($conn->query($sql)) {
    echo "<p class='success'>✓ Database '$db' created/verified</p>";
} else {
    echo "<p class='error'>✗ Error: " . $conn->error . "</p>";
}

$conn->select_db($db);

// ============================================================
// USERS TABLE (for login)
// ============================================================
$usersTable = "CREATE TABLE IF NOT EXISTS users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    username VARCHAR(50) UNIQUE NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    full_name VARCHAR(100),
    role ENUM('admin', 'operator', 'viewer') DEFAULT 'operator',
    api_key VARCHAR(64) UNIQUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_login TIMESTAMP NULL,
    is_active BOOLEAN DEFAULT TRUE,
    INDEX idx_username (username),
    INDEX idx_role (role)
)";

if ($conn->query($usersTable)) {
    echo "<p class='success'>✓ Users table created</p>";
} else {
    echo "<p class='error'>✗ Error: " . $conn->error . "</p>";
}

// ============================================================
// SPECTRUM READINGS TABLE (with NRF24L01 and GPS)
// ============================================================
$readingsTable = "CREATE TABLE IF NOT EXISTS spectrum_readings (
    id INT PRIMARY KEY AUTO_INCREMENT,
    device_id VARCHAR(50) DEFAULT 'ESP32_01',
    user_id INT,
    reading_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    frequency_mhz DECIMAL(10,3) NOT NULL,
    signal_strength_dbm DECIMAL(6,2) NOT NULL,
    snr_db DECIMAL(6,2),
    bandwidth_khz DECIMAL(10,2),
    frequency_occupancy DECIMAL(5,2),
    signal_type VARCHAR(50),
    is_interference BOOLEAN DEFAULT FALSE,
    wifi_devices INT DEFAULT 0,
    ble_devices INT DEFAULT 0,
    nrf_devices_detected INT DEFAULT 0,
    interference_score INT DEFAULT 0,
    threat_level VARCHAR(20) DEFAULT 'LOW',
    threat_score INT DEFAULT 0,
    busiest_channel INT DEFAULT 0,
    strongest_ssid VARCHAR(100),
    strongest_mac VARCHAR(17),
    rf_density VARCHAR(20),
    estimated_distance DECIMAL(6,2),
    temperature FLOAT,
    humidity FLOAT,
    latitude DECIMAL(10,8),
    longitude DECIMAL(11,8),
    altitude_meters DECIMAL(8,2),
    speed_kmh DECIMAL(6,2),
    satellites INT DEFAULT 0,
    gps_fixed BOOLEAN DEFAULT FALSE,
    nrf_max_signal_dbm INT,
    nrf_max_channel_mhz INT,
    nrf_avg_noise_dbm INT,
    frequency_bands JSON,
    ml_prediction JSON,
    FOREIGN KEY (user_id) REFERENCES users(id),
    INDEX idx_reading_time (reading_time),
    INDEX idx_threat_level (threat_level),
    INDEX idx_device_id (device_id),
    INDEX idx_gps (latitude, longitude)
)";

if ($conn->query($readingsTable)) {
    echo "<p class='success'>✓ Spectrum readings table created</p>";
} else {
    echo "<p class='error'>✗ Error: " . $conn->error . "</p>";
}

// ============================================================
// ML TRAINING DATA TABLE
// ============================================================
$mlDataTable = "CREATE TABLE IF NOT EXISTS ml_training_data (
    id INT PRIMARY KEY AUTO_INCREMENT,
    features JSON NOT NULL,
    label VARCHAR(20),
    is_interference BOOLEAN,
    threat_level VARCHAR(20),
    source VARCHAR(50) DEFAULT 'auto',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    used_for_training BOOLEAN DEFAULT FALSE,
    INDEX idx_used (used_for_training)
)";

if ($conn->query($mlDataTable)) {
    echo "<p class='success'>✓ ML training data table created</p>";
} else {
    echo "<p class='error'>✗ Error: " . $conn->error . "</p>";
}

// ============================================================
// ML MODELS TABLE
// ============================================================
$mlModelsTable = "CREATE TABLE IF NOT EXISTS ml_models (
    id INT PRIMARY KEY AUTO_INCREMENT,
    model_name VARCHAR(100) NOT NULL,
    model_type VARCHAR(50),
    accuracy DECIMAL(5,4),
    trained_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    training_samples INT,
    file_path VARCHAR(255),
    is_active BOOLEAN DEFAULT FALSE,
    parameters JSON,
    INDEX idx_active (is_active)
)";

if ($conn->query($mlModelsTable)) {
    echo "<p class='success'>✓ ML models table created</p>";
} else {
    echo "<p class='error'>✗ Error: " . $conn->error . "</p>";
}

// ============================================================
// INTERFERENCE EVENTS TABLE
// ============================================================
$eventsTable = "CREATE TABLE IF NOT EXISTS interference_events (
    id INT PRIMARY KEY AUTO_INCREMENT,
    device_id VARCHAR(50) DEFAULT 'ESP32_01',
    start_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    end_time TIMESTAMP NULL,
    peak_signal_dbm DECIMAL(6,2),
    avg_signal_dbm DECIMAL(6,2),
    affected_frequencies TEXT,
    threat_level VARCHAR(20),
    threat_type VARCHAR(50),
    resolved BOOLEAN DEFAULT FALSE,
    resolved_by INT,
    resolution_notes TEXT,
    INDEX idx_start_time (start_time),
    INDEX idx_resolved (resolved)
)";

if ($conn->query($eventsTable)) {
    echo "<p class='success'>✓ Interference events table created</p>";
} else {
    echo "<p class='error'>✗ Error: " . $conn->error . "</p>";
}

// ============================================================
// MANUAL OBSERVATIONS TABLE
// ============================================================
$observationsTable = "CREATE TABLE IF NOT EXISTS manual_observations (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT,
    observation_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    location VARCHAR(200),
    noise_description TEXT,
    suspected_source VARCHAR(100),
    interference_severity INT DEFAULT 3,
    notes TEXT,
    FOREIGN KEY (user_id) REFERENCES users(id)
)";

if ($conn->query($observationsTable)) {
    echo "<p class='success'>✓ Manual observations table created</p>";
} else {
    echo "<p class='error'>✗ Error: " . $conn->error . "</p>";
}

// ============================================================
// INSERT DEFAULT USERS
// ============================================================
$defaultUsers = [
    ['admin', 'admin@spectrum.com', 'admin123', 'Administrator', 'admin'],
    ['operator', 'operator@spectrum.com', 'operator123', 'Spectrum Operator', 'operator'],
    ['viewer', 'viewer@spectrum.com', 'viewer123', 'Spectrum Viewer', 'viewer']
];

foreach ($defaultUsers as $user) {
    $username = $user[0];
    $email = $user[1];
    $plainPassword = $user[2];
    $fullName = $user[3];
    $role = $user[4];
    
    $passwordHash = password_hash($plainPassword, PASSWORD_DEFAULT);
    $apiKey = strtoupper($username) . "_" . bin2hex(random_bytes(16));
    
    $check = $conn->prepare("SELECT id FROM users WHERE username = ?");
    $check->bind_param("s", $username);
    $check->execute();
    $result = $check->get_result();
    
    if ($result->num_rows == 0) {
        $stmt = $conn->prepare("INSERT INTO users (username, email, password_hash, full_name, role, api_key) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssssss", $username, $email, $passwordHash, $fullName, $role, $apiKey);
        if ($stmt->execute()) {
            echo "<p class='success'>✓ User created: $username (password: $plainPassword)</p>";
        }
        $stmt->close();
    }
    $check->close();
}

// ============================================================
// GENERATE SYNTHETIC TRAINING DATA
// ============================================================
echo "<h2>📊 Generating Synthetic Training Data...</h2>";

$syntheticData = [];
for ($i = 0; $i < 500; $i++) {
    $isInterference = (rand(1, 100) <= 30) ? 1 : 0;
    
    if ($isInterference) {
        $signalStrength = rand(-80, -30);
        $wifiDevices = rand(15, 40);
        $bleDevices = rand(10, 35);
        $nrfDevices = rand(5, 25);
        $interferenceScore = rand(60, 150);
        $rfDensity = 'HIGH';
        $threatLevel = rand(1, 100) > 70 ? 'CRITICAL' : (rand(1, 100) > 50 ? 'HIGH' : 'MEDIUM');
    } else {
        $signalStrength = rand(-90, -50);
        $wifiDevices = rand(1, 15);
        $bleDevices = rand(0, 10);
        $nrfDevices = rand(0, 8);
        $interferenceScore = rand(10, 50);
        $rfDensity = rand(1, 100) > 70 ? 'MEDIUM' : 'LOW';
        $threatLevel = 'LOW';
    }
    
    $features = json_encode([
        'frequency_mhz' => 2400,
        'signal_strength_dbm' => $signalStrength,
        'snr_db' => rand(5, 35),
        'bandwidth_khz' => 20,
        'frequency_occupancy' => rand(10, 90),
        'wifi_devices' => $wifiDevices,
        'ble_devices' => $bleDevices,
        'nrf_devices' => $nrfDevices,
        'interference_score' => $interferenceScore,
        'rf_density' => $rfDensity
    ]);
    
    $stmt = $conn->prepare("INSERT INTO ml_training_data (features, is_interference, threat_level, source) VALUES (?, ?, ?, 'synthetic')");
    $stmt->bind_param("sis", $features, $isInterference, $threatLevel);
    $stmt->execute();
    $stmt->close();
}

echo "<p class='success'>✓ Generated 500 synthetic training samples</p>";

$conn->close();

echo "<h2>✅ Setup Complete!</h2>";
echo "<h3>Login Credentials:</h3>";
echo "<ul>";
echo "<li><strong>Admin:</strong> username: admin | password: admin123</li>";
echo "<li><strong>Operator:</strong> username: operator | password: operator123</li>";
echo "<li><strong>Viewer:</strong> username: viewer | password: viewer123</li>";
echo "</ul>";
echo "<p><a href='login.php' style='color: #00ff9d;'>→ Go to Login Page</a></p>";
echo "</body></html>";
?>