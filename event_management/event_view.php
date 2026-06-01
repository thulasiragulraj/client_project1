<?php
ob_start();

/* =========================
   HEADERS
========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

/* =========================
   PREFLIGHT
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

/* =========================
   DB + AUTH
========================= */
require_once("../config/database.php");
require_once("../helpers/auth.php");

/* =========================
   RESPONSE
========================= */
function response($success, $message, $data = null, $code = 200) {
    http_response_code($code);
    echo json_encode([
        "success" => $success,
        "message" => $message,
        "data" => $data
    ]);
    exit;
}

/* =========================
   METHOD CHECK
========================= */
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    response(false, "Invalid request method", null, 405);
}

/* =========================
   ROLE CHECK
========================= */
if ($current_user_role !== 'OWNER') {
    response(false, "Access denied. OWNER only", null, 403);
}

/* =========================
   INPUT
========================= */
$event_id = (int)($_GET['id'] ?? 0);

if ($event_id <= 0) {
    response(false, "Valid event id required", null, 422);
}

try {

    /* =========================
       FETCH EVENT
    ========================= */
    $stmt = $pdo->prepare("
        SELECT
            oe.*
        FROM owner_events oe
        WHERE oe.id = ?
        LIMIT 1
    ");
    $stmt->execute([$event_id]);

    $event = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$event) {
        response(false, "Event not found", null, 404);
    }

    /* =========================
       FETCH REMINDERS
    ========================= */
    $stmt = $pdo->prepare("
        SELECT
            id,
            remind_before_value,
            remind_before_unit,
            reminder_datetime,
            is_sent,
            sent_at,
            created_at
        FROM owner_event_reminders
        WHERE event_id = ?
        ORDER BY reminder_datetime ASC, id ASC
    ");
    $stmt->execute([$event_id]);

    $reminders = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /* =========================
       REMINDER SUMMARY
    ========================= */
    $total_reminders = count($reminders);
    $sent_count = 0;
    $pending_count = 0;

    foreach ($reminders as $reminder) {
        if ((int)$reminder['is_sent'] === 1) {
            $sent_count++;
        } else {
            $pending_count++;
        }
    }

    response(true, "Event fetched successfully", [
        "event" => $event,
        "reminders" => $reminders,
        "summary" => [
            "total_reminders" => $total_reminders,
            "sent_reminders" => $sent_count,
            "pending_reminders" => $pending_count
        ]
    ]);

} catch (Exception $e) {

    response(false, "Failed to fetch event", [
        "error" => $e->getMessage()
    ], 500);
}