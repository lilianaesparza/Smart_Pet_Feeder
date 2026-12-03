
#include <Arduino.h>
#include <Wire.h>
#include <Adafruit_GFX.h>
#include <Adafruit_SSD1306.h>
#include <ESP8266WiFi.h>
#include <ESP8266HTTPClient.h>
#include <WiFiClientSecureBearSSL.h>
#include "HX711.h"
#include "secrets.h"

// Pin connections
#define HX711_DOUT D5
#define HX711_SCK D6
#define IR_SENSOR D7
#define REFILL_BUTTON D0
#define RED_LED D8

#define OLED_SDA D2
#define OLED_SCL D1
#define SCREEN_WIDTH 128
#define SCREEN_HEIGHT 64
#define OLED_RESET -1

Adafruit_SSD1306 display(
    SCREEN_WIDTH, SCREEN_HEIGHT, &Wire, OLED_RESET
);

HX711 scale;

// Calibration and thresholds
const float calibration_factor = 1431.44;
const float EMPTY_LED_ON = 10.0;
const float EMPTY_LED_OFF = 12.0;
const float MIN_CONSUMPTION = 1.0;

// Timing settings
const unsigned long SESSION_TIMEOUT = 3000;
const unsigned long DISPLAY_DURATION = 3000;
const unsigned long DEBOUNCE_DELAY = 50;
const unsigned long RETRY_INTERVAL = 10000;
const unsigned long WIFI_RETRY_INTERVAL = 15000;

// System variables
bool oledReady = false;
bool scaleReady = false;
bool foodEmpty = true;
bool weightValid = false;

float currentWeight = 0;
float startingWeight = 0;

// Feeding session variables
bool sessionActive = false;
unsigned long sessionStartTime = 0;
unsigned long lastPresenceTime = 0;

// Button variables
bool lastButtonReading = HIGH;
bool stableButtonState = HIGH;
unsigned long lastDebounceTime = 0;

// OLED variables
unsigned long eventDisplayTime = 0;
bool showingEvent = false;
String eventMessage = "";
float eventWeight = 0;

// Network variables
unsigned long lastWiFiAttempt = 0;
unsigned long lastSendAttempt = 0;
unsigned long eventCounter = 0;
uint32_t bootID;

// Pending event queue
struct FeedingEvent {
    String id;
    int duration;
    float grams;
    int code;
};

const int QUEUE_SIZE = 20;

FeedingEvent eventQueue[QUEUE_SIZE];

int queueHead = 0;
int queueTail = 0;
int queueCount = 0;

// Read weight in grams
bool read_weight(float &weight) {
    if (!scaleReady || !scale.is_ready()) {
        return false;
    }

    float sample = scale.get_units(1);

    if (!weightValid) {
        weight = sample;
    } else {
        weight = currentWeight * 0.7
               + sample * 0.3;
    }

    return true;
}

// Read IR proximity sensor
bool read_presence() {
    return digitalRead(IR_SENSOR) == LOW;
}

// Update OLED
void update_oled(String status, float weight) {
    if (!oledReady) return;

    display.clearDisplay();
    display.setTextSize(1);
    display.setTextColor(SSD1306_WHITE);

    display.setCursor(0, 0);
    display.println("SMART PET FEEDER");

    display.setCursor(0, 15);
    display.println(status);

    display.setCursor(0, 30);

    if (status == "ATE") {
        display.print("Consumed: ");
    } else {
        display.print("Weight: ");
    }

    display.print(weight, 1);
    display.println(" g");

    display.setCursor(0, 48);

    if (WiFi.status() == WL_CONNECTED) {
        display.print("WiFi: Connected");
    } else {
        display.print("WiFi: Offline");
    }

    display.display();
}

// Display event temporarily
void show_event(String message, float weight) {
    eventMessage = message;
    eventWeight = weight;
    eventDisplayTime = millis();
    showingEvent = true;

    update_oled(eventMessage, eventWeight);
}

// Connect and reconnect Wi-Fi
void check_wifi() {
    if (WiFi.status() == WL_CONNECTED) {
        return;
    }

    if (millis() - lastWiFiAttempt >=
        WIFI_RETRY_INTERVAL) {

        lastWiFiAttempt = millis();

        Serial.println("Reconnecting WiFi...");
        WiFi.reconnect();
    }
}

