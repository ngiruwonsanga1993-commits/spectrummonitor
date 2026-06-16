// ============================================================
// SPECTRUM MONITOR - ESP32 WITH NRF24L01 (REAL DATA ONLY)
// OPTIMISED: faster NRF scan, reduced loop delay
// ============================================================

#include <WiFi.h>
#include <HTTPClient.h>
#include <ArduinoJson.h>
#include <TinyGPS++.h>
#include <DHT.h>
#include <time.h>
#include <BLEDevice.h>
#include <BLEUtils.h>
#include <BLEScan.h>
#include <SPI.h>
#include <nRF24L01.h>
#include <RF24.h>
#include <Wire.h>
#include <LiquidCrystal_I2C.h>

// ========== CONFIGURATION ==========
#define WIFI_SSID      "Galaxy A02AB7B"
#define WIFI_PASSWORD  "11111111"
#define SERVER_URL     "http://192.168.157.209/spectrummonitor/api_spectrum.php?action=post_spectrum"
#define DEVICE_ID      "ESP32_01"

#define DHTPIN         13
#define DHTTYPE        DHT11
#define BUTTON_START   14
#define GREEN_LED      26
#define RED_LED        25
#define BUZZER         27

#define NRF_CE         4
#define NRF_CSN        5
#define NRF_MIN_CHANNEL 0
#define NRF_MAX_CHANNEL 125
#define NRF_SCAN_STEP   1

#define GPS_RX_PIN     18
#define GPS_TX_PIN     17
#define GPS_BAUD       9600

#define LCD_ADDRESS    0x27
#define LCD_COLUMNS    16
#define LCD_ROWS       2

// ========== OBJECTS ==========
DHT dht(DHTPIN, DHTTYPE);
BLEScan* pBLEScan = nullptr;
RF24 radio(NRF_CE, NRF_CSN);
TinyGPSPlus gps;
HardwareSerial gpsSerial(2);
LiquidCrystal_I2C lcd(LCD_ADDRESS, LCD_COLUMNS, LCD_ROWS);

// ========== TIMING ==========
unsigned long lastSensor = 0, lastScan = 0, lastServer = 0, lastDebug = 0;
unsigned long lastBLE = 0, lastWiFiCheck = 0, lastNRFScan = 0, lastLCDUpdate = 0;
const unsigned long SENSOR_INTERVAL = 5000;
const unsigned long SCAN_INTERVAL = 15000;
const unsigned long SERVER_INTERVAL = 5000;
const unsigned long BLE_INTERVAL = 30000;
const unsigned long WIFI_INTERVAL = 10000;
const unsigned long NRF_INTERVAL = 5000;
const unsigned long LCD_INTERVAL = 1000;

// ========== STATE ==========
bool monitoringEnabled = true;
bool lastButtonState = HIGH;
bool bleInitialized = false;
bool nrfInitialized = false;
bool gpsFixed = false;
unsigned long lastValidGPS = 0;
int lcdScreen = 0;
unsigned long lastScreenChange = 0;

// ========== REAL DATA VARIABLES ==========
int wifiDevices = 0;
int bleDevices = 0;
int busiestChannel = 0;
int rssiValue = -100;
String strongestSSID = "NONE";
String strongestMAC = "00:00:00:00:00:00";
float temperature = 0, humidity = 0;

double latitude = 0, longitude = 0;
double altitude = 0;
float speed = 0;
float course = 0;
int satellites = 0;

bool nrfChannelOccupied[126] = {false};
int activeNRFChannels = 0;
int rfOccupancyPercent = 0;
float rfOccupancyFloat = 0.0;
int detectedNRFDevices = 0;
int maxNRFChannelPower = -100;
int maxNRFChannelIndex = 0;

String threatType = "NORMAL";
String threatLevel = "LOW";
int threatScore = 0;

