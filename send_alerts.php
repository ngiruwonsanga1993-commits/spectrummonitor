<?php
// send_alerts.php – Run via cron every minute

$host = getenv('MYSQL_HOST') ?: 'localhost';
$user = getenv('MYSQL_USER') ?: 'root';
$pass = getenv('MYSQL_PASSWORD') ?: '';
$db   = getenv('MYSQL_DATABASE') ?: 'SpectrumMonitorDB';

$conn = new mysqli($host, $user, $pass, $db);
if ($conn->connect_error) {
    error_log("send_alerts.php DB connection failed: " . $conn->connect_error);
    exit;
}

$to = 'ngiruwonsanga1993@gmail.com';
$from = 'spectrum@yourdomain.com'; // Can be same as $to

$sql = "SELECT id, device_id, reading_time, threat_level, signal_strength_dbm,
               wifi_devices, ble_devices, nrf_devices_detected, rf_occupancy_percent,
               latitude, longitude
        FROM spectrum_readings
        WHERE threat_level IN ('HIGH','CRITICAL') AND alert_sent = 0
        ORDER BY reading_time ASC";

$result = $conn->query($sql);
if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $subject = "SPECTRUM ALERT: " . $row['threat_level'] . " interference detected";
        $message = "Time: " . $row['reading_time'] . "\n";
        $message .= "Device: " . $row['device_id'] . "\n";
        $message .= "Threat Level: " . $row['threat_level'] . "\n";
        $message .= "Signal Strength: " . $row['signal_strength_dbm'] . " dBm\n";
        $message .= "WiFi devices: " . $row['wifi_devices'] . ", BLE: " . $row['ble_devices'] . ", Active NRF channels: " . $row['nrf_devices_detected'] . "\n";
        $message .= "RF Occupancy: " . $row['rf_occupancy_percent'] . "%\n";
        if ($row['latitude'] && $row['longitude'] && $row['latitude'] != 0 && $row['longitude'] != 0) {
            $message .= "GPS: " . $row['latitude'] . ", " . $row['longitude'] . "\n";
            $message .= "Map: https://www.google.com/maps?q=" . $row['latitude'] . "," . $row['longitude'] . "\n";
        }
        $headers = "From: " . $from . "\r\n";
        
        if (mail($to, $subject, $message, $headers)) {
            $update = $conn->prepare("UPDATE spectrum_readings SET alert_sent = 1 WHERE id = ?");
            $update->bind_param("i", $row['id']);
            $update->execute();
            $update->close();
            error_log("Alert sent for reading ID " . $row['id']);
        } else {
            error_log("Failed to send alert for reading ID " . $row['id']);
        }
    }
}
$conn->close();
?>