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
   METHOD / ROLE
========================= */
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    response(false,"Invalid request method",null,405);
}

if ($current_user_role !== 'OWNER') {
    response(false,"Access denied. OWNER only",null,403);
}

/* =========================
   INPUT
========================= */
$mode = strtolower(trim($_GET['mode'] ?? 'today'));
$days = max((int)($_GET['days'] ?? 7),1);

if (!in_array($mode,['today','upcoming'])) {
    response(false,"Invalid mode",null,422);
}

try {

    if ($mode === 'today') {

        $where = "
            DATE(oer.reminder_datetime) = CURDATE()
        ";

    } else {

        $where = "
            DATE(oer.reminder_datetime)
            BETWEEN CURDATE()
            AND DATE_ADD(CURDATE(), INTERVAL ? DAY)
        ";
    }

    $sql = "
        SELECT
            oer.id AS reminder_id,
            oer.reminder_datetime,
            oer.remind_before_value,
            oer.remind_before_unit,
            oer.is_sent,

            oe.id AS event_id,
            oe.title,
            oe.description,
            oe.event_type,
            oe.priority,
            oe.start_datetime,
            oe.end_datetime,
            oe.location,
            oe.related_module,
            oe.related_id,
            oe.status

        FROM owner_event_reminders oer

        INNER JOIN owner_events oe
            ON oe.id = oer.event_id

        WHERE
            $where
            AND oer.is_sent = 0
            AND oe.status = 'PENDING'

        ORDER BY oer.reminder_datetime ASC
    ";

    $stmt = $pdo->prepare($sql);

    if ($mode === 'upcoming') {
        $stmt->execute([$days]);
    } else {
        $stmt->execute();
    }

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    response(true,"Reminders fetched successfully",[
        "mode"=>$mode,
        "days"=>$mode === 'upcoming' ? $days : null,
        "count"=>count($rows),
        "data"=>$rows
    ]);

} catch (Exception $e) {

    response(false,"Failed to fetch reminders",[
        "error"=>$e->getMessage()
    ],500);
}