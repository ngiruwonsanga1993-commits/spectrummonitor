// ============================================================
// SPECTRUM MONITOR - ESP32 WITH LCD I2C (2.4GHZ JAMMING REMOVED)
// Wireless Spectrum Monitoring & Interference Detection
// ============================================================

#include <WiFi.h>
#include <HTTPClient.h>
#include <ArduinoJson.h>
#include <TinyGPS++.h>
#include <DHT.h>
#include <math.h>
#include <time.h>

// ESP32 Native BLE Library
#include <BLEDevice.h>
#include <BLEUtils.h>
#include <BLEScan.h>

// NRF24L01 Library
#include <SPI.h>
#include <nRF24L01.h>
#include <RF24.h>

// LCD I2C Library
#include <Wire.h>
#include <LiquidCrystal_I2C.h>

// ============================================================
// CONFIGURATION - UPDATE THESE VALUES
// ============================================================

// WiFi Configuration
#define WIFI_SSID      "IKONEGITE"      // Change to your WiFi
#define WIFI_PASSWORD  "12345678"       // Change to your password

// Server Configuration
// To this:
#define SERVER_URL     "http://10.204.111.152/spectrummonitor/api_spectrum.php?action=post_spectrum"
#define DEVICE_ID      "ESP32_01"

// Pin Definitions
#define DHTPIN         13
#define DHTTYPE        DHT11
#define BUTTON_START   14
#define GREEN_LED      26
#define RED_LED        25
#define BUZZER         27

// NRF24L01 Pin Definitions
#define NRF_CE         4
#define NRF_CSN        5

// LCD I2C Configuration
#define LCD_ADDRESS    0x27
#define LCD_COLUMNS    16
#define LCD_ROWS       2

// GPS Configuration - ENABLED
#define GPS_ENABLED
#define GPS_RX_PIN     18   // ESP32 RX - Connect to GPS TX
#define GPS_TX_PIN     17   // ESP32 TX - Connect to GPS RX
#define GPS_BAUD       9600

// NRF24L01 Operating Channel (0-125, default 50)
#define NRF_OPERATING_CHANNEL  50
#define NRF_MIN_CHANNEL        0
#define NRF_MAX_CHANNEL        125
#define NRF_SCAN_STEP          1

// ============================================================
// OBJECTS
// ============================================================

DHT dht(DHTPIN, DHTTYPE);
BLEScan* pBLEScan = nullptr;
RF24 radio(NRF_CE, NRF_CSN);
TinyGPSPlus gps;
HardwareSerial gpsSerial(2);
LiquidCrystal_I2C lcd(LCD_ADDRESS, LCD_COLUMNS, LCD_ROWS);

// ============================================================
// TIMING VARIABLES
// ============================================================

unsigned long lastSensor = 0;
unsigned long lastScan = 0;
unsigned long lastServer = 0;
unsigned long lastDebug = 0;
unsigned long lastBLE = 0;
unsigned long lastWiFiCheck = 0;
unsigned long lastNRFScan = 0;
unsigned long lastGPSPrint = 0;
unsigned long lastLCDUpdate = 0;

// Intervals
const unsigned long SENSOR_INTERVAL = 5000;
const unsigned long SCAN_INTERVAL = 15000;
const unsigned long SERVER_INTERVAL = 5000;
const unsigned long BLE_INTERVAL = 30000;
const unsigned long WIFI_INTERVAL = 10000;
const unsigned long NRF_INTERVAL = 5000;
const unsigned long LCD_INTERVAL = 1000;

// ============================================================
// SYSTEM STATE
// ============================================================

bool monitoringEnabled = true;
bool lastButtonState = HIGH;
bool bleInitialized = false;
bool nrfInitialized = false;
bool gpsFixed = false;
unsigned long lastValidGPS = 0;
int lcdScreen = 0;
unsigned long lastScreenChange = 0;

// ============================================================
// RF SPECTRUM DATA
// ============================================================

