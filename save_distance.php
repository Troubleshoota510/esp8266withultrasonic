<?php
// ─────────────────────────────────────────────
//  save_distance.php  –  Ingest API
//  Receives POST from ESP32, writes to DB
//  Place this file in your web server root, e.g.:
//    XAMPP  → C:/xampp/htdocs/arduino-distance/
//    LAMP   → /var/www/html/arduino-distance/
// ─────────────────────────────────────────────

// ── DB config ─────────────────────────────────
define('DB_HOST', 'localhost');
define('DB_NAME', 'arduino_iot');
define('DB_USER', 'root');       // change for production
define('DB_PASS', '');           // change for production

header('Content-Type: application/json');

// Only accept POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

// ── Read + validate input ─────────────────────
$distance  = isset($_POST['distance'])  ? (float)$_POST['distance']       : null;
$device_id = isset($_POST['device_id']) ? trim($_POST['device_id'])        : 'esp32-01';

if ($distance === null || $distance < 0 || $distance > 400) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid or missing distance value (0–400 cm)']);
    exit;
}

// ── Connect & insert ──────────────────────────
try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    // Insert reading
    $stmt = $pdo->prepare(
        "INSERT INTO distance_readings (device_id, distance_cm) VALUES (:device_id, :distance)"
    );
    $stmt->execute([':device_id' => $device_id, ':distance' => $distance]);

    // Update device last_seen
    $pdo->prepare(
        "UPDATE devices SET last_seen = NOW() WHERE device_id = :device_id"
    )->execute([':device_id' => $device_id]);

    echo json_encode(['status' => 'ok', 'id' => $pdo->lastInsertId()]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'DB error: ' . $e->getMessage()]);
}
