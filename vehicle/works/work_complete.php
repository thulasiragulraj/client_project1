<?php
ob_start();

/* =========================
   HEADERS
========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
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
require_once("../../config/database.php");
require_once("../../helpers/auth.php");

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
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    response(false, "Invalid request method", null, 405);
}

/* =========================
   ROLE CHECK (DRIVER ONLY)
========================= */
if ($current_user_role !== 'DRIVER') {
    response(false, "Access denied. DRIVER only", null, 403);
}

/* =========================
   INPUT
========================= */
$input = json_decode(file_get_contents("php://input"), true);

if (!$input) {
    response(false, "Invalid JSON input", null, 400);
}

$work_id  = (int)($input['work_id'] ?? 0);
$start_km = (int)($input['start_km'] ?? 0);
$end_km   = (int)($input['end_km'] ?? 0);

/* =========================
   VALIDATIONS
========================= */
if ($work_id <= 0) {
    response(false, "Valid work_id required", null, 422);
}

if ($start_km <= 0 || $end_km <= 0) {
    response(false, "start_km and end_km must be greater than 0", null, 422);
}

if ($end_km <= $start_km) {
    response(false, "end_km must be greater than start_km", null, 422);
}

/* =========================
   FETCH WORK
========================= */
$stmt = $pdo->prepare("SELECT * FROM vehicle_works WHERE id = ?");
$stmt->execute([$work_id]);

$work = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$work) {
    response(false, "Work not found", null, 404);
}

/* =========================
   DRIVER OWNERSHIP CHECK
========================= */
if ($work['driver_id'] != $current_user_id) {
    response(false, "You are not assigned to this work", null, 403);
}

/* =========================
   STATUS CHECK
========================= */
if ($work['status'] === 'COMPLETED') {
    response(false, "Work already completed", null, 409);
}

/* =========================
   CALCULATE ACTUAL KM
========================= */
$actual_km = $end_km - $start_km;

/* =========================
   TRANSACTION
========================= */
try {

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        UPDATE vehicle_works
        SET 
            start_km = ?, 
            end_km = ?, 
            actual_km = ?, 
            status = 'COMPLETED'
        WHERE id = ?
    ");

    $stmt->execute([
        $start_km,
        $end_km,
        $actual_km,
        $work_id
    ]);

    $pdo->commit();

    response(true, "Work completed successfully", [
        "work_id"   => $work_id,
        "start_km"  => $start_km,
        "end_km"    => $end_km,
        "actual_km" => $actual_km,
        "status"    => "COMPLETED"
    ]);

} catch (Exception $e) {

    $pdo->rollBack();

    response(false, "Failed to complete work", [
        "error" => $e->getMessage()
    ], 500);
}