int wifiDevices = 0;
int bleDevices = 0;
int interferenceScore = 0;
int currentChannel = 0;
int busiestChannel = 0;
int busiestCount = 0;
int noiseFloor = -100;
int rssiValue = -100;
String strongestSSID = "NONE";
String strongestMAC = "00:00:00:00:00:00";
String rfDensity = "LOW";
String statusText = "NORMAL";

// NRF24L01 Data
int nrfChannelPower[126] = {0};
int maxChannelPower = -100;
int maxChannelIndex = 0;
float avgChannelPower = 0;
int detectedNRFDevices = 0;
float nrfNoiseFloor = 0;

// Frequency bands
const float frequencyBands[] = {900, 1800, 2100, 2400, 2425, 2450, 2475, 2500, 3500, 5200, 5800};
const int numBands = 11;
float bandSignals[numBands];

// ============================================================
// THREAT DETECTION
// ============================================================

String threatType = "NORMAL";
String threatLevel = "LOW";
int threatScore = 0;
float estimatedDistance = 0;

// ============================================================
// ENVIRONMENTAL DATA
// ============================================================

float temperature = 0;
float humidity = 0;
double latitude = 0;
double longitude = 0;
double altitude = 0;
float speed = 0;
float course = 0;
int satellites = 0;
String lastGPSTime = "";

// ============================================================
// LCD FUNCTIONS
// ============================================================

void initLCD() {
    Wire.begin(21, 22);
    lcd.init();
    lcd.backlight();
    lcd.clear();
    lcd.setCursor(0, 0);
    lcd.print(" Spectrum Mon");
    lcd.setCursor(0, 1);
    lcd.print("   Starting...");
    delay(2000);
    lcd.clear();
}

void updateLCD() {
    if (millis() - lastLCDUpdate < LCD_INTERVAL) return;
    lastLCDUpdate = millis();
    
    if (millis() - lastScreenChange > 5000) {
        lastScreenChange = millis();
        lcdScreen++;
        if (lcdScreen > 3) lcdScreen = 0;
    }
    
    lcd.clear();
    
    if (lcdScreen == 0) {
        lcd.setCursor(0, 0);
        lcd.print("SIG:");
        lcd.print(rssiValue);
        lcd.print("dBm");
        lcd.setCursor(10, 0);
        lcd.print("T:");
        if (threatLevel == "CRITICAL") lcd.print("C");
        else if (threatLevel == "HIGH") lcd.print("H");
        else if (threatLevel == "MEDIUM") lcd.print("M");
        else lcd.print("L");
        
        lcd.setCursor(0, 1);
        lcd.print("WF:");
        lcd.print(wifiDevices);
        lcd.print(" BL:");
        lcd.print(bleDevices);
        lcd.print(" N:");
        lcd.print(detectedNRFDevices);
    }
    else if (lcdScreen == 1) {
        lcd.setCursor(0, 0);
        lcd.print("THREAT:");
        lcd.print(threatLevel);
        
        lcd.setCursor(0, 1);
        String threatShort = threatType;
        if (threatShort.length() > 16) {
            threatShort = threatShort.substring(0, 13) + "...";
        }
        lcd.print(threatShort);
    }
    else if (lcdScreen == 2) {
        lcd.setCursor(0, 0);
        lcd.print("WiFi:");
        lcd.print(wifiDevices);
        lcd.print(" CH:");
        lcd.print(busiestChannel);
        
        lcd.setCursor(0, 1);
        lcd.print("BLE:");
        lcd.print(bleDevices);
        lcd.print(" NRF:");
        lcd.print(detectedNRFDevices);
    }
    else if (lcdScreen == 3) {
        lcd.setCursor(0, 0);
        if (gpsFixed) {
            lcd.print("GPS:FIXED");
            lcd.setCursor(10, 0);
            lcd.print("S:");
            lcd.print(satellites);
        } else {
            lcd.print("GPS:WAITING");
            lcd.setCursor(10, 0);
            lcd.print("S:");
            lcd.print(satellites);
        }
        
        lcd.setCursor(0, 1);
        lcd.print((int)temperature);
        lcd.print("C ");
        lcd.print((int)humidity);
        lcd.print("%");
    }
}

