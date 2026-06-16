<?php
header('Content-Type: application/json');

$host = 'localhost';
$user = 'root';
$pass = '';
$db = 'SpectrumMonitorDB';

$conn = new mysqli($host, $user, $pass, $db);
if ($conn->connect_error) {
    echo json_encode(['status' => 'error', 'message' => 'Database connection failed']);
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