// Generate unique event ID
String generate_event_id() {
    eventCounter++;

    return String(ESP.getChipId(), HEX)
         + "-"
         + String(bootID, HEX)
         + "-"
         + String(eventCounter);
}

// Add event to transmission queue
void queue_event(int duration, float grams, int code) {

    if (queueCount >= QUEUE_SIZE) {
        Serial.println("ERROR: Event queue full");
        return;
    }

    FeedingEvent event;

    event.id = generate_event_id();
    event.duration = duration;
    event.grams = grams;
    event.code = code;

    eventQueue[queueTail] = event;

    queueTail = (queueTail + 1) % QUEUE_SIZE;
    queueCount++;

    Serial.print("Event queued: ");
    Serial.println(event.id);
}

// Send pending event to Hostinger
void send_record() {

    if (queueCount == 0) return;

    if (WiFi.status() != WL_CONNECTED) return;

    if (sessionActive || read_presence()) return;

    if (millis() - lastSendAttempt <
        RETRY_INTERVAL) {
        return;
    }

    lastSendAttempt = millis();

    FeedingEvent &event = eventQueue[queueHead];

    BearSSL::WiFiClientSecure client;

    // Prototype only: certificate validation disabled.
    client.setInsecure();

    HTTPClient https;

    if (!https.begin(client, SERVER_URL)) {
        Serial.println("HTTPS connection failed");
        return;
    }

    https.setTimeout(5000);

    https.addHeader(
        "Content-Type",
        "application/json"
    );

    https.addHeader(
        "X-Device-Token",
        DEVICE_TOKEN
    );

    https.addHeader(
        "X-Event-ID",
        event.id
    );

    String payload = "{";

    payload += "\"duration_s\":";
    payload += String(event.duration);

    payload += ",\"ATE_g\":";
    payload += String(event.grams, 2);

    payload += ",\"code\":";
    payload += String(event.code);

    payload += "}";

    Serial.print("Sending JSON: ");
    Serial.println(payload);

    int httpCode = https.POST(payload);

    Serial.print("HTTP response: ");
    Serial.println(httpCode);

    if (httpCode > 0) {

        String response = https.getString();

        Serial.println(response);

        if (httpCode == 200 &&
            response.indexOf("\"success\":true") >= 0) {

            Serial.println("Event confirmed by server");

            queueHead = (queueHead + 1) % QUEUE_SIZE;
            queueCount--;

        } else {
            Serial.println("Event retained for retry");
        }

    } else {
        Serial.println("Transmission failed. Will retry.");
    }

    https.end();
}

// Handle REFILL event
void handle_refill() {

    if (!weightValid) {
        Serial.println("REFILL ERROR: Scale unavailable");
        return;
    }

    if (sessionActive || read_presence()) {
        Serial.println("REFILL ignored during feeding");
        return;
    }

    float newWeight = max(0.0f, currentWeight);

    Serial.println("----------------------");
    Serial.println("REFILL EVENT");

    Serial.print("Food weight: ");
    Serial.print(newWeight, 2);
    Serial.println(" grams");

    queue_event(-1, newWeight, -1);

    show_event("REFILL", newWeight);
}

// Debounce REFILL button
void check_refill_button() {

    bool reading = digitalRead(REFILL_BUTTON);

    if (reading != lastButtonReading) {
        lastDebounceTime = millis();
    }

    if (millis() - lastDebounceTime >=
        DEBOUNCE_DELAY) {

        if (reading != stableButtonState) {

            stableButtonState = reading;

            if (stableButtonState == LOW) {
                handle_refill();
            }
        }
    }

    lastButtonReading = reading;
}

