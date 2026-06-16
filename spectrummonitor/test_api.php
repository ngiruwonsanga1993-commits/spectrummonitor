<?php
// Test script to verify API is working
// Place this in your spectrum folder and access via browser

$server_url = "http://10.117.173.152/spectrum/api_spectrum.php";

// Test data matching your ESP32 format
$test_data = array(
    "device" => "ESP32_TEST",
    "wifi" => 15,
    "ble" => 8,
    "rssi" => -55,
    "temp" => 24.5,
    "hum" => 45.0,
    "threat" => 35,
    "lat" => -1.2864,
    "lng" => 36.8172
);

$ch = curl_init($server_url . "?action=post");
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($test_data));
curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type: application/json'));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

$response = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "<h2>API Test Results</h2>";
echo "<h3>Request Data:</h3>";
echo "<pre>" . json_encode($test_data, JSON_PRETTY_PRINT) . "</pre>";
echo "<h3>Response HTTP Code: " . $http_code . "</h3>";
echo "<h3>Response Body:</h3>";
echo "<pre>" . $response . "</pre>";

// Check database
$conn = new mysqli("localhost", "root", "", "SpectrumMonitorDB");
if (!$conn->connect_error) {
    $result = $conn->query("SELECT COUNT(*) as count FROM spectrum_readings");
    $row = $result->fetch_assoc();
    echo "<h3>Total records in database: " . $row['count'] . "</h3>";
    
    $result = $conn->query("SELECT * FROM spectrum_readings ORDER BY id DESC LIMIT 5");
    echo "<h3>Last 5 records:</h3>";
    echo "<table border='1' cellpadding='5'>";
    echo "<tr><th>ID</th><th>Device</th><th>Time</th><th>WiFi</th><th>BLE</th><th>RSSI</th><th>Threat</th></tr>";
    while ($row = $result->fetch_assoc()) {
        echo "<tr>";
        echo "<td>" . $row['id'] . "</td>";
        echo "<td>" . $row['device_id'] . "</td>";
        echo "<td>" . $row['reading_time'] . "</td>";
        echo "<td>" . $row['wifi_devices'] . "</td>";
        echo "<td>" . $row['ble_devices'] . "</td>";
        echo "<td>" . $row['signal_strength_dbm'] . "</td>";
        echo "<td>" . $row['threat_level'] . "</td>";
        echo "</tr>";
    }
    echo "</table>";
    $conn->close();
}
?>