// ========== LCD FUNCTIONS ==========
void initLCD() {
    Wire.begin(21, 22);
    lcd.init();
    lcd.backlight();
    lcd.clear();
    lcd.print(" Spectrum Mon");
    lcd.setCursor(0,1);
    lcd.print("   Starting...");
    delay(2000);
    lcd.clear();
}

void updateLCD() {
    if (millis() - lastLCDUpdate < LCD_INTERVAL) return;
    lastLCDUpdate = millis();
    if (millis() - lastScreenChange > 5000) {
        lastScreenChange = millis();
        lcdScreen = (lcdScreen + 1) % 4;
    }
    lcd.clear();
    if (lcdScreen == 0) {
        lcd.setCursor(0,0);
        lcd.printf("SIG:%ddBm", rssiValue);
        lcd.setCursor(10,0);
        lcd.print("T:");
        if (threatLevel == "CRITICAL") lcd.print("C");
        else if (threatLevel == "HIGH") lcd.print("H");
        else if (threatLevel == "MEDIUM") lcd.print("M");
        else lcd.print("L");
        lcd.setCursor(0,1);
        lcd.printf("WF:%d BL:%d N:%d", wifiDevices, bleDevices, detectedNRFDevices);
    } else if (lcdScreen == 1) {
        lcd.setCursor(0,0);
        lcd.print("THREAT:");
        lcd.print(threatLevel);
        lcd.setCursor(0,1);
        String shortType = threatType;
        if (shortType.length() > 16) shortType = shortType.substring(0,13)+"...";
        lcd.print(shortType);
    } else if (lcdScreen == 2) {
        lcd.setCursor(0,0);
        lcd.printf("OCCUP:%d%%", rfOccupancyPercent);
        lcd.setCursor(0,1);
        lcd.printf("ACTIVE CH:%d", activeNRFChannels);
    } else if (lcdScreen == 3) {
        if (gpsFixed) {
            lcd.print("GPS:FIXED");
            lcd.setCursor(10,0);
            lcd.printf("S:%d", satellites);
        } else {
            lcd.print("GPS:WAITING");
        }
        lcd.setCursor(0,1);
        lcd.printf("%dC %d%%", (int)temperature, (int)humidity);
    }
}

void showAlertOnLCD(String msg) {
    lcd.clear();
    lcd.setCursor(0,0);
    lcd.print(" ALERT! ");
    lcd.setCursor(0,1);
    if (msg.length() > 16) msg = msg.substring(0,13)+"...";
    lcd.print(msg);
    for (int i=0;i<3;i++) {
        lcd.backlight(); delay(200); lcd.noBacklight(); delay(200);
    }
    lcd.backlight();
}

// ========== WIFI ==========
void ensureWiFi() {
    if (WiFi.status() == WL_CONNECTED) return;
    Serial.println("WiFi reconnecting...");
    WiFi.disconnect(true);
    delay(1000);
    WiFi.begin(WIFI_SSID, WIFI_PASSWORD);
    unsigned long start = millis();
    while (WiFi.status() != WL_CONNECTED && millis()-start < 20000) {
        delay(500);
        Serial.print(".");
    }
    Serial.println();
    if (WiFi.status() == WL_CONNECTED) {
        Serial.println("WiFi Connected");
        Serial.print("IP: "); Serial.println(WiFi.localIP());
    } else Serial.println("WiFi Failed");
}

void syncTime() {
    configTime(0,0,"pool.ntp.org","time.nist.gov");
    time_t now = time(nullptr);
    int retry=0;
    while (now < 100000 && retry<20) { delay(500); now=time(nullptr); retry++; }
    if (now>=100000) Serial.println("Time sync OK");
}

