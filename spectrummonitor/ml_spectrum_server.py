# ============================================================
# SPECTRUM MONITOR - MACHINE LEARNING SERVER
# Complete ML Server with CSV Upload, Training, and Prediction
# ============================================================

from flask import Flask, request, jsonify
from flask_cors import CORS
import pandas as pd
import numpy as np
from sklearn.ensemble import RandomForestClassifier, GradientBoostingClassifier
from sklearn.preprocessing import StandardScaler, LabelEncoder
from sklearn.model_selection import train_test_split, cross_val_score
from sklearn.metrics import accuracy_score, precision_score, recall_score, f1_score, confusion_matrix, classification_report
from sklearn.neural_network import MLPClassifier
from sklearn.svm import SVC
import joblib
import os
import json
from datetime import datetime
import warnings
import traceback

warnings.filterwarnings('ignore')

# Try to import XGBoost if available
try:
    from xgboost import XGBClassifier
    XGB_AVAILABLE = True
except ImportError:
    XGB_AVAILABLE = False
    print("XGBoost not installed. Install with: pip install xgboost")

# Try to import MySQL connector for database storage
try:
    import pymysql
    DB_AVAILABLE = True
except ImportError:
    DB_AVAILABLE = False
    print("PyMySQL not installed. Install with: pip install pymysql")

# ============================================================
# CONFIGURATION
# ============================================================

app = Flask(__name__)
CORS(app)

MODEL_DIR = 'spectrum_models'
os.makedirs(MODEL_DIR, exist_ok=True)

UPLOAD_DIR = 'uploads'
os.makedirs(UPLOAD_DIR, exist_ok=True)

# Database configuration
DB_CONFIG = {
    'host': 'localhost',
    'user': 'root',
    'password': '',
    'database': 'SpectrumMonitorDB',
    'charset': 'utf8mb4'
}

# Global models
interference_detector = None
scaler = None
label_encoder = None
current_model_info = {
    'model_name': None,
    'accuracy': 0,
    'trained_at': None,
    'features': []
}

# Feature names expected by the model
FEATURE_NAMES = [
    'frequency_mhz',
    'signal_strength_dbm', 
    'snr_db',
    'bandwidth_khz',
    'frequency_occupancy',
    'wifi_devices',
    'ble_devices',
    'nrf_devices',
    'interference_score',
    'rf_density_score'
]

# ============================================================
# HELPER FUNCTIONS
# ============================================================

def log_message(message):
    """Log message with timestamp"""
    timestamp = datetime.now().strftime("%Y-%m-%d %H:%M:%S")
    print(f"[{timestamp}] {message}")

def rf_density_to_score(density):
    """Convert RF density string to numeric score"""
    mapping = {'LOW': 0, 'MEDIUM': 1, 'HIGH': 2, 'CRITICAL': 3}
    return mapping.get(str(density).upper(), 0)

def save_model_to_database(model_name, model_type, accuracy, training_samples, file_path, parameters):
    """Save model information to MySQL database"""
    if not DB_AVAILABLE:
        log_message("Database not available, skipping save to DB")
        return False
    
    try:
        conn = pymysql.connect(**DB_CONFIG)
        cursor = conn.cursor()
        
        # Deactivate all existing models
        cursor.execute("UPDATE ml_models SET is_active = 0")
        
        # Insert new model
        sql = """INSERT INTO ml_models (model_name, model_type, accuracy, training_samples, file_path, parameters, is_active, trained_at) 
                 VALUES (%s, %s, %s, %s, %s, %s, 1, NOW())"""
        cursor.execute(sql, (
            model_name,
            model_type,
            accuracy,
            training_samples,
            file_path,
            json.dumps(parameters)
        ))
        
        conn.commit()
        cursor.close()
        conn.close()
        log_message(f"Model saved to database: {model_name}")
        return True
    except Exception as e:
        log_message(f"Error saving to database: {e}")
        return False

