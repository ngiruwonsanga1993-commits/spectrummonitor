# ============================================================
# SPECTRUM MONITOR - MACHINE LEARNING SERVER
# Complete ML Server with CSV Upload, Training, and Prediction
# Expects 9 features: [freq, signal, snr, bw, occupancy, wifi, ble, nrf, interference_score]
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

# Optional XGBoost
try:
    from xgboost import XGBClassifier
    XGB_AVAILABLE = True
except ImportError:
    XGB_AVAILABLE = False
    print("XGBoost not installed. Install with: pip install xgboost")

# Optional MySQL connector for DB storage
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

# Expected feature order (must match api_spectrum.php)
# ['frequency_mhz', 'signal_strength_dbm', 'snr_db', 'bandwidth_khz',
#  'frequency_occupancy', 'wifi_devices', 'ble_devices', 'nrf_devices',
#  'interference_score']
FEATURE_NAMES = [
    'frequency_mhz',
    'signal_strength_dbm',
    'snr_db',
    'bandwidth_khz',
    'frequency_occupancy',
    'wifi_devices',
    'ble_devices',
    'nrf_devices',
    'interference_score'
]

# ============================================================
# HELPER FUNCTIONS
# ============================================================
def log_message(message):
    timestamp = datetime.now().strftime("%Y-%m-%d %H:%M:%S")
    print(f"[{timestamp}] {message}")

def rf_density_to_score(density):
    mapping = {'LOW': 0, 'MEDIUM': 1, 'HIGH': 2, 'CRITICAL': 3}
    return mapping.get(str(density).upper(), 0)

def save_model_to_database(model_name, model_type, accuracy, training_samples, file_path, parameters):
    if not DB_AVAILABLE:
        return False
    try:
        conn = pymysql.connect(**DB_CONFIG)
        cursor = conn.cursor()
        cursor.execute("UPDATE ml_models SET is_active = 0")
        sql = """INSERT INTO ml_models (model_name, model_type, accuracy, training_samples, file_path, parameters, is_active, trained_at) 
                 VALUES (%s, %s, %s, %s, %s, %s, 1, NOW())"""
        cursor.execute(sql, (model_name, model_type, accuracy, training_samples, file_path, json.dumps(parameters)))
        conn.commit()
        cursor.close()
        conn.close()
        log_message(f"Model saved to database: {model_name}")
        return True
    except Exception as e:
        log_message(f"Error saving to database: {e}")
        return False

