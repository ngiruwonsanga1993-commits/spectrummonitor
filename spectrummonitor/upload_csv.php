<?php
header('Content-Type: application/json');

$uploadDir = 'uploads/';
if (!file_exists($uploadDir)) {
    mkdir($uploadDir, 0777, true);
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['csv_file'])) {
    $file = $_FILES['csv_file'];
    
    // Check file extension
    $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
    if (strtolower($ext) != 'csv') {
        echo json_encode(['status' => 'error', 'message' => 'Only CSV files are allowed']);
        exit;
    }
    
    // Generate unique filename
    $filename = 'training_data_' . date('Ymd_His') . '.csv';
    $filepath = $uploadDir . $filename;
    
    if (move_uploaded_file($file['tmp_name'], $filepath)) {
        // Read CSV and get preview
        $csvData = array_map('str_getcsv', file($filepath));
        $headers = array_shift($csvData);
        
        // Get first 5 rows for preview
        $preview = [];
        for ($i = 0; $i < min(5, count($csvData)); $i++) {
            $row = [];
            foreach ($headers as $idx => $header) {
                $row[$header] = $csvData[$i][$idx] ?? '';
            }
            $preview[] = $row;
        }
        
        echo json_encode([
            'status' => 'success',
            'filename' => $filename,
            'filepath' => $filepath,
            'rows' => count($csvData),
            'columns' => count($headers),
            'headers' => $headers,
            'preview' => $preview
        ]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Failed to upload file']);
    }
} else {
    echo json_encode(['status' => 'error', 'message' => 'No file uploaded']);
}
?>