def load_model_from_database():
    """Load the most recent active model from database"""
    global interference_detector, scaler, current_model_info
    
    if not DB_AVAILABLE:
        return False
    
    try:
        conn = pymysql.connect(**DB_CONFIG)
        cursor = conn.cursor()
        
        # Get active model
        cursor.execute("SELECT * FROM ml_models WHERE is_active = 1 ORDER BY trained_at DESC LIMIT 1")
        model_data = cursor.fetchone()
        
        if model_data:
            # Extract model info (adjust indices based on your table structure)
            # Assuming columns: id, model_name, model_type, accuracy, training_samples, file_path, parameters, is_active, trained_at
            model_path = model_data[5]  # file_path column
            if model_path and os.path.exists(os.path.join(MODEL_DIR, model_path)):
                interference_detector = joblib.load(os.path.join(MODEL_DIR, model_path))
                scaler = joblib.load(os.path.join(MODEL_DIR, f'scaler_{model_path}'))
                current_model_info['model_name'] = model_data[1]
                current_model_info['accuracy'] = model_data[3]
                current_model_info['trained_at'] = str(model_data[8])
                log_message(f"Loaded active model: {current_model_info['model_name']} (Accuracy: {current_model_info['accuracy']:.4f})")
                cursor.close()
                conn.close()
                return True
        
        cursor.close()
        conn.close()
        return False
    except Exception as e:
        log_message(f"Error loading model from database: {e}")
        return False

# ============================================================
# API ENDPOINTS
# ============================================================

@app.route('/health', methods=['GET'])
def health():
    """Health check endpoint"""
    return jsonify({
        "status": "healthy",
        "timestamp": datetime.now().isoformat(),
        "models_loaded": interference_detector is not None,
        "current_model": current_model_info,
        "xgboost_available": XGB_AVAILABLE,
        "database_available": DB_AVAILABLE
    })