// Detect feeding sessions
void detect_session() {

    if (!weightValid) return;

    bool petDetected = read_presence();

    unsigned long now = millis();

    if (petDetected) {

        lastPresenceTime = now;

        if (!sessionActive) {

            startingWeight = currentWeight;
            sessionStartTime = now;
            sessionActive = true;

            Serial.println("----------------------");
            Serial.println("FEEDING SESSION STARTED");

            Serial.print("Starting weight: ");
            Serial.println(startingWeight, 2);
        }
    }

    if (sessionActive &&
        !petDetected &&
        now - lastPresenceTime >= SESSION_TIMEOUT) {

        float endingWeight = currentWeight;

        unsigned long duration =
            (lastPresenceTime - sessionStartTime
            + 500) / 1000;

        if (duration == 0) {
            duration = 1;
        }

        float consumed =
            startingWeight - endingWeight;

        Serial.println("----------------------");
        Serial.println("FEEDING SESSION ENDED");

        Serial.print("Duration: ");
        Serial.print(duration);
        Serial.println(" seconds");

        Serial.print("Starting weight: ");
        Serial.println(startingWeight, 2);

        Serial.print("Ending weight: ");
        Serial.println(endingWeight, 2);

        if (consumed >= MIN_CONSUMPTION) {

            Serial.println("ATE EVENT");

            Serial.print("Food consumed: ");
            Serial.print(consumed, 2);
            Serial.println(" grams");

            queue_event(duration, consumed, 1);

            show_event("ATE", consumed);

        } else {

            Serial.println("NO EATING EVENT");

            show_event("NO EATING", 0);
        }

        sessionActive = false;
    }
}

// Empty bowl warning
void check_warning() {

    if (!weightValid) return;

    if (currentWeight <= EMPTY_LED_ON) {
        foodEmpty = true;
    }
    else if (currentWeight >= EMPTY_LED_OFF) {
        foodEmpty = false;
    }

    digitalWrite(
        RED_LED,
        foodEmpty ? HIGH : LOW
    );
}

void setup() {

    Serial.begin(115200);
    delay(1000);

    Serial.println("Smart Pet Feeder Starting");

    bootID = ESP.random();

    pinMode(IR_SENSOR, INPUT);
    pinMode(REFILL_BUTTON, INPUT);
    pinMode(RED_LED, OUTPUT);

    digitalWrite(RED_LED, LOW);

    // Initialize OLED
    Wire.begin(OLED_SDA, OLED_SCL);

    oledReady = display.begin(
        SSD1306_SWITCHCAPVCC, 0x3C
    );

    if (oledReady) {
        update_oled("STARTING...", 0);
        Serial.println("OLED Connected!");
    }

    // Initialize HX711
    scale.begin(HX711_DOUT, HX711_SCK);

    if (scale.wait_ready_timeout(2000)) {

        scaleReady = true;

        scale.set_scale(calibration_factor);

        Serial.println("Keep empty bowl on scale.");
        delay(5000);

        scale.tare(20);

        Serial.println("Scale Ready!");

    } else {
        Serial.println("HX711 not responding!");
    }

    // Connect to Wi-Fi
    WiFi.mode(WIFI_STA);
    WiFi.persistent(false);
    WiFi.setAutoReconnect(true);

    WiFi.begin(WIFI_SSID, WIFI_PASSWORD);

    lastWiFiAttempt = millis();

    Serial.println("Connecting to WiFi...");

    update_oled("MONITORING", 0);
}

void loop() {

    float weight;

    if (read_weight(weight)) {
        currentWeight = weight;
        weightValid = true;
    }

    // Hardware functions
    check_refill_button();
    detect_session();
    check_warning();

    // Network functions
    check_wifi();
    send_record();

    // Serial Monitor and OLED
    static unsigned long lastDisplayUpdate = 0;

    if (millis() - lastDisplayUpdate >= 1000) {

        lastDisplayUpdate = millis();

        if (weightValid) {
            Serial.print("Weight: ");
            Serial.print(currentWeight, 2);
            Serial.println(" grams");
        }

        if (read_presence()) {
            Serial.println("Pet detected!");
        } else {
            Serial.println("No pet detected");
        }

        if (showingEvent &&
            millis() - eventDisplayTime >=
            DISPLAY_DURATION) {

            showingEvent = false;
        }

        if (showingEvent) {
            update_oled(eventMessage, eventWeight);
        }
        else if (foodEmpty) {
            update_oled("NO FOOD", currentWeight);
        }
        else if (read_presence()) {
            update_oled("PET DETECTED", currentWeight);
        }
        else {
            update_oled("MONITORING", currentWeight);
        }
    }

    delay(20);
}
