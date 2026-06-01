<?php
ob_start();

/* =========================
   TIMEZONE
========================= */
date_default_timezone_set('Asia/Kolkata');

/* =========================
   HEADERS
========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, PATCH, OPTIONS");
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
function response($success,$message,$data=null,$code=200){
    http_response_code($code);

    echo json_encode([
        "success"=>$success,
        "message"=>$message,
        "data"=>$data
    ]);

    exit;
}

/* =========================
   METHOD CHECK
========================= */
if (!in_array($_SERVER['REQUEST_METHOD'], ['POST','PATCH'])) {
    response(false,"Invalid request method",null,405);
}

/* =========================
   ROLE CHECK
========================= */
if ($current_user_role !== 'OWNER') {
    response(false,"Access denied. OWNER only",null,403);
}

/* =========================
   INPUT
========================= */
$input = json_decode(file_get_contents("php://input"), true);

$event_id = (int)($input['event_id'] ?? 0);

if ($event_id <= 0) {
    response(false,"Valid event_id required",null,422);
}

try {

    $pdo->beginTransaction();

    /* =========================
       LOCK EVENT
    ========================= */
    $stmt = $pdo->prepare("
        SELECT
            id,
            title,
            status,
            start_datetime,
            end_datetime
        FROM owner_events
        WHERE id = ?
        FOR UPDATE
    ");
    $stmt->execute([$event_id]);

    $event = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$event) {
        throw new Exception("Event not found");
    }

    if ($event['status'] === 'COMPLETED') {
        throw new Exception("Event already completed");
    }

    if ($event['status'] === 'CANCELLED') {
        throw new Exception("Cancelled event cannot be completed");
    }

    /* =========================
       TIME VALIDATION
    ========================= */
    $now = new DateTime('now');

    $eventCompletionTime = !empty($event['end_datetime'])
        ? new DateTime($event['end_datetime'])
        : new DateTime($event['start_datetime']);

    if ($now < $eventCompletionTime) {
        throw new Exception(
            "Event cannot be completed before scheduled time ends"
        );
    }

    /* =========================
       COMPLETE EVENT
    ========================= */
    $stmt = $pdo->prepare("
        UPDATE owner_events
        SET
            status = 'COMPLETED',
            completed_at = NOW(),
            updated_by = ?
        WHERE id = ?
    ");

    $stmt->execute([
        $current_user_id,
        $event_id
    ]);

    /* =========================
       CLOSE REMINDERS
    ========================= */
    $stmt = $pdo->prepare("
        UPDATE owner_event_reminders
        SET
            is_sent = 1,
            sent_at = NOW()
        WHERE event_id = ?
        AND is_sent = 0
    ");

    $stmt->execute([$event_id]);

    $pdo->commit();

    response(true,"Event marked as completed successfully",[
        "event_id" => $event_id,
        "title" => $event['title'],
        "status" => "COMPLETED",
        "completed_at" => date('Y-m-d H:i:s')
    ]);

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    response(false,"Failed to complete event",[
        "error" => $e->getMessage()
    ],500);
}