
<?php

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: 0");

require_once __DIR__ . "/../pet_config.php";

date_default_timezone_set("America/Los_Angeles");

try {
    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $pdo->exec("SET time_zone = '+00:00'");

    $stmt = $pdo->query(
        "SELECT * FROM FeedingEvents
         WHERE code = 1
         ORDER BY timestamp ASC, event_id ASC"
    );

    $events = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit("Database connection unavailable.");
}

$today = date("Y-m-d");
$weekStart = date("Y-m-d", strtotime("-6 days"));

$totalToday = 0;
$durationToday = 0;
$weeklyTotal = 0;
$weeklyDuration = 0;

$labels = [];
$consumption = [];
$durations = [];

foreach ($events as $event) {

    $time = new DateTime(
        $event["timestamp"],
        new DateTimeZone("UTC")
    );

    $time->setTimezone(
        new DateTimeZone("America/Los_Angeles")
    );

    $eventDate = $time->format("Y-m-d");

    $grams = (float)$event["ATE_g"];
    $seconds = (int)$event["duration_s"];

    if ($eventDate === $today) {
        $totalToday += $grams;
        $durationToday += $seconds;

        $labels[] = $time->format("H:i:s");
        $consumption[] = $grams;
        $durations[] = $seconds;
    }

    if ($eventDate >= $weekStart &&
        $eventDate <= $today) {

        $weeklyTotal += $grams;
        $weeklyDuration += $seconds;
    }
}

$speedToday = $durationToday > 0
    ? $totalToday / $durationToday : 0;

$averageDaily = $weeklyTotal / 7;

$averageSpeed = $weeklyDuration > 0
    ? $weeklyTotal / $weeklyDuration : 0;

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Smart Pet Feeding Monitor</title>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.8/dist/chart.umd.min.js"></script>

<style>

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: Arial, sans-serif;
    background: #f1f5f9;
    color: #1e293b;
}

header {
    background: #173d3b;
    color: white;
    padding: 35px 20px;
    text-align: center;
}

header h1 {
    margin: 0 0 10px;
}

header p {
    color: #cbdedb;
    margin: 0;
}

.container {
    max-width: 1100px;
    margin: 25px auto;
    padding: 0 20px;
}

.stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 15px;
    margin-bottom: 25px;
}

.card {
    background: white;
    padding: 22px;
    border-radius: 12px;
    box-shadow: 0 3px 12px #0000000a;
    margin-bottom: 20px;
}

.stat-label {
    color: #64748b;
    font-size: 14px;
}

.stat-value {
    font-size: 28px;
    font-weight: bold;
    color: #173d3b;
    margin-top: 12px;
}

.unit {
    font-size: 13px;
    color: #64748b;
}

h2 {
    font-size: 19px;
    margin-top: 0;
}

.chart-container {
    height: 300px;
}

button {
    background: #287d75;
    color: white;
    border: none;
    padding: 12px 20px;
    border-radius: 7px;
    cursor: pointer;
    font-size: 14px;
}

button:hover {
    background: #1c625c;
}

.analysis {
    background: #f1f5f9;
    padding: 20px;
    border-radius: 8px;
    margin-top: 15px;
    line-height: 1.6;
}

.toolbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
}

footer {
    text-align: center;
    color: #64748b;
    padding: 25px;
    font-size: 13px;
}

@media (max-width: 800px) {
    .stats {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media (max-width: 450px) {
    .stats {
        grid-template-columns: 1fr;
    }
}

</style>

</head>

<body>

<header>
    <h1>Smart Pet Feeding Monitor</h1>
    <p>AI-Powered Feeding & Health Monitoring</p>
</header>

<div class="container">

    <div class="toolbar">

        <span>
            <?php echo date("F j, Y"); ?>
        </span>

        <button onclick="location.reload()">
            Refresh Data
        </button>

    </div>

    <div class="stats">

        <div class="card">

            <div class="stat-label">
                Total Consumption Today
            </div>

            <div class="stat-value">
                <?= number_format($totalToday, 1) ?>
                <span class="unit">g</span>
            </div>

        </div>

        <div class="card">

            <div class="stat-label">
                Consumption Speed Today
            </div>

            <div class="stat-value">
                <?= number_format($speedToday, 2) ?>
                <span class="unit">g/sec</span>
            </div>

        </div>

        <div class="card">

            <div class="stat-label">
                Average Daily Consumption (7 Days)
            </div>

            <div class="stat-value">
                <?= number_format($averageDaily, 1) ?>
                <span class="unit">g/day</span>
            </div>

        </div>

        <div class="card">

            <div class="stat-label">
                Average Consumption Speed (7 Days)
            </div>

            <div class="stat-value">
                <?= number_format($averageSpeed, 2) ?>
                <span class="unit">g/sec</span>
            </div>

        </div>

    </div>

    <div class="card">

        <h2>Food Consumed Over Time</h2>

        <div class="chart-container">
            <canvas id="foodChart"></canvas>
        </div>

    </div>

    <div class="card">

        <h2>Feeding Duration Over Time</h2>

        <div class="chart-container">
            <canvas id="durationChart"></canvas>
        </div>

    </div>

    <div class="card">

        <h2>Gemini AI Feeding Analysis</h2>

        <button onclick="analyzeFeeding()">
            Analyze
        </button>

        <div class="analysis" id="analysisResult">
            Click Analyze to review your pet's
            recent feeding behavior.
        </div>

    </div>

</div>

<footer>
    EE 470 | Introduction to the Internet of Things
    | Smart Pet Feeding System
</footer>

<script>

const labels = <?= json_encode($labels) ?>;
const foodData = <?= json_encode($consumption) ?>;
const durationData = <?= json_encode($durations) ?>;

function createChart(id, data, label, color, unit) {

    new Chart(document.getElementById(id), {

        type: "bar",

        data: {
            labels: labels,

            datasets: [{
                label: label,
                data: data,
                backgroundColor: color,
                borderRadius: 5,
                maxBarThickness: 50
            }]
        },

        options: {
            responsive: true,
            maintainAspectRatio: false,

            scales: {

                x: {
                    title: {
                        display: true,
                        text: "Time of Day"
                    }
                },

                y: {
                    beginAtZero: true,

                    title: {
                        display: true,
                        text: unit
                    }
                }
            },

            plugins: {
                legend: {
                    display: false
                }
            }
        }
    });
}

createChart(
    "foodChart",
    foodData,
    "Food Consumed",
    "#287d75",
    "Food Consumed (g)"
);

createChart(
    "durationChart",
    durationData,
    "Feeding Duration",
    "#5485b5",
    "Duration (seconds)"
);

async function analyzeFeeding() {

    const result = document.getElementById("analysisResult");

    result.textContent = "Analyzing feeding behavior...";
    result.style.whiteSpace = "pre-wrap";

    try {

        const response = await fetch("analyze_feeding.php", {
            cache: "no-store"
        });

        if (!response.ok) {
            throw new Error("Analysis unavailable");
        }

        const data = await response.json();

        result.textContent = data.analysis ||
            "AI analysis is currently unavailable. Please try again.";

    } catch (error) {

        result.textContent =
            "AI analysis is currently unavailable. Please try again.";
    }
}

</script>

</body>
</html>