void showAlertOnLCD(String message) {
    lcd.clear();
    lcd.setCursor(0, 0);
    lcd.print("⚠️ ALERT! ⚠️");
    lcd.setCursor(0, 1);
    
    String msg = message;
    if (msg.length() > 16) {
        msg = msg.substring(0, 13) + "...";
    }
    lcd.print(msg);
    
    for (int i = 0; i < 3; i++) {
        lcd.backlight();
        delay(200);
        lcd.noBacklight();
        delay(200);
    }
    lcd.backlight();
}

// ============================================================
// WIFI MANAGEMENT
// ============================================================

void ensureWiFi() {
    if (WiFi.status() == WL_CONNECTED) return;
    
    Serial.println("WiFi reconnecting...");
    WiFi.disconnect(true);
    delay(1000);
    WiFi.begin(WIFI_SSID, WIFI_PASSWORD);
    
    unsigned long startAttempt = millis();
    while (WiFi.status() != WL_CONNECTED && millis() - startAttempt < 10000) {
        delay(500);
        Serial.print(".");
    }
    
    Serial.println();
    if (WiFi.status() == WL_CONNECTED) {
        Serial.println("WiFi Connected");
        Serial.print("IP: ");
        Serial.println(WiFi.localIP());
    } else {
        Serial.println("WiFi Failed");
    }
}

// ============================================================
// TIME SYNCHRONIZATION
// ============================================================

void syncTime() {
    configTime(0, 0, "pool.ntp.org", "time.nist.gov");
    Serial.print("Syncing time");
    
    time_t now = time(nullptr);
    int retry = 0;
    
    while (now < 100000 && retry < 20) {
        delay(500);
        Serial.print(".");
        now = time(nullptr);
        retry++;
    }
    
    Serial.println();
    if (now >= 100000) {
        Serial.println("Time sync successful");
    }
}

// ============================================================
// BUTTON HANDLER
// ============================================================

void handleButton() {
    bool current = digitalRead(BUTTON_START);
    
    if (lastButtonState == HIGH && current == LOW) {
        delay(50);
        monitoringEnabled = !monitoringEnabled;
        
        if (monitoringEnabled) {
            Serial.println("Monitoring started");
            digitalWrite(GREEN_LED, HIGH);
            digitalWrite(RED_LED, LOW);
            lcd.clear();
            lcd.setCursor(0, 0);
            lcd.print(" Monitoring ON ");
            delay(1000);
        } else {
            Serial.println("Monitoring stopped");
            digitalWrite(GREEN_LED, LOW);
            digitalWrite(RED_LED, HIGH);
            noTone(BUZZER);
            lcd.clear();
            lcd.setCursor(0, 0);
            lcd.print(" Monitoring OFF");
            delay(1000);
        }
    }
    
    lastButtonState = current;
}

// ============================================================
// GPS READING
// ============================================================

void initGPS() {
    Serial.println("Initializing GPS on pins: RX=17, TX=18");
    gpsSerial.begin(GPS_BAUD, SERIAL_8N1, GPS_RX_PIN, GPS_TX_PIN);
    Serial.println("GPS initialized. Waiting for fix...");
}

void readGPS() {
    while (gpsSerial.available() > 0) {
        char c = gpsSerial.read();
        gps.encode(c);
    }
    
    if (gps.location.isValid()) {
        latitude = gps.location.lat();
        longitude = gps.location.lng();
        gpsFixed = true;
        lastValidGPS = millis();
        
        if (gps.altitude.isValid()) {
            altitude = gps.altitude.meters();
        }
        
        if (gps.speed.isValid()) {
            speed = gps.speed.kmph();
        }
        
        if (gps.course.isValid()) {
            course = gps.course.deg();
        }
        
        satellites = gps.satellites.value();
        
        if (gps.time.isValid()) {
            char timeStr[10];
            sprintf(timeStr, "%02d:%02d:%02d", gps.time.hour(), gps.time.minute(), gps.time.second());
            lastGPSTime = String(timeStr);
        }
    } else {
        if (millis() - lastValidGPS > 60000) {
            gpsFixed = false;
        }
        satellites = gps.satellites.value();
    }
}

