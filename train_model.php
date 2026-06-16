<?php
header('Content-Type: application/json');

$input = json_decode(file_get_contents('php://input'), true);
$filename = $input['filename'] ?? null;
$config = $input['config'] ?? [];

if (!$filename) {
    echo json_encode(['status' => 'error', 'message' => 'No filename provided']);
    exit;
}

$filepath = 'uploads/' . $filename;
if (!file_exists($filepath)) {
    echo json_encode(['status' => 'error', 'message' => 'Training file not found']);
    exit;
}

// ========== READ CREDENTIALS FROM ENVIRONMENT ==========
$host = getenv('MYSQL_HOST') ?: 'localhost';
$user = getenv('MYSQL_USER') ?: 'root';
$pass = getenv('MYSQL_PASSWORD') ?: '';
$db   = getenv('MYSQL_DATABASE') ?: 'SpectrumMonitorDB';

$conn = new mysqli($host, $user, $pass, $db);
if ($conn->connect_error) {
    echo json_encode(['status' => 'error', 'message' => 'DB connection failed: ' . $conn->connect_error]);
    exit;
}

// Read the CSV file and encode as base64
$csvContent = base64_encode(file_get_contents($filepath));

// Get ML server URL from environment or use default
$ml_server_url = getenv('ML_SERVER_URL') ?: 'https://ngiruwonsanga.pythonanywhere.com/train_from_csv';

$ch = curl_init($ml_server_url);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
    'csv_content' => $csvContent,
    'filename' => $filename,
    'config' => $config
]));
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 300);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($httpCode == 200) {
    $result = json_decode($response, true);
    if ($result && isset($result['status']) && $result['status'] === 'success') {
        // Insert model metadata into DB
        // Deactivate all existing models
        $conn->query("UPDATE ml_models SET is_active = 0");
        
        // Insert new model record
        $stmt = $conn->prepare("INSERT INTO ml_models (model_name, model_type, accuracy, training_samples, file_path, is_active) VALUES (?, ?, ?, ?, ?, 1)");
        $modelName = $result['model_name'] ?? 'spectrum_model_' . date('Ymd_His');
        $modelType = $config['model_type'] ?? 'random_forest';
        $accuracy = $result['accuracy'] ?? 0;
        $samples = $result['training_samples'] ?? 0;
        $filePath = $result['model_path'] ?? '';
        $stmt->bind_param("ssdss", $modelName, $modelType, $accuracy, $samples, $filePath);
        $stmt->execute();
        $stmt->close();
        
        echo json_encode($result);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Training failed: ' . ($result['message'] ?? 'Unknown error')]);
    }
} else {
    echo json_encode([
        'status' => 'error',
        'message' => 'ML server training failed. HTTP code: ' . $httpCode
    ]);
}
$conn->close();
?>