@app.route('/train_from_csv', methods=['POST'])
def train_from_csv():
    """Train model from uploaded CSV file"""
    global interference_detector, scaler, current_model_info
    
    try:
        data = request.json
        filepath = data.get('filepath')
        config = data.get('config', {})
        
        if not filepath:
            return jsonify({"status": "error", "message": "No filepath provided"})
        
        # Handle relative path
        if not os.path.exists(filepath):
            filepath = os.path.join(UPLOAD_DIR, filepath)
        
        if not os.path.exists(filepath):
            return jsonify({"status": "error", "message": f"Training file not found: {filepath}"})
        
        log_message(f"Loading training data from {filepath}")
        df = pd.read_csv(filepath)
        log_message(f"Loaded {len(df)} rows with columns: {list(df.columns)}")
        
        # Define feature columns
        base_features = ['frequency_mhz', 'signal_strength_dbm', 'snr_db', 'bandwidth_khz',
                        'frequency_occupancy', 'wifi_devices', 'ble_devices', 'nrf_devices',
                        'interference_score']
        
        feature_cols = base_features.copy()
        
        # Handle rf_density if present
        if 'rf_density' in df.columns:
            df['rf_density_score'] = df['rf_density'].apply(rf_density_to_score)
            feature_cols.append('rf_density_score')
        elif 'rf_density_score' in df.columns:
            feature_cols.append('rf_density_score')
        else:
            # Add default rf_density_score
            df['rf_density_score'] = 0
            feature_cols.append('rf_density_score')
        
        # Handle target variable
        if 'is_interference' in df.columns:
            y = df['is_interference'].values
            target_type = 'binary'
        elif 'interference_label' in df.columns:
            y = df['interference_label'].values
            target_type = 'binary'
        elif 'threat_level' in df.columns:
            # Multi-class classification
            label_enc = LabelEncoder()
            y = label_enc.fit_transform(df['threat_level'])
            target_type = 'multiclass'
        else:
            return jsonify({"status": "error", "message": "No target column found. Use 'is_interference', 'interference_label', or 'threat_level'"})
        
        # Prepare features
        X = df[feature_cols].copy()
        
        # Handle missing values
        X = X.fillna(X.mean())
        
        log_message(f"Features: {feature_cols}")
        log_message(f"Target type: {target_type}")
        log_message(f"Class distribution: {np.bincount(y) if len(np.unique(y)) <= 10 else 'Multi-class'}")
        
        # Scale features
        scaler = StandardScaler()
        X_scaled = scaler.fit_transform(X)
        
        # Split data
        test_split = config.get('test_split', 0.2)
        X_train, X_test, y_train, y_test = train_test_split(
            X_scaled, y, test_size=test_split, random_state=42, stratify=y
        )
        
        # Get model type
        model_type = config.get('model_type', 'random_forest')
        n_estimators = config.get('n_estimators', 100)
        max_depth = config.get('max_depth', 15)
        
        log_message(f"Training {model_type} model with {n_estimators} estimators, max_depth={max_depth}")
        
        # Initialize model
        if model_type == 'random_forest':
            model = RandomForestClassifier(
                n_estimators=n_estimators,
                max_depth=max_depth,
                random_state=42,
                class_weight='balanced'
            )
        elif model_type == 'gradient_boosting':
            model = GradientBoostingClassifier(
                n_estimators=n_estimators,
                max_depth=max_depth,
                random_state=42
            )
        elif model_type == 'xgboost' and XGB_AVAILABLE:
            model = XGBClassifier(
                n_estimators=n_estimators,
                max_depth=max_depth,
                random_state=42,
                use_label_encoder=False,
                eval_metric='logloss'
            )
        elif model_type == 'neural_network':
            model = MLPClassifier(
                hidden_layer_sizes=(100, 50),
                max_iter=500,
                random_state=42,
                early_stopping=True
            )
        elif model_type == 'svm':
            model = SVC(kernel='rbf', probability=True, random_state=42)
        else:
            model = RandomForestClassifier(n_estimators=100, random_state=42)
        
        # Train model
        model.fit(X_train, y_train)
        
        # Make predictions
        y_pred = model.predict(X_test)
        
        # Calculate metrics
        accuracy = accuracy_score(y_test, y_pred)
        
        metrics = {
            'accuracy': accuracy,
            'precision': None,
            'recall': None,
            'f1_score': None
        }
        
        if target_type == 'binary':
            metrics['precision'] = precision_score(y_test, y_pred, average='binary', zero_division=0)
            metrics['recall'] = recall_score(y_test, y_pred, average='binary', zero_division=0)
            metrics['f1_score'] = f1_score(y_test, y_pred, average='binary', zero_division=0)
            cm = confusion_matrix(y_test, y_pred)
            metrics['confusion_matrix'] = {'tn': int(cm[0][0]), 'fp': int(cm[0][1]), 'fn': int(cm[1][0]), 'tp': int(cm[1][1])}
        else:
            metrics['precision'] = precision_score(y_test, y_pred, average='weighted', zero_division=0)
            metrics['recall'] = recall_score(y_test, y_pred, average='weighted', zero_division=0)
            metrics['f1_score'] = f1_score(y_test, y_pred, average='weighted', zero_division=0)
            metrics['confusion_matrix'] = confusion_matrix(y_test, y_pred).tolist()
        
        # Get classification report
        metrics['classification_report'] = classification_report(y_test, y_pred)
        
        # Feature importance
        feature_importance = {}
        if hasattr(model, 'feature_importances_'):
            for i, col in enumerate(feature_cols):
                feature_importance[col] = float(model.feature_importances_[i])
        elif hasattr(model, 'coef_'):
            for i, col in enumerate(feature_cols):
                importance = np.abs(model.coef_[0][i]) if len(model.coef_.shape) > 1 else np.abs(model.coef_[i])
                feature_importance[col] = float(importance)
        
        # Sort feature importance
        feature_importance = dict(sorted(feature_importance.items(), key=lambda x: x[1], reverse=True))
        
        # Save model
        model_filename = f'spectrum_model_{datetime.now().strftime("%Y%m%d_%H%M%S")}.pkl'
        model_path = os.path.join(MODEL_DIR, model_filename)
        scaler_filename = f'scaler_{model_filename}'
        scaler_path = os.path.join(MODEL_DIR, scaler_filename)
        
        joblib.dump(model, model_path)
        joblib.dump(scaler, scaler_path)
        
        # Update global model
        interference_detector = model
        current_model_info = {
            'model_name': model_filename,
            'accuracy': accuracy,
            'trained_at': datetime.now().isoformat(),
            'features': feature_cols,
            'model_type': model_type,
            'training_samples': len(X_train)
        }
        
        # Save to database
        save_model_to_database(
            model_name=model_filename,
            model_type=model_type,
            accuracy=accuracy,
            training_samples=len(X_train),
            file_path=model_filename,
            parameters={
                'features': feature_cols,
                'n_estimators': n_estimators,
                'max_depth': max_depth,
                'test_split': test_split,
                'feature_importance': feature_importance
            }
        )
        
        log_message(f"Training complete! Accuracy: {accuracy:.4f}")
        
        return jsonify({
            "status": "success",
            "accuracy": accuracy,
            "precision": metrics['precision'],
            "recall": metrics['recall'],
            "f1_score": metrics['f1_score'],
            "training_samples": int(len(X_train)),
            "test_samples": int(len(X_test)),
            "feature_importance": feature_importance,
            "confusion_matrix": metrics.get('confusion_matrix'),
            "classification_report": metrics.get('classification_report'),
            "model_path": model_path,
            "model_name": model_filename,
            "features_used": feature_cols
        })
        
    except Exception as e:
        log_message(f"Training error: {str(e)}")
        log_message(traceback.format_exc())
        return jsonify({"status": "error", "message": str(e)})

