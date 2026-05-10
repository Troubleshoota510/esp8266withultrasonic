<?php
// ─────────────────────────────────────────────
//  load_distance.php  –  Data API
//  Returns JSON distance readings for the dashboard
//
//  Query params (all optional):
//    ?limit=50              rows to return  (default 50, max 500)
//    ?device_id=esp32-01    filter by device
//    ?from=2024-01-01       start datetime  (YYYY-MM-DD or YYYY-MM-DD HH:MM:SS)
//    ?to=2024-12-31         end datetime
//    ?stats=1               include min/max/avg summary
// ─────────────────────────────────────────────

define('DB_HOST', 'localhost');
define('DB_NAME', 'arduino_iot');
define('DB_USER', 'root');
define('DB_PASS', '');

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *'); // allow dashboard on same server

// ── Parse query params ────────────────────────
$limit     = min(500, max(1, (int)($_GET['limit']     ?? 50)));
$device_id = trim($_GET['device_id'] ?? '');
$from      = trim($_GET['from']      ?? '');
$to        = trim($_GET['to']        ?? '');
$wantStats = !empty($_GET['stats']);

// ── Build WHERE clause ────────────────────────
$where  = [];
$params = [];

if ($device_id) {
    $where[]              = 'device_id = :device_id';
    $params[':device_id'] = $device_id;
}
if ($from) {
    $where[]    = 'recorded_at >= :from';
    $params[':from'] = $from;
}
if ($to) {
    $where[]  = 'recorded_at <= :to';
    $params[':to'] = $to;
}

$whereSQL = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// ── Connect ───────────────────────────────────
try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    // Fetch readings
    $stmt = $pdo->prepare(
        "SELECT id, device_id, distance_cm, recorded_at
         FROM distance_readings
         $whereSQL
         ORDER BY recorded_at DESC
         LIMIT :limit"
    );
    foreach ($params as $k => $v) $stmt->bindValue($k, $v);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();
    $readings = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $response = ['readings' => $readings];

    // Optional stats block
    if ($wantStats && count($readings)) {
        $s = $pdo->prepare(
            "SELECT
               COUNT(*)       AS total,
               MIN(distance_cm) AS min_cm,
               MAX(distance_cm) AS max_cm,
               AVG(distance_cm) AS avg_cm,
               MIN(recorded_at) AS oldest,
               MAX(recorded_at) AS newest
             FROM distance_readings $whereSQL"
        );
        foreach ($params as $k => $v) $s->bindValue($k, $v);
        $s->execute();
        $response['stats'] = $s->fetch(PDO::FETCH_ASSOC);
    }

    echo json_encode($response);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