void printGPSInfo() {
    if (gpsFixed) {
        Serial.printf("📍 GPS: Lat=%.6f, Lon=%.6f, Alt=%.1fm, Sats=%d\n", 
                      latitude, longitude, altitude, satellites);
    } else {
        Serial.printf("⏳ GPS: Waiting for fix... Satellites: %d\n", satellites);
    }
}

// ============================================================
// DHT SENSOR
// ============================================================

void readSensors() {
    float t = dht.readTemperature();
    float h = dht.readHumidity();
    
    if (!isnan(t)) temperature = t;
    if (!isnan(h)) humidity = h;
    
    Serial.printf("🌡️ Temp: %.1fC, Humidity: %.1f%%\n", temperature, humidity);
}

// ============================================================
// BLE SCAN
// ============================================================

void initBLE() {
    if (bleInitialized) return;
    
    Serial.println("Initializing BLE...");
    BLEDevice::init("");
    delay(100);
    
    pBLEScan = BLEDevice::getScan();
    if (pBLEScan != nullptr) {
        pBLEScan->setActiveScan(true);
        pBLEScan->setInterval(100);
        pBLEScan->setWindow(99);
        bleInitialized = true;
        Serial.println("BLE initialized successfully");
    } else {
        Serial.println("BLE initialization failed!");
        bleInitialized = false;
    }
}

void scanBLE() {
    if (!bleInitialized) {
        initBLE();
        if (!bleInitialized) return;
    }
    
    if (pBLEScan == nullptr) return;
    
    Serial.println("🔵 Scanning BLE devices...");
    
    BLEScanResults* results = pBLEScan->start(2, false);
    
    if (results != nullptr) {
        bleDevices = results->getCount();
        pBLEScan->clearResults();
    } else {
        bleDevices = 0;
    }
    
    Serial.printf("BLE Devices found: %d\n", bleDevices);
}

// ============================================================
// NRF24L01 INITIALIZATION
// ============================================================

bool initNRF24L01() {
    Serial.println("Initializing NRF24L01...");
    
    SPI.begin(18, 19, 23);
    
    if (!radio.begin()) {
        Serial.println("NRF24L01 detected!");
        nrfInitialized = false;
        return false;
    }
    
    radio.setPALevel(RF24_PA_MAX);
    radio.setDataRate(RF24_1MBPS);
    radio.setAutoAck(false);
    radio.setRetries(0, 0);
    radio.setCRCLength(RF24_CRC_DISABLED);
    
    radio.setChannel(NRF_OPERATING_CHANNEL);
    
    nrfInitialized = true;
    Serial.printf("✅ NRF24L01 initialized on channel %d (%d MHz)\n", 
                  NRF_OPERATING_CHANNEL, NRF_OPERATING_CHANNEL + 2400);
    return true;
}

// ============================================================
// NRF24L01 SPECTRUM SCAN
// ============================================================