@app.route('/predict', methods=['POST'])
def predict():
    """Make prediction from features"""
    global interference_detector, scaler
    
    try:
        data = request.json
        features = data.get('features')
        rf_density = data.get('rf_density', 'LOW')
        
        if not features:
            return jsonify({"status": "error", "message": "No features provided"})
        
        # Load model if not loaded
        if interference_detector is None:
            if not load_model_from_database():
                # Return default prediction if no model
                return jsonify({
                    "status": "success",
                    "interference_probability": 0.3,
                    "is_interference": 0,
                    "is_anomaly": 0,
                    "confidence": 0.7,
                    "threat_level": "LOW",
                    "message": "No trained model found, using default"
                })
        
        # Build full feature vector
        if len(features) == 9:
            # Add rf_density_score
            features.append(rf_density_to_score(rf_density))
        
        # Ensure correct number of features
        expected_features = len(FEATURE_NAMES)
        if len(features) < expected_features:
            features.extend([0] * (expected_features - len(features)))
        elif len(features) > expected_features:
            features = features[:expected_features]
        
        # Scale features
        features_scaled = scaler.transform([features])
        
        # Make prediction
        if hasattr(interference_detector, 'predict_proba'):
            proba = interference_detector.predict_proba(features_scaled)[0]
            interference_proba = float(proba[1]) if len(proba) > 1 else float(proba[0])
        else:
            interference_proba = 0.5
        
        is_interference = int(interference_proba > 0.6)
        confidence = float(max(interference_proba, 1 - interference_proba))
        
        # Determine threat level
        if interference_proba > 0.85:
            threat_level = "CRITICAL"
        elif interference_proba > 0.70:
            threat_level = "HIGH"
        elif interference_proba > 0.50:
            threat_level = "MEDIUM"
        else:
            threat_level = "LOW"
        
        # Check for anomaly (simple threshold-based for now)
        is_anomaly = 1 if interference_proba > 0.9 or interference_proba < 0.1 else 0
        
        result = {
            "status": "success",
            "interference_probability": interference_proba,
            "is_interference": is_interference,
            "is_anomaly": is_anomaly,
            "confidence": confidence,
            "threat_level": threat_level
        }
        
        log_message(f"Prediction: prob={interference_proba:.3f}, threat={threat_level}")
        return jsonify(result)
        
    except Exception as e:
        log_message(f"Prediction error: {str(e)}")
        return jsonify({
            "status": "error", 
            "message": str(e),
            "interference_probability": 0.5,
            "threat_level": "MEDIUM"
        })

