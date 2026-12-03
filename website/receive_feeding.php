
<?php

header("Content-Type: application/json");
header("Cache-Control: no-store");

require_once __DIR__ . "/../pet_config.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(["error" => "POST required"]);
    exit;
}

// Device authentication
$provided_token = $_SERVER["HTTP_X_DEVICE_TOKEN"] ?? "";

if (!hash_equals($device_token, $provided_token)) {
    http_response_code(401);
    echo json_encode(["error" => "Unauthorized"]);
    exit;
}

// Unique event identifier
$event_uuid = $_SERVER["HTTP_X_EVENT_ID"] ?? "";

if (!preg_match('/^[a-zA-Z0-9_-]{1,64}$/', $event_uuid)) {
    http_response_code(400);
    echo json_encode(["error" => "Invalid event ID"]);
    exit;
}

// Receive JSON data
$data = json_decode(file_get_contents("php://input"), true);

if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(["error" => "Invalid JSON"]);
    exit;
}

$duration = filter_var(
    $data["duration_s"] ?? null,
    FILTER_VALIDATE_INT
);

$ate = $data["ATE_g"] ?? null;

$code = filter_var(
    $data["code"] ?? null,
    FILTER_VALIDATE_INT
);

// Validate feeding event
if (
    $duration === false ||
    !is_numeric($ate) ||
    !is_finite((float)$ate) ||
    $ate < 0 ||
    !in_array($code, [-1, 1], true) ||
    ($code === -1 && $duration !== -1) ||
    ($code === 1 && ($duration <= 0 || $ate <= 0))
) {
    http_response_code(400);
    echo json_encode(["error" => "Invalid event"]);
    exit;
}

try {
    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $pdo->exec("SET time_zone = '+00:00'");

    $stmt = $pdo->prepare(
        "INSERT INTO FeedingEvents
        (duration_s, ATE_g, code, event_uuid)
        VALUES (?, ?, ?, ?)"
    );

    $stmt->execute([
        $duration,
        (float)$ate,
        $code,
        $event_uuid
    ]);

    echo json_encode([
        "success" => true,
        "duplicate" => false,
        "message" => "Feeding event saved"
    ]);

} catch (PDOException $e) {

    if (($e->errorInfo[1] ?? 0) == 1062) {

        echo json_encode([
            "success" => true,
            "duplicate" => true,
            "message" => "Event already recorded"
        ]);

    } else {

        error_log($e->getMessage());

        http_response_code(500);

        echo json_encode([
            "success" => false,
            "error" => "Database operation failed"
        ]);
    }
}
