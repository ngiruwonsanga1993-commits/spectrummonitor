<?php
session_start();

// Check if user is logged in
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: login.php');
    exit;
}

// Check role (only admin and operator can train)
$role = $_SESSION['role'] ?? 'viewer';
if ($role !== 'admin' && $role !== 'operator') {
    header('Location: dashboard.php');
    exit;
}

$username = $_SESSION['username'] ?? 'User';
$full_name = $_SESSION['full_name'] ?? $username;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ML Training Studio - Spectrum Monitor</title>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', 'Courier New', monospace;
            background: linear-gradient(135deg, #0a0e27 0%, #1a1f3a 100%);
            color: #00ff9d;
            min-height: 100vh;
            padding: 20px;
        }

        .container {
            max-width: 1400px;
            margin: 0 auto;
        }

        /* Header */
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding: 15px 25px;
            background: rgba(0, 255, 157, 0.08);
            border-radius: 15px;
            border: 1px solid rgba(0, 255, 157, 0.3);
            flex-wrap: wrap;
            gap: 15px;
        }

        .logo h1 {
            color: #00ff9d;
            text-shadow: 0 0 10px rgba(0, 255, 157, 0.5);
            font-size: 1.5rem;
        }

        .user-info {
            display: flex;
            gap: 15px;
            align-items: center;
        }

        .role-badge {
            padding: 5px 12px;
            border-radius: 20px;
            background: rgba(0, 255, 157, 0.2);
            font-size: 0.8rem;
            border: 1px solid rgba(0, 255, 157, 0.3);
        }

        .nav a {
            color: #00ff9d;
            text-decoration: none;
            padding: 8px 15px;
            border-radius: 10px;
            background: rgba(0, 255, 157, 0.1);
            transition: all 0.3s;
            margin-left: 10px;
        }

        .nav a:hover {
            background: rgba(0, 255, 157, 0.3);
        }

        /* Grid */
        .grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(400px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }

        /* Cards */
        .card {
            background: rgba(10, 14, 39, 0.8);
            border-radius: 20px;
            padding: 20px;
            border: 1px solid rgba(0, 255, 157, 0.3);
            transition: all 0.3s;
        }

        .card:hover {
            border-color: #00ff9d;
            box-shadow: 0 5px 20px rgba(0, 255, 157, 0.1);
        }

        .card-title {
            font-size: 1.2rem;
            margin-bottom: 15px;
            padding-left: 12px;
            border-left: 3px solid #00ff9d;
        }

        /* Form Elements */
        .upload-area {
            border: 2px dashed rgba(0, 255, 157, 0.5);
            border-radius: 15px;
            padding: 30px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s;
            margin-bottom: 20px;
        }

        .upload-area:hover {
            border-color: #00ff9d;
            background: rgba(0, 255, 157, 0.05);
        }

        .upload-area.dragover {
            border-color: #00ff9d;
            background: rgba(0, 255, 157, 0.1);
        }

        input[type="file"] {
            display: none;
        }

        button, .btn {
            background: linear-gradient(135deg, #00ff9d, #00cc7d);
            color: #0a0e27;
            border: none;
            padding: 10px 20px;
            border-radius: 10px;
            cursor: pointer;
            font-weight: bold;
            margin: 5px;
            transition: all 0.2s;
        }

        button:hover, .btn:hover {
            transform: scale(0.98);
            opacity: 0.9;
        }

        button:disabled, .btn-disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        /* Progress Bar */
        .progress-container {
            margin: 20px 0;
            display: none;
        }

        .progress-bar {
            width: 100%;
            height: 30px;
            background: rgba(0, 255, 157, 0.2);
            border-radius: 15px;
            overflow: hidden;
        }

        .progress-fill {
            height: 100%;
            background: linear-gradient(90deg, #00ff9d, #00cc7d);
            transition: width 0.5s;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #0a0e27;
            font-weight: bold;
            font-size: 0.8rem;
            width: 0%;
        }

        /* Metrics */
        .metric {
            padding: 10px;
            margin: 10px 0;
            background: rgba(0, 255, 157, 0.05);
            border-radius: 10px;
        }

        .metric-value {
            font-size: 1.8rem;
            font-weight: bold;
        }

        .metric-label {
            font-size: 0.8rem;
            color: #888;
        }

        /* Tables */
        .table-container {
            overflow-x: auto;
            max-height: 300px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.8rem;
        }

        th, td {
            padding: 10px;
            text-align: left;
            border-bottom: 1px solid rgba(0, 255, 157, 0.15);
        }

        th {
            background: rgba(0, 255, 157, 0.1);
            position: sticky;
            top: 0;
        }

        /* Alert */
        .alert {
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            display: none;
        }

        .alert-success {
            background: rgba(0, 255, 157, 0.2);
            border: 1px solid #00ff9d;
            color: #00ff9d;
        }

        .alert-error {
            background: rgba(255, 68, 68, 0.2);
            border: 1px solid #ff4444;
            color: #ff4444;
        }

        .alert-info {
            background: rgba(33, 150, 243, 0.2);
            border: 1px solid #2196f3;
            color: #2196f3;
        }

        /* Loading */
        .loading {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.8);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 1000;
            visibility: hidden;
        }

        .spinner {
            width: 50px;
            height: 50px;
            border: 3px solid rgba(0, 255, 157, 0.3);
            border-top-color: #00ff9d;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        /* Sample CSV Download */
        .sample-csv {
            margin-top: 15px;
            padding: 10px;
            background: rgba(0, 255, 157, 0.05);
            border-radius: 10px;
            font-size: 0.7rem;
        }

        .sample-csv a {
            color: #00ff9d;
        }
    </style>
</head>
<body>
<div class="container">
    <!-- Header -->
    <div class="header">
        <div class="logo">
            <h1>🤖 ML TRAINING STUDIO</h1>
            <p>Train Random Forest Model on Spectrum Data</p>
        </div>
        <div class="user-info">
            <span>👋 <?php echo htmlspecialchars($full_name); ?></span>
            <span class="role-badge"><?php echo strtoupper(htmlspecialchars($role)); ?></span>
            <div class="nav">
                <a href="dashboard.php">📊 Dashboard</a>
                <a href="ml_training.php">🤖 ML Studio</a>
                <a href="logout.php">🚪 Logout</a>
            </div>
        </div>
    </div>

    <!-- Alert Messages -->
    <div id="alertSuccess" class="alert alert-success"></div>
    <div id="alertError" class="alert alert-error"></div>
    <div id="alertInfo" class="alert alert-info"></div>

    <div class="grid">
        <!-- CSV Upload Card -->
        <div class="card">
            <div class="card-title">📁 1. LOAD TRAINING DATA</div>
            
            <div class="upload-area" id="uploadArea" onclick="document.getElementById('csvFile').click()">
                <div style="font-size: 3rem;">📂</div>
                <div>Click or Drag & Drop CSV file here</div>
                <div style="font-size: 0.7rem; color: #888; margin-top: 10px;">Supported format: CSV with training data</div>
            </div>
            
            <input type="file" id="csvFile" accept=".csv">
            
            <div class="sample-csv">
                <strong>📄 Sample CSV Format:</strong><br>
                frequency_mhz,signal_strength_dbm,snr_db,bandwidth_khz,frequency_occupancy,wifi_devices,ble_devices,nrf_devices,interference_score,rf_density,is_interference,threat_level<br>
                2400,-55,20,20,50,15,8,5,65,MEDIUM,0,LOW<br>
                2400,-30,5,20,85,25,15,12,120,HIGH,1,HIGH
                <br><br>
                <a href="#" onclick="downloadSampleCSV()">📥 Download Sample CSV</a>
            </div>
            
            <div class="progress-container" id="uploadProgress">
                <div class="progress-bar">
                    <div class="progress-fill" id="uploadFill">0%</div>
                </div>
            </div>
            
            <div id="fileInfo" style="margin-top: 15px; display: none;">
                <div>📄 File: <strong id="fileName"></strong></div>
                <div>📊 Rows: <strong id="rowCount">0</strong></div>
                <div>📋 Columns: <strong id="colCount">0</strong></div>
            </div>
        </div>

        <!-- Training Configuration Card -->
        <div class="card">
            <div class="card-title">⚙️ 2. TRAINING CONFIGURATION</div>
            
            <div class="metric">
                <div class="metric-label">Model Type</div>
                <select id="modelType" style="width: 100%; padding: 8px; background: rgba(0,0,0,0.5); color: #00ff9d; border: 1px solid #00ff9d; border-radius: 8px;">
                    <option value="random_forest">Random Forest (Recommended)</option>
                    <option value="gradient_boosting">Gradient Boosting</option>
                    <option value="xgboost">XGBoost</option>
                </select>
            </div>
            
            <div class="metric">
                <div class="metric-label">Test Split Ratio</div>
                <input type="range" id="testSplit" min="0.1" max="0.4" step="0.05" value="0.2">
                <span id="testSplitValue">20%</span> for testing
            </div>
            
            <div class="metric">
                <div class="metric-label">Number of Estimators (Trees)</div>
                <input type="range" id="nEstimators" min="50" max="300" step="50" value="100">
                <span id="nEstimatorsValue">100</span>
            </div>
            
            <div class="metric">
                <div class="metric-label">Max Depth</div>
                <input type="range" id="maxDepth" min="5" max="30" step="5" value="15">
                <span id="maxDepthValue">15</span>
            </div>
            
            <button id="trainBtn" onclick="trainModel()" style="width: 100%; margin-top: 10px;">🚀 START TRAINING</button>
        </div>
    </div>

    <div class="grid">
        <!-- Training Results -->
        <div class="card">
            <div class="card-title">📊 3. TRAINING RESULTS</div>
            <div id="trainingResults">
                <div style="text-align: center; padding: 40px; color: #888;">
                    No model trained yet.<br>
                    Load a CSV file and click "Start Training"
                </div>
            </div>
        </div>

        <!-- Model Performance -->
        <div class="card">
            <div class="card-title">📈 MODEL PERFORMANCE</div>
            <div id="modelPerformance">
                <div style="text-align: center; padding: 40px; color: #888;">
                    Training results will appear here
                </div>
            </div>
        </div>
    </div>

    <!-- Feature Importance Chart -->
    <div class="card">
        <div class="card-title">🎯 FEATURE IMPORTANCE</div>
        <canvas id="featureChart" height="200"></canvas>
    </div>

    <!-- Recent Models -->
    <div class="card" style="margin-top: 20px;">
        <div class="card-title">📚 RECENTLY TRAINED MODELS</div>
        <div class="table-container">
            <table id="modelsTable">
                <thead>
                    <tr><th>Model Name</th><th>Accuracy</th><th>Samples</th><th>Trained At</th><th>Status</th><th>Action</th></tr>
                </thead>
                <tbody id="modelsTableBody">
                    <tr><td colspan="6" style="text-align: center;">Loading...</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Loading Overlay -->
<div id="loading" class="loading">
    <div class="spinner"></div>
</div>

<script>
    let uploadedData = null;
    let featureChart = null;

    function showLoading(show) {
        document.getElementById('loading').style.visibility = show ? 'visible' : 'hidden';
    }

    function showAlert(message, type) {
        const alertId = type === 'success' ? 'alertSuccess' : (type === 'error' ? 'alertError' : 'alertInfo');
        const alertDiv = document.getElementById(alertId);
        alertDiv.innerHTML = message;
        alertDiv.style.display = 'block';
        setTimeout(() => {
            alertDiv.style.display = 'none';
        }, 5000);
    }

    // Update range slider values
    document.getElementById('testSplit').addEventListener('input', function() {
        document.getElementById('testSplitValue').innerHTML = (this.value * 100) + '%';
    });
    document.getElementById('nEstimators').addEventListener('input', function() {
        document.getElementById('nEstimatorsValue').innerHTML = this.value;
    });
    document.getElementById('maxDepth').addEventListener('input', function() {
        document.getElementById('maxDepthValue').innerHTML = this.value;
    });

    // CSV Upload Handling
    const uploadArea = document.getElementById('uploadArea');
    const fileInput = document.getElementById('csvFile');

    uploadArea.addEventListener('dragover', (e) => {
        e.preventDefault();
        uploadArea.classList.add('dragover');
    });

    uploadArea.addEventListener('dragleave', () => {
        uploadArea.classList.remove('dragover');
    });

    uploadArea.addEventListener('drop', (e) => {
        e.preventDefault();
        uploadArea.classList.remove('dragover');
        const file = e.dataTransfer.files[0];
        if (file && file.name.endsWith('.csv')) {
            processCSV(file);
        } else {
            showAlert('Please upload a CSV file', 'error');
        }
    });

    fileInput.addEventListener('change', (e) => {
        const file = e.target.files[0];
        if (file) {
            processCSV(file);
        }
    });

    function processCSV(file) {
        showLoading(true);
        const formData = new FormData();
        formData.append('csv_file', file);
        
        fetch('upload_csv.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            showLoading(false);
            if (data.status === 'success') {
                uploadedData = data;
                document.getElementById('fileInfo').style.display = 'block';
                document.getElementById('fileName').innerHTML = file.name;
                document.getElementById('rowCount').innerHTML = data.rows;
                document.getElementById('colCount').innerHTML = data.columns;
                showAlert(`Successfully loaded ${data.rows} rows of training data`, 'success');
                
                // Display preview
                displayDataPreview(data.preview);
            } else {
                showAlert(data.message || 'Error loading CSV', 'error');
            }
        })
        .catch(error => {
            showLoading(false);
            showAlert('Error uploading file: ' + error.message, 'error');
        });
    }

    function displayDataPreview(preview) {
        const resultsDiv = document.getElementById('trainingResults');
        if (preview && preview.length > 0) {
            let html = '<div class="metric"><strong>Data Preview (first 5 rows):</strong></div>';
            html += '<div class="table-container" style="max-height: 200px;">';
            html += '<table><thead><tr>';
            Object.keys(preview[0]).forEach(key => {
                html += `<th>${key}</th>`;
            });
            html += '</tr></thead><tbody>';
            preview.forEach(row => {
                html += '<tr>';
                Object.values(row).forEach(val => {
                    html += `<td>${val}</td>`;
                });
                html += '</tr>';
            });
            html += '</tbody></table></div>';
            resultsDiv.innerHTML = html;
        }
    }

    async function trainModel() {
        if (!uploadedData) {
            showAlert('Please load a CSV file first', 'error');
            return;
        }

        showLoading(true);
        document.getElementById('trainBtn').disabled = true;
        document.getElementById('trainBtn').innerHTML = '⏳ TRAINING IN PROGRESS...';

        const config = {
            model_type: document.getElementById('modelType').value,
            test_split: parseFloat(document.getElementById('testSplit').value),
            n_estimators: parseInt(document.getElementById('nEstimators').value),
            max_depth: parseInt(document.getElementById('maxDepth').value)
        };

        try {
            const response = await fetch('train_model.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    filename: uploadedData.filename,
                    config: config
                })
            });

            const result = await response.json();
            showLoading(false);
            document.getElementById('trainBtn').disabled = false;
            document.getElementById('trainBtn').innerHTML = '🚀 START TRAINING';

            if (result.status === 'success') {
                displayTrainingResults(result);
                displayModelPerformance(result);
                displayFeatureImportance(result.feature_importance);
                showAlert(`Training complete! Accuracy: ${(result.accuracy * 100).toFixed(2)}%`, 'success');
                loadRecentModels();
            } else {
                showAlert(result.message || 'Training failed', 'error');
            }
        } catch (error) {
            showLoading(false);
            document.getElementById('trainBtn').disabled = false;
            document.getElementById('trainBtn').innerHTML = '🚀 START TRAINING';
            showAlert('Training error: ' + error.message, 'error');
        }
    }

    function displayTrainingResults(result) {
        const resultsDiv = document.getElementById('trainingResults');
        resultsDiv.innerHTML = `
            <div class="metric">
                <div class="metric-value" style="color: #00ff9d;">${(result.accuracy * 100).toFixed(2)}%</div>
                <div class="metric-label">Accuracy</div>
                <div class="progress-bar" style="margin-top: 5px;">
                    <div class="progress-fill" style="width: ${result.accuracy * 100}%"></div>
                </div>
            </div>
            <div class="metric">
                <div class="metric-value">${result.precision ? (result.precision * 100).toFixed(2) : '--'}%</div>
                <div class="metric-label">Precision</div>
            </div>
            <div class="metric">
                <div class="metric-value">${result.recall ? (result.recall * 100).toFixed(2) : '--'}%</div>
                <div class="metric-label">Recall</div>
            </div>
            <div class="metric">
                <div class="metric-value">${result.f1_score ? (result.f1_score * 100).toFixed(2) : '--'}%</div>
                <div class="metric-label">F1 Score</div>
            </div>
            <div class="metric">
                <div>Training Samples: <strong>${result.training_samples}</strong></div>
                <div>Test Samples: <strong>${result.test_samples}</strong></div>
                <div>Model Saved: <strong>${result.model_path}</strong></div>
            </div>
        `;
    }

    function displayModelPerformance(result) {
        const perfDiv = document.getElementById('modelPerformance');
        perfDiv.innerHTML = `
            <div class="metric">
                <div class="metric-label">Confusion Matrix</div>
                <div style="font-family: monospace; font-size: 0.8rem;">
                    <table style="width: 100%;">
                        <tr><th></th><th>Predicted Normal</th><th>Predicted Interference</th></tr>
                        <tr><th>Actual Normal</th><td style="text-align: center;">${result.confusion_matrix?.tn || '--'}</td><td style="text-align: center;">${result.confusion_matrix?.fp || '--'}</td></tr>
                        <tr><th>Actual Interference</th><td style="text-align: center;">${result.confusion_matrix?.fn || '--'}</td><td style="text-align: center;">${result.confusion_matrix?.tp || '--'}</td></tr>
                    </table>
                </div>
            </div>
            <div class="metric">
                <div class="metric-label">Classification Report</div>
                <pre style="background: rgba(0,0,0,0.3); padding: 10px; border-radius: 8px; font-size: 0.7rem; overflow-x: auto;">${result.classification_report || 'N/A'}</pre>
            </div>
        `;
    }

    function displayFeatureImportance(featureImportance) {
        if (!featureImportance) return;
        
        const features = Object.keys(featureImportance);
        const importance = Object.values(featureImportance);
        
        if (featureChart) featureChart.destroy();
        const ctx = document.getElementById('featureChart').getContext('2d');
        featureChart = new Chart(ctx, {
            type: 'bar',
            data: {
                labels: features,
                datasets: [{
                    label: 'Feature Importance',
                    data: importance,
                    backgroundColor: '#00ff9d',
                    borderRadius: 8
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: true,
                indexAxis: 'y',
                plugins: {
                    legend: { labels: { color: '#00ff9d' } }
                },
                scales: {
                    x: { 
                        grid: { color: 'rgba(0, 255, 157, 0.1)' },
                        title: { display: true, text: 'Importance Score', color: '#00ff9d' }
                    },
                    y: { grid: { color: 'rgba(0, 255, 157, 0.1)' } }
                }
            }
        });
    }

    async function loadRecentModels() {
        try {
            const response = await fetch('get_models.php');
            const result = await response.json();
            
            if (result.status === 'success') {
                const tbody = document.getElementById('modelsTableBody');
                if (result.models.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="6" style="text-align: center;">No models trained yet</td></tr>';
                    return;
                }
                
                let html = '';
                result.models.forEach(model => {
                    const isActive = model.is_active ? '✅ Active' : 'Inactive';
                    html += `<tr>
                        <td>${model.model_name}</td>
                        <td>${(model.accuracy * 100).toFixed(2)}%</td>
                        <td>${model.training_samples}</td>
                        <td>${new Date(model.trained_at).toLocaleString()}</td>
                        <td>${isActive}</td>
                        <td><button class="btn" onclick="activateModel(${model.id})" style="padding: 4px 12px; font-size: 0.7rem;">Activate</button></td>
                    </tr>`;
                });
                tbody.innerHTML = html;
            }
        } catch(e) {
            console.error('Error loading models:', e);
        }
    }

    async function activateModel(modelId) {
        showLoading(true);
        try {
            const response = await fetch('activate_model.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ model_id: modelId })
            });
            const result = await response.json();
            showLoading(false);
            if (result.status === 'success') {
                showAlert('Model activated successfully', 'success');
                loadRecentModels();
            } else {
                showAlert(result.message, 'error');
            }
        } catch(e) {
            showLoading(false);
            showAlert('Error activating model', 'error');
        }
    }

    function downloadSampleCSV() {
        const sampleData = `frequency_mhz,signal_strength_dbm,snr_db,bandwidth_khz,frequency_occupancy,wifi_devices,ble_devices,nrf_devices,interference_score,rf_density,is_interference,threat_level
2400,-55,20,20,50,15,8,5,65,MEDIUM,0,LOW
2400,-45,18,20,60,20,12,8,85,MEDIUM,0,MEDIUM
2400,-30,5,20,85,25,15,12,120,HIGH,1,HIGH
2400,-35,8,20,80,28,18,15,135,HIGH,1,HIGH
2400,-25,3,20,90,30,20,18,150,CRITICAL,1,CRITICAL
2400,-60,22,20,40,10,5,2,45,LOW,0,LOW
2400,-50,15,20,55,18,10,6,75,MEDIUM,0,MEDIUM
2400,-40,10,20,75,22,14,10,110,HIGH,1,HIGH
2400,-20,2,20,95,35,25,20,165,CRITICAL,1,CRITICAL
2400,-65,25,20,35,8,3,1,35,LOW,0,LOW`;
        
        const blob = new Blob([sampleData], { type: 'text/csv' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = 'sample_training_data.csv';
        a.click();
        URL.revokeObjectURL(url);
    }

    // Load recent models on page load
    loadRecentModels();
</script>
</body>
</html>