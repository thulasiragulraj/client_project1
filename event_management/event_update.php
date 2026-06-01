<?php
ob_start();

/* =========================
   HEADERS
========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: PUT, POST, OPTIONS");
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
if (!in_array($_SERVER['REQUEST_METHOD'], ['PUT', 'POST'])) {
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
$input = json_decode(file_get_contents("php://input"), true);

$event_id         = (int)($input['event_id'] ?? 0);
$title            = trim($input['title'] ?? '');
$description      = trim($input['description'] ?? '');
$event_type       = strtoupper(trim($input['event_type'] ?? 'OTHER'));
$start_datetime   = trim($input['start_datetime'] ?? '');
$end_datetime     = trim($input['end_datetime'] ?? '');
$all_day          = (int)($input['all_day'] ?? 0);
$priority         = strtoupper(trim($input['priority'] ?? 'MEDIUM'));
$related_module   = strtoupper(trim($input['related_module'] ?? 'NONE'));
$related_id       = (int)($input['related_id'] ?? 0);
$location         = trim($input['location'] ?? '');
$reminder_enabled = (int)($input['reminder_enabled'] ?? 1);
$status           = strtoupper(trim($input['status'] ?? 'PENDING'));
$reminders        = $input['reminders'] ?? [];

/* =========================
   VALIDATIONS
========================= */
$allowed_event_types = [
    'MEETING','FOLLOW_UP','PAYMENT_REMINDER',
    'DELIVERY','MAINTENANCE','PERSONAL','OTHER'
];

$allowed_priority = [
    'LOW','MEDIUM','HIGH','URGENT'
];

$allowed_modules = [
    'NONE','CUSTOMER','INVOICE','WORK','PAYMENT','VEHICLE'
];

$allowed_status = [
    'PENDING','COMPLETED','CANCELLED'
];

$allowed_units = [
    'MINUTES','HOURS','DAYS'
];

if ($event_id <= 0) {
    response(false, "Valid event_id required", null, 422);
}

if ($title === '') {
    response(false, "Title is required", null, 422);
}

if (!$start_datetime || !strtotime($start_datetime)) {
    response(false, "Valid start_datetime required", null, 422);
}

if ($end_datetime && !strtotime($end_datetime)) {
    response(false, "Invalid end_datetime", null, 422);
}

if ($end_datetime && strtotime($end_datetime) < strtotime($start_datetime)) {
    response(false, "end_datetime must be after start_datetime", null, 422);
}

if (!in_array($event_type, $allowed_event_types)) {
    response(false, "Invalid event_type", null, 422);
}

if (!in_array($priority, $allowed_priority)) {
    response(false, "Invalid priority", null, 422);
}

if (!in_array($related_module, $allowed_modules)) {
    response(false, "Invalid related_module", null, 422);
}

if (!in_array($status, $allowed_status)) {
    response(false, "Invalid status", null, 422);
}

if ($related_module !== 'NONE' && $related_id <= 0) {
    response(false, "related_id required when related_module is used", null, 422);
}

try {

    $pdo->beginTransaction();

    /* =========================
       CHECK EVENT EXISTS
    ========================= */
    $stmt = $pdo->prepare("
        SELECT id
        FROM owner_events
        WHERE id = ?
        FOR UPDATE
    ");
    $stmt->execute([$event_id]);

    if (!$stmt->fetch()) {
        throw new Exception("Event not found");
    }

    /* =========================
       UPDATE EVENT
    ========================= */
    $stmt = $pdo->prepare("
        UPDATE owner_events
        SET
            title = ?,
            description = ?,
            event_type = ?,
            start_datetime = ?,
            end_datetime = ?,
            all_day = ?,
            priority = ?,
            related_module = ?,
            related_id = ?,
            location = ?,
            reminder_enabled = ?,
            status = ?,
            updated_by = ?
        WHERE id = ?
    ");

    $stmt->execute([
        $title,
        $description ?: null,
        $event_type,
        $start_datetime,
        $end_datetime ?: null,
        $all_day,
        $priority,
        $related_module,
        $related_id ?: null,
        $location ?: null,
        $reminder_enabled,
        $status,
        $current_user_id,
        $event_id
    ]);

    /* =========================
       REPLACE REMINDERS
    ========================= */
    $stmt = $pdo->prepare("
        DELETE FROM owner_event_reminders
        WHERE event_id = ?
    ");
    $stmt->execute([$event_id]);

    if ($reminder_enabled && !empty($reminders)) {

        foreach ($reminders as $index => $reminder) {

            $value = (int)($reminder['value'] ?? 0);
            $unit  = strtoupper(trim($reminder['unit'] ?? ''));

            if ($value <= 0) {
                throw new Exception("Reminder value must be > 0 at row ".($index+1));
            }

            if (!in_array($unit, $allowed_units)) {
                throw new Exception("Invalid reminder unit at row ".($index+1));
            }

            $eventTime = new DateTime($start_datetime);

            switch ($unit) {
                case 'MINUTES':
                    $eventTime->modify("-{$value} minutes");
                    break;

                case 'HOURS':
                    $eventTime->modify("-{$value} hours");
                    break;

                case 'DAYS':
                    $eventTime->modify("-{$value} days");
                    break;
            }

            $stmt = $pdo->prepare("
                INSERT INTO owner_event_reminders (
                    event_id,
                    remind_before_value,
                    remind_before_unit,
                    reminder_datetime,
                    is_sent
                ) VALUES (
                    ?, ?, ?, ?, 0
                )
            ");

            $stmt->execute([
                $event_id,
                $value,
                $unit,
                $eventTime->format('Y-m-d H:i:s')
            ]);
        }
    }

    $pdo->commit();

    response(true, "Event updated successfully", [
        "event_id" => $event_id,
        "title" => $title,
        "status" => $status,
        "reminder_count" => count($reminders)
    ]);

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    response(false, "Failed to update event", [
        "error" => $e->getMessage()
    ], 500);
}