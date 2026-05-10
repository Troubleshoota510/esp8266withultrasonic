// ─────────────────────────────────────────────
//  esp32ultra.ino  –  NodeMCU ESP-12E + HC-SR04
//  Measures distance and POSTs to save_distance.php
//
//  Board manager: "esp8266" by ESP8266 Community
//  Board select : NodeMCU 1.0 (ESP-12E Module)
//  Required lib : ESP8266WiFi (built-in with board)
//                 ESP8266HTTPClient (built-in with board)
// ─────────────────────────────────────────────

#include <ESP8266WiFi.h>
#include <ESP8266HTTPClient.h>
#include <WiFiClient.h>

// ── WiFi credentials ──────────────────────────
const char* SSID     = "STARLINK V3";
const char* PASSWORD = "Kivuhills@2025";

// ── Server (PC must be on same WiFi) ──────────
// Find your PC's local IP: run `ipconfig` (Windows) or `ip a` (Linux/Mac)
const char* SERVER_URL = "http://192.168.1.83/esp32/save_distance.php";

// ── HC-SR04 pins (NodeMCU GPIO numbers) ───────
//  D1 = GPIO5  → TRIG
//  D2 = GPIO4  → ECHO
//  NodeMCU 3.3 V logic is fine for HC-SR04 echo;
//  power the sensor from the VIN (5 V) pin.
#define TRIG_PIN D1   // GPIO5
#define ECHO_PIN D2   // GPIO4

// ── LED pins ──────────────────────────────────
//  Anode (+/long leg) → 220Ω resistor → pin
//  Cathode (−/short leg) → GND
#define LED_GREEN D5  // GPIO14 — CLEAR  (>= 100 cm)
#define LED_BLUE  D6  // GPIO12 — NEAR   (30 – 99 cm)
#define LED_RED   D7  // GPIO13 — CLOSE  (<  30 cm)

// ── Interval between readings (ms) ────────────
#define INTERVAL_MS 3000

// ─────────────────────────────────────────────

WiFiClient wifiClient;

void setLeds(float distance) {
  if (distance < 20) {
    digitalWrite(LED_RED,   HIGH);
    digitalWrite(LED_BLUE,  LOW);
    digitalWrite(LED_GREEN, LOW);
  } else if (distance < 50) {
    digitalWrite(LED_RED,   LOW);
    digitalWrite(LED_BLUE,  HIGH);
    digitalWrite(LED_GREEN, LOW);
  } else {
    digitalWrite(LED_RED,   LOW);
    digitalWrite(LED_BLUE,  LOW);
    digitalWrite(LED_GREEN, HIGH);
  }
}

void setup() {
  Serial.begin(115200);
  pinMode(TRIG_PIN, OUTPUT);
  pinMode(ECHO_PIN, INPUT);

  pinMode(LED_GREEN, OUTPUT);
  pinMode(LED_BLUE,  OUTPUT);
  pinMode(LED_RED,   OUTPUT);
  digitalWrite(LED_GREEN, LOW);
  digitalWrite(LED_BLUE,  LOW);
  digitalWrite(LED_RED,   LOW);

  digitalWrite(TRIG_PIN, LOW);
  delay(100);

  Serial.print("\nConnecting to WiFi");
  WiFi.mode(WIFI_STA);
  WiFi.begin(SSID, PASSWORD);
  while (WiFi.status() != WL_CONNECTED) {
    delay(100);
    Serial.print(".");
  }
  Serial.println("\nConnected! IP: " + WiFi.localIP().toString());
}

float measureDistance() {
  // Send 10 µs trigger pulse
  digitalWrite(TRIG_PIN, LOW);
  delayMicroseconds(2);
  digitalWrite(TRIG_PIN, HIGH);
  delayMicroseconds(10);
  digitalWrite(TRIG_PIN, LOW);

  // Read echo duration; timeout ~30 ms ≈ 5 m max range
  long duration = pulseIn(ECHO_PIN, HIGH, 30000UL);
  if (duration == 0) return -1;  // no echo / out of range

  // Speed of sound = 0.0343 cm/µs, divide by 2 (round trip)
  return (duration * 0.0343f) / 2.0f;
}

void loop() {
  float distance = measureDistance();

  if (distance < 0) {
    Serial.println("Out of range or no echo.");
    digitalWrite(LED_GREEN, LOW);
    digitalWrite(LED_BLUE,  LOW);
    digitalWrite(LED_RED,   LOW);
  } else {
    Serial.print("Distance: ");
    Serial.print(distance, 2);
    Serial.println(" cm");

    setLeds(distance);

    delay(700);

    if (WiFi.status() == WL_CONNECTED) {
      HTTPClient http;
      http.begin(wifiClient, SERVER_URL);   // ESP8266 needs WiFiClient passed in
      http.addHeader("Content-Type", "application/x-www-form-urlencoded");

      String body = "distance=" + String(distance, 2)
                  + "&device_id=nodemcu-01";

      int code = http.POST(body);
      Serial.print("HTTP ");
      Serial.println(code);
      http.end();
    } else {
      Serial.println("WiFi disconnected, skipping POST.");
    }
  }

  delay(INTERVAL_MS);
}
