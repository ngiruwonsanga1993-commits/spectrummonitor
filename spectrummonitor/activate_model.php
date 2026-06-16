<?php
header('Content-Type: application/json');

$input = json_decode(file_get_contents('php://input'), true);
$modelId = $input['model_id'] ?? 0;

if (!$modelId) {
    echo json_encode(['status' => 'error', 'message' => 'No model ID provided']);
    exit;
}

$host = 'localhost';
$user = 'root';
$pass = '';
$db = 'SpectrumMonitorDB';

$conn = new mysqli($host, $user, $pass, $db);
if ($conn->connect_error) {
    echo json_encode(['status' => 'error', 'message' => 'Database connection failed']);
    exit;
}

// Deactivate all models
$conn->query("UPDATE ml_models SET is_active = 0");

// Activate selected model
$stmt = $conn->prepare("UPDATE ml_models SET is_active = 1 WHERE id = ?");
$stmt->bind_param("i", $modelId);

if ($stmt->execute()) {
    echo json_encode(['status' => 'success', 'message' => 'Model activated']);
} else {
    echo json_encode(['status' => 'error', 'message' => 'Failed to activate model']);
}

$stmt->close();
$conn->close();
?>