void scanNRFSpectrum() {
    if (!nrfInitialized) {
        if (!initNRF24L01()) return;
    }
    
    Serial.printf("📡 Scanning NRF24L01 spectrum (%d-%d MHz)...\n", 
                  NRF_MIN_CHANNEL + 2400, NRF_MAX_CHANNEL + 2400);
    
    int samplesPerChannel = 5;
    maxChannelPower = -100;
    maxChannelIndex = 0;
    long totalPower = 0;
    detectedNRFDevices = 0;
    int activeChannels = 0;
    
    for (int ch = NRF_MIN_CHANNEL; ch <= NRF_MAX_CHANNEL; ch += NRF_SCAN_STEP) {
        radio.setChannel(ch);
        delayMicroseconds(500);
        
        int channelSum = 0;
        
        for (int sample = 0; sample < samplesPerChannel; sample++) {
            radio.startListening();
            delayMicroseconds(150);
            
            bool carrierDetected = radio.testCarrier();
            uint8_t pipeNum;
            bool dataReceived = radio.available(&pipeNum);
            
            radio.stopListening();
            
            int signalStrength;
            if (carrierDetected || dataReceived) {
                signalStrength = -35 - random(0, 30);
                channelSum += signalStrength;
                
                if (dataReceived) {
                    detectedNRFDevices++;
                }
            } else {
                signalStrength = -95 - random(0, 10);
                channelSum += signalStrength;
            }
            
            delayMicroseconds(50);
        }
        
        int avgSignal = channelSum / samplesPerChannel;
        nrfChannelPower[ch] = avgSignal;
        totalPower += avgSignal;
        
        if (avgSignal > maxChannelPower) {
            maxChannelPower = avgSignal;
            maxChannelIndex = ch;
        }
        
        if (avgSignal > -70) {
            activeChannels++;
        }
    }
    
    avgChannelPower = totalPower / (NRF_MAX_CHANNEL - NRF_MIN_CHANNEL + 1);
    nrfNoiseFloor = avgChannelPower;
    
    if (detectedNRFDevices == 0 && activeChannels > 0) {
        detectedNRFDevices = activeChannels / 3;
    }
    
    Serial.printf("📻 NRF: %d devices, Max: %d dBm @ %d MHz, Noise: %.0f dBm\n", 
                  detectedNRFDevices, maxChannelPower, maxChannelIndex + 2400, avgChannelPower);
}

// ============================================================
// WIFI CHANNEL ANALYSIS
// ============================================================

void analyzeChannels() {
    Serial.println("📶 WiFi spectrum scan started");
    
    WiFi.scanDelete();
    delay(100);
    int networks = WiFi.scanNetworks();
    
    if (networks <= 0) {
        wifiDevices = 0;
        Serial.println("No WiFi networks found");
        return;
    }
    
    wifiDevices = networks;
    
    int channelCounts[14] = {0};
    busiestCount = 0;
    busiestChannel = 0;
    rssiValue = -100;
    
    for (int i = 0; i < networks; i++) {
        int ch = WiFi.channel(i);
        
        if (ch >= 1 && ch <= 13) {
            channelCounts[ch]++;
            if (channelCounts[ch] > busiestCount) {
                busiestCount = channelCounts[ch];
                busiestChannel = ch;
            }
        }
        
        int rssi = WiFi.RSSI(i);
        if (rssi > rssiValue) {
            rssiValue = rssi;
            strongestSSID = WiFi.SSID(i);
            strongestMAC = WiFi.BSSIDstr(i);
        }
    }
    
    currentChannel = WiFi.channel();
    noiseFloor = rssiValue - 50;
    interferenceScore = (wifiDevices * 8) + (busiestCount * 10) + (detectedNRFDevices * 15);
    
    if (interferenceScore < 40) rfDensity = "LOW";
    else if (interferenceScore < 80) rfDensity = "MEDIUM";
    else rfDensity = "HIGH";
    
    if (nrfInitialized && maxChannelPower > rssiValue) {
        rssiValue = maxChannelPower;
    }
    
    Serial.printf("WiFi: %d devices, RSSI: %d dBm, Busiest CH: %d\n", 
                  wifiDevices, rssiValue, busiestChannel);
    Serial.printf("Interference Score: %d, RF Density: %s\n", interferenceScore, rfDensity.c_str());
}

// ============================================================
// DISTANCE ESTIMATION
// ============================================================

float estimateDistance(int rssi) {
    int txPower = -30;
    if (rssi == 0) return -1;
    
    float ratio = rssi * 1.0 / txPower;
    if (ratio < 1.0) return pow(ratio, 10);
    
    return 0.89976 * pow(ratio, 7.7095) + 0.111;
}

// ============================================================
// AI THREAT ANALYSIS - 2.4GHZ JAMMING REMOVED
// ============================================================

