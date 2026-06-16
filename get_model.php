<?php
header('Content-Type: application/json');

// ========== READ CREDENTIALS FROM ENVIRONMENT ==========
$host = getenv('MYSQL_HOST') ?: 'localhost';
$user = getenv('MYSQL_USER') ?: 'root';
$pass = getenv('MYSQL_PASSWORD') ?: '';
$db   = getenv('MYSQL_DATABASE') ?: 'SpectrumMonitorDB';

$conn = new mysqli($host, $user, $pass, $db);
if ($conn->connect_error) {
    echo json_encode(['status' => 'error', 'message' => 'Database connection failed: ' . $conn->connect_error]);
    exit;
}

$sql = "SELECT * FROM ml_models ORDER BY trained_at DESC LIMIT 20";
$result = $conn->query($sql);
$models = [];
while ($row = $result->fetch_assoc()) {
    $models[] = $row;
}

echo json_encode(['status' => 'success', 'models' => $models]);
$conn->close();
?>