@app.route('/bulk_predict', methods=['POST'])
def bulk_predict():
    """Make predictions for multiple samples"""
    global interference_detector, scaler
    
    try:
        data = request.json
        samples = data.get('samples', [])
        
        if not samples:
            return jsonify({"status": "error", "message": "No samples provided"})
        
        if interference_detector is None:
            load_model_from_database()
        
        if interference_detector is None:
            return jsonify({
                "status": "error",
                "message": "No trained model available"
            })
        
        results = []
        for sample in samples:
            features = sample.get('features', [])
            rf_density = sample.get('rf_density', 'LOW')
            
            if len(features) == 9:
                features.append(rf_density_to_score(rf_density))
            
            features_scaled = scaler.transform([features])
            
            if hasattr(interference_detector, 'predict_proba'):
                proba = interference_detector.predict_proba(features_scaled)[0]
                interference_proba = float(proba[1]) if len(proba) > 1 else float(proba[0])
            else:
                interference_proba = 0.5
            
            is_interference = int(interference_proba > 0.6)
            confidence = float(max(interference_proba, 1 - interference_proba))
            
            if interference_proba > 0.85:
                threat_level = "CRITICAL"
            elif interference_proba > 0.70:
                threat_level = "HIGH"
            elif interference_proba > 0.50:
                threat_level = "MEDIUM"
            else:
                threat_level = "LOW"
            
            results.append({
                "interference_probability": interference_proba,
                "is_interference": is_interference,
                "confidence": confidence,
                "threat_level": threat_level
            })
        
        return jsonify({
            "status": "success",
            "predictions": results,
            "count": len(results)
        })
        
    except Exception as e:
        log_message(f"Bulk prediction error: {str(e)}")
        return jsonify({"status": "error", "message": str(e)})

@app.route('/get_model_info', methods=['GET'])
def get_model_info():
    """Get current model information"""
    return jsonify({
        "status": "success",
        "model": current_model_info,
        "is_loaded": interference_detector is not None
    })

@app.route('/generate_synthetic_data', methods=['POST'])
def generate_synthetic_data():
    """Generate synthetic training data"""
    try:
        data = request.json
        samples = data.get('samples', 1000)
        
        np.random.seed(42)
        training_data = []
        
        for _ in range(samples):
            # Random frequency
            freq = np.random.choice([900, 1800, 2100, 2400, 2450, 3500, 5200, 5800])
            
            # Determine if interference (30% chance)
            is_interference = 1 if np.random.random() < 0.3 else 0
            
            if is_interference:
                signal_strength = np.random.uniform(-80, -30)
                snr = np.random.uniform(0, 15)
                bandwidth = np.random.uniform(1, 100)
                occupancy = np.random.uniform(60, 100)
                wifi_devices = np.random.poisson(20)
                ble_devices = np.random.poisson(15)
                nrf_devices = np.random.poisson(12)
                interference_score = np.random.uniform(80, 150)
                
                if interference_score > 120:
                    rf_density = 'HIGH'
                    threat_level = 'HIGH'
                elif interference_score > 90:
                    rf_density = 'HIGH'
                    threat_level = 'MEDIUM'
                else:
                    rf_density = 'MEDIUM'
                    threat_level = 'MEDIUM'
            else:
                signal_strength = np.random.uniform(-90, -50)
                snr = np.random.uniform(15, 35)
                bandwidth = 20 + np.random.normal(0, 5)
                occupancy = np.random.uniform(10, 50)
                wifi_devices = np.random.poisson(10)
                ble_devices = np.random.poisson(5)
                nrf_devices = np.random.poisson(3)
                interference_score = np.random.uniform(20, 60)
                rf_density = 'LOW'
                threat_level = 'LOW'
            
            training_data.append({
                'frequency_mhz': freq,
                'signal_strength_dbm': round(signal_strength, 2),
                'snr_db': round(snr, 2),
                'bandwidth_khz': round(bandwidth, 2),
                'frequency_occupancy': round(occupancy, 2),
                'wifi_devices': int(wifi_devices),
                'ble_devices': int(ble_devices),
                'nrf_devices': int(nrf_devices),
                'interference_score': int(interference_score),
                'rf_density': rf_density,
                'is_interference': is_interference,
                'threat_level': threat_level
            })
        
        # Save to CSV
        df = pd.DataFrame(training_data)
        filename = f'synthetic_data_{datetime.now().strftime("%Y%m%d_%H%M%S")}.csv'
        filepath = os.path.join(UPLOAD_DIR, filename)
        df.to_csv(filepath, index=False)
        
        log_message(f"Generated {samples} synthetic samples saved to {filepath}")
        
        return jsonify({
            "status": "success",
            "message": f"Generated {samples} synthetic samples",
            "filepath": filename,
            "samples": samples,
            "interference_ratio": float(df['is_interference'].mean())
        })
        
    except Exception as e:
        log_message(f"Generate data error: {str(e)}")
        return jsonify({"status": "error", "message": str(e)})

