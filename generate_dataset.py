import pandas as pd
import numpy as np
import random

np.random.seed(42)
random.seed(42)

def generate_dataset(samples=1000):
    data = []
    
    for _ in range(samples):
        # Random frequency (2.4GHz band mostly)
        freq = np.random.choice([2400, 2412, 2437, 2450, 2462, 2475, 2484], p=[0.7, 0.1, 0.1, 0.05, 0.03, 0.01, 0.01])
        
        # Determine interference level (30% chance)
        interference_type = np.random.choice(['normal', 'interference'], p=[0.7, 0.3])
        
        if interference_type == 'normal':
            signal_strength = np.random.uniform(-90, -40)
            snr = np.random.uniform(15, 35)
            occupancy = np.random.uniform(10, 50)
            wifi_devices = np.random.poisson(10)
            ble_devices = np.random.poisson(5)
            nrf_devices = np.random.poisson(3)
            interference_score = np.random.uniform(20, 60)
            
            if interference_score < 40:
                rf_density = 'LOW'
                threat_level = 'LOW'
            else:
                rf_density = 'MEDIUM'
                threat_level = 'MEDIUM'
            
            is_interference = 0
            
        else:  # interference
            signal_strength = np.random.uniform(-85, -20)
            snr = np.random.uniform(0, 20)
            occupancy = np.random.uniform(60, 100)
            wifi_devices = np.random.poisson(25)
            ble_devices = np.random.poisson(18)
            nrf_devices = np.random.poisson(15)
            interference_score = np.random.uniform(80, 180)
            
            if interference_score > 140:
                rf_density = 'CRITICAL'
                threat_level = 'CRITICAL'
            elif interference_score > 100:
                rf_density = 'HIGH'
                threat_level = 'HIGH'
            else:
                rf_density = 'MEDIUM'
                threat_level = 'MEDIUM'
            
            is_interference = 1
        
        data.append({
            'frequency_mhz': freq,
            'signal_strength_dbm': round(signal_strength, 2),
            'snr_db': round(snr, 2),
            'bandwidth_khz': 20,
            'frequency_occupancy': round(occupancy, 2),
            'wifi_devices': int(wifi_devices),
            'ble_devices': int(ble_devices),
            'nrf_devices': int(nrf_devices),
            'interference_score': int(interference_score),
            'rf_density': rf_density,
            'is_interference': is_interference,
            'threat_level': threat_level
        })
    
    df = pd.DataFrame(data)
    
    # Save to CSV
    df.to_csv('spectrum_training_data_1000.csv', index=False)
    
    # Print statistics
    print(f"Generated {len(df)} samples")
    print(f"Interference samples: {df['is_interference'].sum()} ({df['is_interference'].mean()*100:.1f}%)")
    print(f"Normal samples: {(len(df) - df['is_interference'].sum())} ({(1-df['is_interference'].mean())*100:.1f}%)")
    print("\nThreat level distribution:")
    print(df['threat_level'].value_counts())
    print("\nRF Density distribution:")
    print(df['rf_density'].value_counts())
    
    return df

if __name__ == "__main__":
    df = generate_dataset(1000)
    print("\n✅ Dataset saved as 'spectrum_training_data_1000.csv'")
    print("\nFirst 10 rows:")
    print(df.head(10))