// ========== BUTTON ==========
void handleButton() {
    bool current = digitalRead(BUTTON_START);
    if (lastButtonState == HIGH && current == LOW) {
        delay(50);
        monitoringEnabled = !monitoringEnabled;
        if (monitoringEnabled) {
            Serial.println("Monitoring ON");
            digitalWrite(GREEN_LED, HIGH);
            digitalWrite(RED_LED, LOW);
            lcd.clear(); lcd.print(" Monitoring ON "); delay(1000);
        } else {
            Serial.println("Monitoring OFF");
            digitalWrite(GREEN_LED, LOW);
            digitalWrite(RED_LED, HIGH);
            noTone(BUZZER);
            lcd.clear(); lcd.print(" Monitoring OFF"); delay(1000);
        }
    }
    lastButtonState = current;
}

// ========== GPS ==========
void initGPS() {
    Serial.println("GPS on RX=17,TX=16");
    gpsSerial.begin(GPS_BAUD, SERIAL_8N1, GPS_RX_PIN, GPS_TX_PIN);
}

void readGPS() {
    while (gpsSerial.available()) {
        char c = gpsSerial.read();
        gps.encode(c);
    }
    if (gps.location.isValid()) {
        latitude = gps.location.lat();
        longitude = gps.location.lng();
        gpsFixed = true;
        lastValidGPS = millis();
        if (gps.altitude.isValid()) altitude = gps.altitude.meters();
        if (gps.speed.isValid()) speed = gps.speed.kmph();
        if (gps.course.isValid()) course = gps.course.deg();
        satellites = gps.satellites.value();
    } else {
        if (millis() - lastValidGPS > 60000) gpsFixed = false;
        satellites = gps.satellites.value();
    }
}

// ========== DHT ==========
void readSensors() {
    float t = dht.readTemperature();
    float h = dht.readHumidity();
    if (!isnan(t)) temperature = t;
    if (!isnan(h)) humidity = h;
    Serial.printf("🌡️ %.1fC %.1f%%\n", temperature, humidity);
}

// ========== BLE ==========
void initBLE() {
    if (bleInitialized) return;
    BLEDevice::init("");
    pBLEScan = BLEDevice::getScan();
    if (pBLEScan) {
        pBLEScan->setActiveScan(true);
        pBLEScan->setInterval(100);
        pBLEScan->setWindow(99);
        bleInitialized = true;
        Serial.println("BLE initialized");
    } else Serial.println("BLE init failed");
}

void scanBLE() {
    if (!bleInitialized) initBLE();
    if (!pBLEScan) return;
    BLEScanResults* results = pBLEScan->start(2, false);
    bleDevices = results ? results->getCount() : 0;
    if (results) pBLEScan->clearResults();
    Serial.printf("BLE: %d\n", bleDevices);
}

// ========== NRF24L01 – REAL CARRIER DETECTION (OPTIMISED) ==========
bool initNRF24L01() {
    Serial.println("Init NRF24L01...");
    SPI.begin(18,19,23);
    if (!radio.begin()) {
        Serial.println("NRF24L01 NOT DETECTED");
        nrfInitialized = false;
        return false;
    }
    radio.setPALevel(RF24_PA_MAX);
    radio.setDataRate(RF24_1MBPS);
    radio.setAutoAck(false);
    radio.setRetries(0,0);
    radio.setCRCLength(RF24_CRC_DISABLED);
    radio.openReadingPipe(0,0xF0F0F0F0E1LL);
    radio.startListening();
    nrfInitialized = true;
    Serial.println("NRF24L01 ready (real carrier detection)");
    return true;
}

void scanNRFSpectrum() {
    if (!nrfInitialized && !initNRF24L01()) return;
    Serial.println("📡 NRF spectrum scan (real carrier)");
    activeNRFChannels = 0;
    for (int ch = NRF_MIN_CHANNEL; ch <= NRF_MAX_CHANNEL; ch += NRF_SCAN_STEP) {
        radio.setChannel(ch);
        delayMicroseconds(200);      // reduced from 500
        radio.startListening();
        delayMicroseconds(100);      // reduced from 150
        bool carrier = radio.testCarrier();
        radio.stopListening();
        nrfChannelOccupied[ch] = carrier;
        if (carrier) activeNRFChannels++;
    }
    int totalChannels = (NRF_MAX_CHANNEL - NRF_MIN_CHANNEL + 1);
    rfOccupancyFloat = (activeNRFChannels * 100.0) / totalChannels;
    rfOccupancyPercent = (int)rfOccupancyFloat;
    detectedNRFDevices = activeNRFChannels;
    Serial.printf("NRF: %d active channels, occupancy %.1f%%\n", activeNRFChannels, rfOccupancyFloat);
}