@app.route('/evaluate', methods=['POST'])
def evaluate_model():
    """Evaluate model on test data"""
    global interference_detector, scaler
    
    try:
        data = request.json
        filepath = data.get('filepath')
        
        if not filepath:
            return jsonify({"status": "error", "message": "No filepath provided"})
        
        if not os.path.exists(filepath):
            filepath = os.path.join(UPLOAD_DIR, filepath)
        
        if not os.path.exists(filepath):
            return jsonify({"status": "error", "message": "Test file not found"})
        
        if interference_detector is None:
            if not load_model_from_database():
                return jsonify({"status": "error", "message": "No trained model available"})
        
        # Load test data
        df = pd.read_csv(filepath)
        
        # Prepare features
        feature_cols = FEATURE_NAMES.copy()
        if 'rf_density' in df.columns:
            df['rf_density_score'] = df['rf_density'].apply(rf_density_to_score)
        
        X = df[[col for col in feature_cols if col in df.columns]].copy()
        X = X.fillna(X.mean())
        
        # Get target
        if 'is_interference' in df.columns:
            y_true = df['is_interference'].values
        elif 'interference_label' in df.columns:
            y_true = df['interference_label'].values
        else:
            return jsonify({"status": "error", "message": "No target column found"})
        
        # Scale features
        X_scaled = scaler.transform(X)
        
        # Predict
        y_pred = interference_detector.predict(X_scaled)
        
        # Calculate metrics
        accuracy = accuracy_score(y_true, y_pred)
        precision = precision_score(y_true, y_pred, average='binary', zero_division=0)
        recall = recall_score(y_true, y_pred, average='binary', zero_division=0)
        f1 = f1_score(y_true, y_pred, average='binary', zero_division=0)
        cm = confusion_matrix(y_true, y_pred)
        
        return jsonify({
            "status": "success",
            "accuracy": accuracy,
            "precision": precision,
            "recall": recall,
            "f1_score": f1,
            "confusion_matrix": {
                "tn": int(cm[0][0]),
                "fp": int(cm[0][1]),
                "fn": int(cm[1][0]),
                "tp": int(cm[1][1])
            },
            "test_samples": len(df)
        })
        
    except Exception as e:
        log_message(f"Evaluation error: {str(e)}")
        return jsonify({"status": "error", "message": str(e)})

@app.route('/list_models', methods=['GET'])
def list_models():
    """List all saved models"""
    try:
        models = []
        for file in os.listdir(MODEL_DIR):
            if file.endswith('.pkl') and file.startswith('spectrum_model'):
                file_path = os.path.join(MODEL_DIR, file)
                stat = os.stat(file_path)
                models.append({
                    'name': file,
                    'size': stat.st_size,
                    'modified': datetime.fromtimestamp(stat.st_mtime).isoformat()
                })
        
        return jsonify({
            "status": "success",
            "models": models,
            "count": len(models)
        })
    except Exception as e:
        return jsonify({"status": "error", "message": str(e)})

@app.route('/delete_model', methods=['POST'])
def delete_model():
    """Delete a saved model"""
    try:
        data = request.json
        model_name = data.get('model_name')
        
        if not model_name:
            return jsonify({"status": "error", "message": "No model name provided"})
        
        model_path = os.path.join(MODEL_DIR, model_name)
        scaler_path = os.path.join(MODEL_DIR, f'scaler_{model_name}')
        
        if os.path.exists(model_path):
            os.remove(model_path)
        if os.path.exists(scaler_path):
            os.remove(scaler_path)
        
        return jsonify({"status": "success", "message": f"Model {model_name} deleted"})
    except Exception as e:
        return jsonify({"status": "error", "message": str(e)})

# ============================================================
# MAIN
# ============================================================

if __name__ == '__main__':
    log_message("=" * 50)
    log_message("SPECTRUM MONITOR ML SERVER STARTING")
    log_message("=" * 50)
    log_message(f"Model directory: {MODEL_DIR}")
    log_message(f"Upload directory: {UPLOAD_DIR}")
    log_message(f"XGBoost available: {XGB_AVAILABLE}")
    log_message(f"Database available: {DB_AVAILABLE}")
    log_message("=" * 50)
    
    # Try to load existing model
    load_model_from_database()
    
    # Start server
    app.run(host='0.0.0.0', port=5002, debug=False, threaded=True)