def load_model_from_database():
    global interference_detector, scaler, label_encoder, current_model_info
    if not DB_AVAILABLE:
        return False
    try:
        conn = pymysql.connect(**DB_CONFIG)
        cursor = conn.cursor()
        cursor.execute("SELECT * FROM ml_models WHERE is_active = 1 ORDER BY trained_at DESC LIMIT 1")
        model_data = cursor.fetchone()
        if model_data:
            # Adjust indices based on your table structure
            # Assume: id, model_name, model_type, accuracy, training_samples, file_path, parameters, is_active, trained_at
            model_path = model_data[5]  # file_path column
            if model_path and os.path.exists(os.path.join(MODEL_DIR, model_path)):
                interference_detector = joblib.load(os.path.join(MODEL_DIR, model_path))
                scaler_path = os.path.join(MODEL_DIR, f'scaler_{model_path}')
                if os.path.exists(scaler_path):
                    scaler = joblib.load(scaler_path)
                # Load label encoder if exists (for multi-class)
                le_path = os.path.join(MODEL_DIR, f'label_encoder_{model_path}')
                if os.path.exists(le_path):
                    label_encoder = joblib.load(le_path)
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
    global interference_detector, scaler, label_encoder, current_model_info
    try:
        data = request.json
        filepath = data.get('filepath')
        config = data.get('config', {})
        if not filepath:
            return jsonify({"status": "error", "message": "No filepath provided"})
        if not os.path.exists(filepath):
            filepath = os.path.join(UPLOAD_DIR, filepath)
        if not os.path.exists(filepath):
            return jsonify({"status": "error", "message": f"Training file not found: {filepath}"})
        
        log_message(f"Loading training data from {filepath}")
        df = pd.read_csv(filepath)
        log_message(f"Loaded {len(df)} rows with columns: {list(df.columns)}")
        
        # Define feature columns (must match FEATURE_NAMES)
        feature_cols = FEATURE_NAMES.copy()
        # Ensure all required features exist
        for col in feature_cols:
            if col not in df.columns:
                if col == 'frequency_mhz':
                    df['frequency_mhz'] = 2400
                elif col == 'bandwidth_khz':
                    df['bandwidth_khz'] = 20
                elif col == 'snr_db':
                    df['snr_db'] = 20
                else:
                    df[col] = 0
        
        # Prepare features
        X = df[feature_cols].copy()
        X = X.fillna(X.mean())
        
        # Target: use 'threat_level' if available, else 'is_interference'
        if 'threat_level' in df.columns:
            y = df['threat_level']
            label_encoder = LabelEncoder()
            y_encoded = label_encoder.fit_transform(y)
            target_type = 'multiclass'
        elif 'is_interference' in df.columns:
            y_encoded = df['is_interference'].values
            target_type = 'binary'
            label_encoder = None
        else:
            return jsonify({"status": "error", "message": "No target column found. Use 'threat_level' or 'is_interference'"})
        
        log_message(f"Features: {feature_cols}")
        log_message(f"Target type: {target_type}")
        
        # Scale features
        scaler = StandardScaler()
        X_scaled = scaler.fit_transform(X)
        
        # Split data
        test_split = config.get('test_split', 0.2)
        X_train, X_test, y_train, y_test = train_test_split(
            X_scaled, y_encoded, test_size=test_split, random_state=42, stratify=y_encoded
        )
        
        # Model selection
        model_type = config.get('model_type', 'random_forest')
        n_estimators = config.get('n_estimators', 100)
        max_depth = config.get('max_depth', 15)
        
        if model_type == 'random_forest':
            model = RandomForestClassifier(n_estimators=n_estimators, max_depth=max_depth, random_state=42, class_weight='balanced')
        elif model_type == 'gradient_boosting':
            model = GradientBoostingClassifier(n_estimators=n_estimators, max_depth=max_depth, random_state=42)
        elif model_type == 'xgboost' and XGB_AVAILABLE:
            model = XGBClassifier(n_estimators=n_estimators, max_depth=max_depth, random_state=42, use_label_encoder=False, eval_metric='logloss')
        elif model_type == 'neural_network':
            model = MLPClassifier(hidden_layer_sizes=(100,50), max_iter=500, random_state=42, early_stopping=True)
        elif model_type == 'svm':
            model = SVC(kernel='rbf', probability=True, random_state=42)
        else:
            model = RandomForestClassifier(n_estimators=100, random_state=42)
        
        model.fit(X_train, y_train)
        y_pred = model.predict(X_test)
        accuracy = accuracy_score(y_test, y_pred)
        
        # Metrics
        metrics = {'accuracy': accuracy}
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
        
        # Feature importance
        feature_importance = {}
        if hasattr(model, 'feature_importances_'):
            for i, col in enumerate(feature_cols):
                feature_importance[col] = float(model.feature_importances_[i])
        elif hasattr(model, 'coef_'):
            coef = model.coef_[0] if len(model.coef_.shape) > 1 else model.coef_
            for i, col in enumerate(feature_cols):
                feature_importance[col] = float(np.abs(coef[i]))
        
        # Save model
        model_filename = f'spectrum_model_{datetime.now().strftime("%Y%m%d_%H%M%S")}.pkl'
        model_path = os.path.join(MODEL_DIR, model_filename)
        scaler_path = os.path.join(MODEL_DIR, f'scaler_{model_filename}')
        joblib.dump(model, model_path)
        joblib.dump(scaler, scaler_path)
        if label_encoder:
            joblib.dump(label_encoder, os.path.join(MODEL_DIR, f'label_encoder_{model_filename}'))
        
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
            parameters={'features': feature_cols, 'n_estimators': n_estimators, 'max_depth': max_depth, 'test_split': test_split, 'feature_importance': feature_importance}
        )
        
        log_message(f"Training complete! Accuracy: {accuracy:.4f}")
        return jsonify({
            "status": "success",
            "accuracy": accuracy,
            "precision": metrics.get('precision'),
            "recall": metrics.get('recall'),
            "f1_score": metrics.get('f1_score'),
            "training_samples": int(len(X_train)),
            "test_samples": int(len(X_test)),
            "feature_importance": feature_importance,
            "confusion_matrix": metrics.get('confusion_matrix'),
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
    """Make prediction from 9 features (order as per FEATURE_NAMES)"""
    global interference_detector, scaler, label_encoder
    try:
        data = request.json
        features = data.get('features')
        if not features:
            return jsonify({"status": "error", "message": "No features provided"})
        
        # Ensure correct number of features (9)
        if len(features) != len(FEATURE_NAMES):
            return jsonify({"status": "error", "message": f"Expected {len(FEATURE_NAMES)} features, got {len(features)}"})
        
        # Load model if not loaded
        if interference_detector is None:
            if not load_model_from_database():
                # Fallback: rule-based if no model
                occ = features[4]  # frequency_occupancy
                if occ >= 80:
                    threat = "CRITICAL"
                    conf = 70
                elif occ >= 60:
                    threat = "HIGH"
                    conf = 65
                elif occ >= 30:
                    threat = "MEDIUM"
                    conf = 60
                else:
                    threat = "LOW"
                    conf = 80
                return jsonify({
                    "status": "success",
                    "threat_level": threat,
                    "confidence": conf,
                    "probabilities": {"LOW": 0.5, "MEDIUM": 0.2, "HIGH": 0.2, "CRITICAL": 0.1}
                })
        
        # Scale features
        features_scaled = scaler.transform([features])
        pred_encoded = interference_detector.predict(features_scaled)[0]
        
        # Get probabilities
        if hasattr(interference_detector, 'predict_proba'):
            proba = interference_detector.predict_proba(features_scaled)[0]
            confidence = float(max(proba) * 100)
        else:
            confidence = 50.0
        
        # Decode threat level
        if label_encoder is not None:
            threat_level = label_encoder.inverse_transform([pred_encoded])[0]
        else:
            # binary: map 0/1 to LOW/HIGH
            threat_level = "HIGH" if pred_encoded == 1 else "LOW"
        
        # Build probabilities dict
        probs = {}
        if label_encoder is not None and hasattr(interference_detector, 'predict_proba'):
            for i, cls in enumerate(label_encoder.classes_):
                probs[cls] = float(proba[i])
        elif hasattr(interference_detector, 'predict_proba') and len(proba) == 2:
            probs = {"LOW": float(proba[0]), "HIGH": float(proba[1])}
        
        result = {
            "status": "success",
            "threat_level": threat_level,
            "confidence": round(confidence, 2),
            "probabilities": probs
        }
        log_message(f"Prediction: {threat_level} (conf={confidence:.1f}%)")
        return jsonify(result)
    except Exception as e:
        log_message(f"Prediction error: {str(e)}")
        return jsonify({
            "status": "error",
            "message": str(e),
            "threat_level": "MEDIUM",
            "confidence": 50.0
        })

@app.route('/bulk_predict', methods=['POST'])
def bulk_predict():
    # Implement similarly to single predict (for completeness)
    return jsonify({"status": "error", "message": "Bulk predict not implemented"}), 501

@app.route('/list_models', methods=['GET'])
def list_models():
    models = []
    for file in os.listdir(MODEL_DIR):
        if file.endswith('.pkl') and file.startswith('spectrum_model'):
            stat = os.stat(os.path.join(MODEL_DIR, file))
            models.append({'name': file, 'size': stat.st_size, 'modified': datetime.fromtimestamp(stat.st_mtime).isoformat()})
    return jsonify({"status": "success", "models": models, "count": len(models)})

@app.route('/delete_model', methods=['POST'])
def delete_model():
    data = request.json
    model_name = data.get('model_name')
    if not model_name:
        return jsonify({"status": "error", "message": "No model name"})
    model_path = os.path.join(MODEL_DIR, model_name)
    scaler_path = os.path.join(MODEL_DIR, f'scaler_{model_name}')
    le_path = os.path.join(MODEL_DIR, f'label_encoder_{model_name}')
    for p in [model_path, scaler_path, le_path]:
        if os.path.exists(p):
            os.remove(p)
    return jsonify({"status": "success", "message": f"Model {model_name} deleted"})

@app.route('/evaluate', methods=['POST'])
def evaluate_model():
    # Simplified – can be added if needed
    return jsonify({"status": "error", "message": "Not implemented"}), 501

if __name__ == '__main__':
    log_message("=" * 50)
    log_message("SPECTRUM MONITOR ML SERVER STARTING")
    log_message("=" * 50)
    log_message(f"Model directory: {MODEL_DIR}")
    log_message(f"Upload directory: {UPLOAD_DIR}")
    log_message(f"XGBoost available: {XGB_AVAILABLE}")
    log_message(f"Database available: {DB_AVAILABLE}")
    log_message("=" * 50)
    load_model_from_database()
   ## app.run(host='0.0.0.0', port=5002, debug=False, threaded=True)