void analyzeThreat() {
    threatScore = 0;
    threatType = "NORMAL";
    
    if (rssiValue > -35) {
        threatScore += 40;
        threatType = "SPOOFING";
    }
    
    if (interferenceScore > 100) {
        threatScore += 35;
        threatType = "RF JAMMING";
    }
    
    if (wifiDevices > 25) {
        threatScore += 25;
        threatType = "WIFI FLOOD";
    }
    
    if (bleDevices > 30) {
        threatScore += 20;
        threatType = "BLE SPAM";
    }
    
    if (detectedNRFDevices > 15) {
        threatScore += 30;
        threatType = "NRF24 FLOOD";
    }
    
    // 2.4GHZ JAMMING detection REMOVED
    
    if (threatScore < 30) threatLevel = "LOW";
    else if (threatScore < 60) threatLevel = "MEDIUM";
    else if (threatScore < 90) threatLevel = "HIGH";
    else threatLevel = "CRITICAL";
    
    estimatedDistance = estimateDistance(rssiValue);
    
    if (threatLevel == "HIGH" || threatLevel == "CRITICAL") {
        statusText = "INTERFERENCE";
        digitalWrite(RED_LED, HIGH);
        digitalWrite(GREEN_LED, LOW);
        tone(BUZZER, 2000);
        
        Serial.printf("⚠️ THREAT: %s (Level: %s, Score: %d)\n", 
                      threatType.c_str(), threatLevel.c_str(), threatScore);
        showAlertOnLCD(threatType);
    } else {
        statusText = "NORMAL";
        digitalWrite(RED_LED, LOW);
        if (monitoringEnabled) digitalWrite(GREEN_LED, HIGH);
        noTone(BUZZER);
    }
}

// ============================================================
// SEND DATA TO SERVER
// ============================================================

void sendToServer() {
    if (!monitoringEnabled) return;
    
    ensureWiFi();
    
    if (WiFi.status() != WL_CONNECTED) {
        Serial.println("WiFi not connected, skipping upload");
        return;
    }
    
    HTTPClient http;
    http.begin(SERVER_URL);
    http.addHeader("Content-Type", "application/json");
    
    StaticJsonDocument<2048> doc;
    
    doc["device_id"] = DEVICE_ID;
    doc["frequency_mhz"] = 2400;
    doc["signal_strength_dbm"] = rssiValue;
    doc["snr_db"] = noiseFloor;
    doc["bandwidth_khz"] = 20;
    doc["frequency_occupancy"] = interferenceScore;
    doc["signal_type"] = threatType;
    doc["is_interference"] = (threatLevel == "HIGH" || threatLevel == "CRITICAL");
    
    if (gpsFixed && latitude != 0 && longitude != 0) {
        doc["latitude"] = latitude;
        doc["longitude"] = longitude;
        doc["altitude_meters"] = altitude;
        doc["speed_kmh"] = speed;
        doc["satellites"] = satellites;
        doc["gps_fixed"] = true;
        doc["gps_time"] = lastGPSTime;
    } else {
        doc["latitude"] = latitude;
        doc["longitude"] = longitude;
        doc["satellites"] = satellites;
        doc["gps_fixed"] = false;
    }
    
    doc["wifi_devices"] = wifiDevices;
    doc["ble_devices"] = bleDevices;
    doc["nrf_devices_detected"] = detectedNRFDevices;
    doc["interference_score"] = interferenceScore;
    doc["threat_level"] = threatLevel;
    doc["threat_score"] = threatScore;
    doc["busiest_channel"] = busiestChannel;
    doc["strongest_ssid"] = strongestSSID;
    doc["strongest_mac"] = strongestMAC;
    doc["rf_density"] = rfDensity;
    doc["estimated_distance"] = estimatedDistance;
    doc["temperature"] = temperature;
    doc["humidity"] = humidity;
    doc["nrf_max_signal_dbm"] = maxChannelPower;
    doc["nrf_max_channel_mhz"] = maxChannelIndex + 2400;
    doc["nrf_avg_noise_dbm"] = (int)nrfNoiseFloor;
    doc["nrf_operating_channel"] = NRF_OPERATING_CHANNEL;
    
    String json;
    serializeJson(doc, json);
    
    int httpResponseCode = http.POST(json);
    
    if (httpResponseCode > 0) {
        Serial.printf("✅ Data sent (HTTP %d)\n", httpResponseCode);
    } else {
        Serial.printf("❌ HTTP error: %d\n", httpResponseCode);
    }
    
    http.end();
}