// ========== WIFI CHANNEL ANALYSIS ==========
void analyzeChannels() {
    Serial.println("📶 WiFi scan");
    WiFi.scanDelete();
    delay(100);
    int networks = WiFi.scanNetworks();
    wifiDevices = (networks <= 0) ? 0 : networks;
    if (networks <= 0) {
        rssiValue = -100;
        return;
    }
    int channelCounts[14]={0};
    busiestChannel = 0;
    int busiestCount = 0;
    rssiValue = -100;
    for (int i=0; i<networks; i++) {
        int ch = WiFi.channel(i);
        if (ch>=1 && ch<=13) {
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
    Serial.printf("WiFi: %d devices, RSSI %d dBm, busy ch %d\n", wifiDevices, rssiValue, busiestChannel);
}

// ========== THREAT ANALYSIS ==========
void analyzeThreat() {
    threatScore = 0;
    if (rfOccupancyPercent >= 90) {
        threatScore = 90;
        threatLevel = "CRITICAL";
        threatType = "SPECTRUM_FLOOD";
    } else if (rfOccupancyPercent >= 70) {
        threatScore = 70;
        threatLevel = "HIGH";
        threatType = "HEAVY_INTERFERENCE";
    } else if (rfOccupancyPercent >= 40) {
        threatScore = 40;
        threatLevel = "MEDIUM";
        threatType = "MODERATE_OCCUPANCY";
    } else {
        threatScore = 0;
        threatLevel = "LOW";
        threatType = "NORMAL";
    }
    if (threatLevel == "LOW" && (wifiDevices > 15 || bleDevices > 20)) {
        threatLevel = "MEDIUM";
        threatScore = 30;
        threatType = "DEVICE_CONGESTION";
    }
    Serial.printf("Threat: %s (%s) score %d, occupancy %.1f%%\n", threatLevel.c_str(), threatType.c_str(), threatScore, rfOccupancyFloat);
    if (threatLevel == "HIGH" || threatLevel == "CRITICAL") {
        digitalWrite(RED_LED, HIGH);
        digitalWrite(GREEN_LED, LOW);
        tone(BUZZER, 2000);
        showAlertOnLCD(threatType);
    } else {
        digitalWrite(RED_LED, LOW);
        if (monitoringEnabled) digitalWrite(GREEN_LED, HIGH);
        noTone(BUZZER);
    }
}

// ========== SEND TO SERVER ==========
void sendToServer() {
    if (!monitoringEnabled) return;
    ensureWiFi();
    if (WiFi.status() != WL_CONNECTED) {
        Serial.println("WiFi not connected, skip upload");
        return;
    }
    HTTPClient http;
    http.begin(SERVER_URL);
    http.addHeader("Content-Type", "application/json");
    StaticJsonDocument<4096> doc;
    doc["device_id"] = DEVICE_ID;
    doc["frequency_mhz"] = 2400;
    doc["signal_strength_dbm"] = rssiValue;
    doc["snr_db"] = rssiValue + 95;
    doc["bandwidth_khz"] = 20;
    doc["frequency_occupancy"] = rfOccupancyFloat;
    doc["signal_type"] = threatType;
    doc["is_interference"] = (threatLevel == "HIGH" || threatLevel == "CRITICAL");
    doc["latitude"] = latitude;
    doc["longitude"] = longitude;
    doc["altitude_meters"] = altitude;
    doc["speed_kmh"] = speed;
    doc["satellites"] = satellites;
    doc["gps_fixed"] = gpsFixed;
    doc["wifi_devices"] = wifiDevices;
    doc["ble_devices"] = bleDevices;
    doc["nrf_devices_detected"] = detectedNRFDevices;
    doc["interference_score"] = threatScore;
    doc["threat_level"] = threatLevel;
    doc["threat_score"] = threatScore;
    doc["busiest_channel"] = busiestChannel;
    doc["strongest_ssid"] = strongestSSID;
    doc["strongest_mac"] = strongestMAC;
    doc["rf_density"] = (rfOccupancyPercent >= 70 ? "HIGH" : (rfOccupancyPercent >= 40 ? "MEDIUM" : "LOW"));
    doc["rf_occupancy_percent"] = rfOccupancyFloat;
    doc["estimated_distance"] = 0;
    doc["temperature"] = temperature;
    doc["humidity"] = humidity;
    doc["nrf_max_signal_dbm"] = -100;
    doc["nrf_max_channel_mhz"] = 0;
    doc["nrf_avg_noise_dbm"] = -100;
    JsonArray occArray = doc.createNestedArray("channel_occupancy");
    for (int i=0; i<=125; i++) occArray.add(nrfChannelOccupied[i] ? 1 : 0);
    String json;
    serializeJson(doc, json);
    int httpCode = http.POST(json);
    if (httpCode > 0) Serial.printf("✅ Data sent (HTTP %d)\n", httpCode);
    else Serial.printf("❌ HTTP error: %d\n", httpCode);
    http.end();
}

void printStatus() {
    Serial.println("\n================================================");
    Serial.printf("📊 RF Occupancy: %.1f%% | Threat: %s\n", rfOccupancyFloat, threatLevel.c_str());
    Serial.printf("WiFi: %d, BLE: %d, Active NRF channels: %d\n", wifiDevices, bleDevices, activeNRFChannels);
    Serial.printf("GPS: %s (sats=%d)\n", gpsFixed?"FIXED":"WAITING", satellites);
    Serial.printf("Temp: %.1fC Hum: %.1f%%\n", temperature, humidity);
    Serial.println("================================================\n");
}

void setup() {
    Serial.begin(115200);
    delay(1000);
    Serial.println("\n=== SPECTRUM MONITOR (REAL DATA) ===\n");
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
    digitalWrite(GREEN_LED, HIGH);
    Serial.println("System ready. Press button to start/stop.\n");
  lcd.clear(); 
lcd.setCursor(0,0); lcd.print(" System Ready! ");
lcd.setCursor(0,1); lcd.print(" Press Button  ");

// Wait for button press to start monitoring
Serial.println("Waiting for button press to start monitoring...");
while (digitalRead(BUTTON_START) == HIGH) {
    delay(100);   // wait 100ms, then check again
}
// Button pressed – now start monitoring
Serial.println("Button pressed – starting monitoring.");
lcd.clear();
lcd.setCursor(0,0); lcd.print(" Monitoring ON ");
delay(1000);
lcd.clear();
}
void loop() {
    handleButton();
    readGPS();
    updateLCD();
    if (!monitoringEnabled) { delay(50); return; }
    unsigned long now = millis();
    if (now - lastWiFiCheck > WIFI_INTERVAL) { ensureWiFi(); lastWiFiCheck = now; }
    if (now - lastSensor > SENSOR_INTERVAL) { readSensors(); lastSensor = now; }
    if (now - lastBLE > BLE_INTERVAL) { scanBLE(); lastBLE = now; }
    if (now - lastNRFScan > NRF_INTERVAL) { scanNRFSpectrum(); lastNRFScan = now; }
    if (now - lastScan > SCAN_INTERVAL) { analyzeChannels(); analyzeThreat(); lastScan = now; }
    if (now - lastServer > SERVER_INTERVAL) { sendToServer(); lastServer = now; }
    if (now - lastDebug > 5000) { printStatus(); lastDebug = now; }
    delay(1);   // minimal delay to let other tasks run – was 10
}