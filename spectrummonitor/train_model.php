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

// Call Python ML server to train
$ch = curl_init('http://localhost:5002/train_from_csv');
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
    'filepath' => $filepath,
    'config' => $config
]));
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 120);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($httpCode == 200) {
    echo $response;
} else {
    echo json_encode([
        'status' => 'error', 
        'message' => 'ML server training failed. Make sure ML server is running on port 5002'
    ]);
}
?>