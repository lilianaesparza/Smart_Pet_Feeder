
<?php

header("Content-Type: application/json");
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: 0");

require_once __DIR__ . "/../pet_config.php";

try {

    // Connect to MySQL
    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    // Retrieve last 20 valid feeding events
    $stmt = $pdo->query(
        "SELECT timestamp, duration_s, ATE_g
         FROM FeedingEvents
         WHERE code = 1
         AND duration_s > 0
         AND ATE_g > 0
         ORDER BY timestamp DESC, event_id DESC
         LIMIT 20"
    );

    $records = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (count($records) < 2) {

        echo json_encode([
            "analysis" => "Not enough feeding records. At least two feeding events are required."
        ]);

        exit;
    }

    // Separate latest event from previous events
    $latest = array_shift($records);

    $latestDuration = (float)$latest["duration_s"];
    $latestFood = (float)$latest["ATE_g"];
    $latestSpeed = $latestFood / $latestDuration;

    $totalDuration = 0;
    $totalFood = 0;
    $totalSpeed = 0;

    foreach ($records as $record) {

        $duration = (float)$record["duration_s"];
        $food = (float)$record["ATE_g"];

        $totalDuration += $duration;
        $totalFood += $food;
        $totalSpeed += $food / $duration;
    }

    $count = count($records);

    $averageDuration = $totalDuration / $count;
    $averageFood = $totalFood / $count;
    $averageSpeed = $totalSpeed / $count;

    // Prepare Gemini prompt
    $prompt = "
You are a pet feeding behavior monitoring assistant.

Compare the latest feeding event with previous feeding
events and identify unusual changes.

Latest feeding event:
Duration: $latestDuration seconds
Food consumed: $latestFood grams
Eating speed: $latestSpeed g/sec

Previous feeding averages:
Duration: $averageDuration seconds
Food consumed: $averageFood grams
Eating speed: $averageSpeed g/sec

Number of previous events: $count

Previous feeding records:
" . json_encode($records) . "

Explain significant differences in simple language.
Identify whether the latest event appears NORMAL
or UNUSUAL.

Keep the response under 120 words.
Do not provide a medical diagnosis.
End with Status: NORMAL or Status: UNUSUAL.
";

    // Gemini model
    $model = "gemini-3.1-flash-lite";

    $url = "https://generativelanguage.googleapis.com/v1beta/models/"
         . $model . ":generateContent";

    $request = [

        "contents" => [
            [
                "parts" => [
                    ["text" => $prompt]
                ]
            ]
        ],

        "generationConfig" => [
            "temperature" => 0.2,
            "maxOutputTokens" => 1024,
            "responseMimeType" => "text/plain"
        ]
    ];

    // Send HTTPS request to Gemini
    $ch = curl_init($url);

    curl_setopt_array($ch, [

        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,

        CURLOPT_HTTPHEADER => [
            "Content-Type: application/json",
            "x-goog-api-key: " . $gemini_api_key
        ],

        CURLOPT_POSTFIELDS => json_encode($request),
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 30
    ]);

    $response = curl_exec($ch);

    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    curl_close($ch);

    if ($response === false || $httpCode !== 200) {

        error_log("Gemini HTTP status: " . $httpCode);

        throw new Exception("Gemini API unavailable");
    }

    $result = json_decode($response, true);

    $analysis = "";

    foreach (
        $result["candidates"][0]["content"]["parts"] ?? []
        as $part
    ) {

        if (empty($part["thought"])) {
            $analysis .= $part["text"] ?? "";
        }
    }

    if (trim($analysis) === "") {
        throw new Exception("Empty Gemini response");
    }

    echo json_encode([
        "success" => true,
        "analysis" => $analysis
    ]);

} catch (Throwable $e) {

    error_log($e->getMessage());

    http_response_code(500);

    echo json_encode([
        "success" => false,
        "analysis" => "AI analysis is currently unavailable. Please try again."
    ]);
}
