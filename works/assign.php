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

/* ROLE */
if ($current_user_role !== 'OWNER') {
    response(false, "Access denied. OWNER only", null, 403);
}

/* INPUT */
$input = json_decode(file_get_contents("php://input"), true);

if (!$input) {
    response(false, "Invalid JSON", null, 400);
}

$work_id  = $input['work_id'] ?? null;
$staff_id = $input['staff_id'] ?? null;

/* VALIDATIONS */
if (!$work_id || !is_numeric($work_id)) {
    response(false, "Valid work_id required", null, 422);
}

if (!$staff_id || !is_numeric($staff_id)) {
    response(false, "Valid staff_id required", null, 422);
}

/* CHECK WORK */
$stmt = $pdo->prepare("SELECT * FROM works WHERE id=?");
$stmt->execute([$work_id]);
$work = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$work) {
    response(false, "Work not found", null, 404);
}

/* CHECK STAFF */
$stmt = $pdo->prepare("SELECT id,name FROM users WHERE id=? AND role='STAFF'");
$stmt->execute([$staff_id]);
$staff = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$staff) {
    response(false, "Staff not found", null, 404);
}

/* CHECK ALREADY ASSIGNED */
if ($work['assigned_staff_id'] == $staff_id) {
    response(false, "Staff already assigned to this work", null, 409);
}

/* UPDATE */
$stmt = $pdo->prepare("
    UPDATE works 
    SET assigned_staff_id=?, status='ASSIGNED'
    WHERE id=?
");

$stmt->execute([$staff_id, $work_id]);

/* FETCH */
$stmt = $pdo->prepare("
    SELECT w.*, u.name AS staff_name
    FROM works w
    LEFT JOIN users u ON u.id = w.assigned_staff_id
    WHERE w.id=?
");

$stmt->execute([$work_id]);
$data = $stmt->fetch(PDO::FETCH_ASSOC);

response(true, "Staff assigned successfully", $data);