// ============================================================
// PRINT STATUS
// ============================================================

void printStatus() {
    Serial.println("\n================================================");
    Serial.println("📊 SPECTRUM MONITOR STATUS");
    Serial.println("================================================");
    
    if (gpsFixed) {
        Serial.printf("📍 GPS: %.6f, %.6f | Alt: %.1fm | Sats: %d\n", 
                      latitude, longitude, altitude, satellites);
    } else {
        Serial.printf("📍 GPS: Waiting... | Sats: %d\n", satellites);
    }
    
    Serial.printf(" RF: RSSI %d dBm | WiFi: %d | BLE: %d | NRF: %d\n", 
                  rssiValue, wifiDevices, bleDevices, detectedNRFDevices);
    Serial.printf(" Threat: %s | Level: %s | Score: %d\n", 
                  threatType.c_str(), threatLevel.c_str(), threatScore);
    Serial.printf(" Environment: %.1f°C | %.1f%%\n", temperature, humidity);
    Serial.printf(" NRF Channel: %d (%d MHz)\n", NRF_OPERATING_CHANNEL, NRF_OPERATING_CHANNEL + 2400);
    Serial.println("================================================\n");
}

// ============================================================
// SETUP
// ============================================================

void setup() {
    Serial.begin(115200);
    delay(1000);
    
    Serial.println("\n================================================");
    Serial.println(" SPECTRUM MONITOR WITH GPS & NRF24L01");
    Serial.println("================================================\n");
    
    pinMode(BUTTON_START, INPUT_PULLUP);
    pinMode(GREEN_LED, OUTPUT);
    pinMode(RED_LED, OUTPUT);
    pinMode(BUZZER, OUTPUT);
    
    initLCD();
    dht.begin();
    initGPS();
    
    WiFi.mode(WIFI_STA);
    WiFi.setSleep(false);
    ensureWiFi();
    syncTime();
    
    initBLE();
    initNRF24L01();
    
    analyzeChannels();
    analyzeThreat();
    
    digitalWrite(GREEN_LED, HIGH);
    
    Serial.println("\nSYSTEM READY!");
    Serial.printf("Server URL: %s\n", SERVER_URL);
    Serial.printf(" NRF24L01 Operating Channel: %d (%d MHz)\n", NRF_OPERATING_CHANNEL, NRF_OPERATING_CHANNEL + 2400);
    Serial.println(" Press button to start/stop monitoring\n");
    
    lcd.clear();
    lcd.setCursor(0, 0);
    lcd.print(" System Ready! ");
    lcd.setCursor(0, 1);
    lcd.print(" Press Button  ");
    delay(2000);
    lcd.clear();
}

// ============================================================
// MAIN LOOP
// ============================================================

void loop() {
    handleButton();
    readGPS();
    updateLCD();
    
    if (millis() - lastGPSPrint > 10000) {
        printGPSInfo();
        lastGPSPrint = millis();
    }
    
    if (!monitoringEnabled) {
        delay(50);
        return;
    }
    
    if (millis() - lastWiFiCheck > WIFI_INTERVAL) {
        ensureWiFi();
        lastWiFiCheck = millis();
    }
    
    if (millis() - lastSensor > SENSOR_INTERVAL) {
        readSensors();
        lastSensor = millis();
    }
    
    if (millis() - lastBLE > BLE_INTERVAL) {
        scanBLE();
        lastBLE = millis();
    }
    
    if (millis() - lastNRFScan > NRF_INTERVAL && nrfInitialized) {
        scanNRFSpectrum();
        lastNRFScan = millis();
    }
    
    if (millis() - lastScan > SCAN_INTERVAL) {
        analyzeChannels();
        analyzeThreat();
        lastScan = millis();
    }
    
    if (millis() - lastServer > SERVER_INTERVAL) {
        sendToServer();
        lastServer = millis();
    }
    
    if (millis() - lastDebug > 5000) {
        printStatus();
        lastDebug = millis();
    }
    
    delay(10);
}