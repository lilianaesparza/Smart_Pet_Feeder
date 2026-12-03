# AI-Powered Smart Pet Feeding and Health Monitoring

## EE 470 - Introduction to the Internet of Things

Sonoma State University

Fall 2026

## Project Overview

This project is an IoT-based pet feeding monitoring
system that measures food consumption and feeding
duration using an ESP8266, a modified digital scale,
an HX711 amplifier, and an IR proximity sensor.

The system detects when a pet approaches its food
bowl and measures the amount of food consumed.
Feeding events are transmitted to a MySQL database
using HTTPS POST requests.

A webpage displays feeding statistics and graphs.
The Google Gemini API analyzes recent feeding
records and identifies unusual feeding behavior.

## Hardware Components

- NodeMCU ESP8266
- Mainstays digital scale
- HX711 24-bit ADC module
- IR obstacle avoidance sensor
- SSD1306 I2C OLED display
- REFILL pushbutton
- Red warning LED
- Five 100k ohm resistors
- One 10k ohm resistor
- One 330 ohm resistor
- Breadboard and jumper wires
- Regulated 5V battery supply (planned)
- Physical ON/OFF switch (planned)

## Hardware Connections

| Component | Pin | ESP8266 |
|---|---|---|
| HX711 | VCC | 3V3 |
| HX711 | GND | GND |
| HX711 | DT | D5 |
| HX711 | SCK | D6 |
| IR Sensor | VCC | 5V |
| IR Sensor | GND | GND |
| IR Sensor | OUT | D7 through voltage divider |
| OLED | VCC | 3V3 |
| OLED | GND | GND |
| OLED | SCL | D1 |
| OLED | SDA | D2 |
| REFILL Button | Signal | D0 |
| REFILL Button | Ground | GND |
| Red LED | Anode | D8 through 330 ohm resistor |
| Red LED | Cathode | GND |

The REFILL button requires an external 10k ohm
pull-up resistor connected between D0 and 3V3.

The IR sensor voltage divider consists of two
100k ohm resistors above the signal junction
and three 100k ohm resistors below the junction.

## Load Cell Connections

| Wire | HX711 |
|---|---|
| Red | E+ |
| Black | E- |
| White | A+ |
| Blue | A- |

## Software and Technologies

- Visual Studio Code
- PlatformIO
- Arduino Framework
- C++
- PHP
- MySQL
- HTML
- CSS
- JavaScript
- Chart.js
- JSON
- HTTPS
- Google Gemini API
- EasyEDA

## System Operation

1. The HX711 measures the weight of the food.
2. The IR sensor detects the presence of a pet.
3. The ESP8266 records the starting food weight
   and feeding duration.
4. When the pet leaves, the system calculates
   the amount of food consumed.
5. Feeding events are added to a transmission queue.
6. The ESP8266 sends the event to the PHP server.
7. The PHP server stores the event in MySQL.
8. The webpage displays feeding graphs and statistics.
9. Gemini analyzes recent feeding behavior.

## Event Codes

| Code | Event | Duration | ATE_g |
|---|---|---|---|
| -1 | REFILL | -1 | Current food weight |
| +1 | ATE | Feeding duration | Food consumed |

Example JSON payload:

    {
        "duration_s": 45,
        "ATE_g": 25,
        "code": 1
    }

The HTTP request also contains a device authentication
token and a unique event identifier in its headers.

The event identifier prevents duplicate database
records when an event is retransmitted.

## System Parameters

| Parameter | Value |
|---|---|
| Calibration factor | 1431.44 |
| Empty food threshold | 10 g |
| LED OFF threshold | 12 g |
| Minimum consumption | 1 g |
| Feeding inactivity timeout | 3 seconds |
| Button debounce | 50 ms |
| OLED event display duration | 3 seconds |
| Transmission retry interval | 10 seconds |
| Wi-Fi retry interval | 15 seconds |
| Event queue capacity | 20 |
| Serial Monitor baud rate | 115200 |

## Gemini API

The PHP server retrieves the last 20 valid ATE
records from the MySQL database.

Gemini compares the latest feeding event with
previous feeding averages and identifies normal
or unusual feeding behavior.

Model: gemini-3.1-flash-lite

Generation parameters:

- Temperature: 0.2
- Maximum output tokens: 1024
- Response format: text/plain

The API key is stored in a private PHP configuration
file outside the public_html directory.

## Project Setup

### ESP8266

1. Open the project in Visual Studio Code.
2. Install the PlatformIO extension.
3. Copy include/secrets.example.h to include/secrets.h.
4. Enter the Wi-Fi credentials and device token.
5. Connect the hardware according to the schematic.
6. Build and upload the program.
7. Keep the empty food bowl on the scale during startup.
8. Open Serial Monitor at 115200 baud.

### Database

1. Create a MySQL database and database user.
2. Open phpMyAdmin.
3. Execute database/database.sql.

### Website

1. Upload receive_feeding.php, pet_dashboard.php,
   and analyze_feeding.php to public_html.
2. Copy pet_config.example.php to pet_config.php.
3. Place pet_config.php outside public_html.
4. Enter the database credentials, Gemini API key,
   and device authentication token.
5. Open pet_dashboard.php in a web browser.

The device token must match the token in secrets.h.

## Website

https://snow-squirrel-383242.hostingersite.com/pet_dashboard.php

## Testing Status

The scale, IR sensor, OLED, REFILL button,
ATE event detection, and warning LED were
tested individually and together before
adding network communication.

The database, PHP receiver, website, Gemini
analysis, and server-side duplicate prevention
were tested using simulated feeding records.

The integrated ESP8266 network code compiled
successfully. Complete hardware-to-server
testing is still pending.

## Current Limitations

- The scale requires an empty bowl during startup
  for automatic tare.
- Pending events are stored in RAM and are lost
  during power interruption.
- HTTPS certificate verification is disabled in
  the prototype firmware and must be implemented
  before secure deployment.
- The IR voltage divider has limited HIGH signal
  margin.
- The Gemini analysis endpoint is publicly
  accessible and does not implement rate limiting.
- Battery operation and the physical power
  switch still require verification.

## Documentation

The documentation folder contains the circuit
schematic, software flowchart, database screenshots,
and webpage screenshots.

## Course

EE 470 - Introduction to the Internet of Things
