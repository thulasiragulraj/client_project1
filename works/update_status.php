<?php
ob_start();

/* HEADERS */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

/* PREFLIGHT */
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once("../config/database.php");
require_once("../helpers/auth.php");

/* RESPONSE */
function response($success, $message, $data = null, $code = 200) {
    http_response_code($code);
    echo json_encode(compact("success","message","data"));
    exit;
}

/* METHOD */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    response(false, "Invalid request method", null, 405);
}

/* INPUT */
$input = json_decode(file_get_contents("php://input"), true);

if (!$input) {
    response(false, "Invalid JSON", null, 400);
}

$work_id = $input['work_id'] ?? null;
$status  = strtoupper($input['status'] ?? '');

/* VALIDATION */
$allowedStatus = ['PENDING','ASSIGNED','IN_PROGRESS','ON_HOLD','COMPLETED','CANCELLED'];

if (!$work_id || !is_numeric($work_id)) {
    response(false, "Valid work_id required", null, 422);
}

if (!in_array($status, $allowedStatus)) {
    response(false, "Invalid status", null, 422);
}

/* GET WORK */
$stmt = $pdo->prepare("SELECT * FROM works WHERE id=?");
$stmt->execute([$work_id]);
$work = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$work) {
    response(false, "Work not found", null, 404);
}

/* ROLE LOGIC */
if ($current_user_role === 'STAFF') {

    if ($work['assigned_staff_id'] != $current_user_id) {
        response(false, "You can update only your assigned works", null, 403);
    }

}

/* UPDATE */
$stmt = $pdo->prepare("UPDATE works SET status=? WHERE id=?");
$stmt->execute([$status, $work_id]);

/* FETCH */
$stmt = $pdo->prepare("
    SELECT w.*, u.name AS staff_name
    FROM works w
    LEFT JOIN users u ON u.id = w.assigned_staff_id
    WHERE w.id=?
");
$stmt->execute([$work_id]);

$data = $stmt->fetch(PDO::FETCH_ASSOC);

response(true, "Work status updated", $data);