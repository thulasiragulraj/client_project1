<?php
ob_start();

/* ========================= HEADERS ========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: PUT, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

/* ========================= PREFLIGHT ========================= */
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

/* ========================= DB + AUTH ========================= */
require_once("../../config/database.php");
require_once("../../helpers/auth.php");

/* ========================= RESPONSE ========================= */
function response($success, $message, $data = null, $code = 200) {
    http_response_code($code);
    echo json_encode([
        "success" => $success,
        "message" => $message,
        "data"    => $data
    ]);
    exit;
}

/* ========================= METHOD CHECK ========================= */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    response(false, "Invalid request method", null, 405);
}

/* ========================= ROLE CHECK ========================= */
if ($current_user_role !== 'EMPLOYEE') {
    response(false, "Only employees can update status", null, 403);
}

/* ========================= INPUT ========================= */
$input = json_decode(file_get_contents("php://input"), true);

if (!$input) {
    response(false, "Invalid JSON input", null, 400);
}

/* ========================= GET INPUT ========================= */
$work_id = (int)($input['work_id'] ?? 0);
$status  = strtoupper(trim($input['status'] ?? ''));

/* ========================= AUTO EMPLOYEE ========================= */
$employee_id = $current_user_id; // 🔥 from token

/* ========================= VALIDATION ========================= */
if ($work_id <= 0) {
    response(false, "work_id required", null, 422);
}

$allowed_status = ['PENDING', 'IN_PROGRESS', 'COMPLETED'];

if (!in_array($status, $allowed_status)) {
    response(false, "Invalid status. Allowed: PENDING, IN_PROGRESS, COMPLETED", null, 422);
}

/* ========================= CHECK ASSIGNMENT ========================= */
$stmt = $pdo->prepare("
    SELECT id, status
    FROM work_employee_assignments
    WHERE work_id = ? AND employee_id = ?
");
$stmt->execute([$work_id, $employee_id]);

$assignment = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$assignment) {
    response(false, "You are not assigned to this work", null, 403);
}

/* ========================= OPTIONAL RULE ========================= */
// completed -> revert panna allow panna maatiya?
if ($assignment['status'] === 'COMPLETED' && $status !== 'COMPLETED') {
    response(false, "Completed work cannot be changed", null, 409);
}

/* ========================= UPDATE ========================= */
try {

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        UPDATE work_employee_assignments
        SET status = ?
        WHERE work_id = ? AND employee_id = ?
    ");
    $stmt->execute([
        $status,
        $work_id,
        $employee_id
    ]);

    /* ========================= AUTO COMPLETE WORK ========================= */
    if ($status === 'COMPLETED') {

        $stmt = $pdo->prepare("
            SELECT COUNT(*) as pending_count
            FROM work_employee_assignments
            WHERE work_id = ? AND status != 'COMPLETED'
        ");
        $stmt->execute([$work_id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row['pending_count'] == 0) {
            $pdo->prepare("
                UPDATE vehicle_works 
                SET status = 'COMPLETED' 
                WHERE id = ?
            ")->execute([$work_id]);
        }
    }

    $pdo->commit();

    response(true, "Status updated successfully", [
        "work_id"     => $work_id,
        "employee_id" => $employee_id,
        "status"      => $status
    ]);

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    response(false, "Failed to update status", [
        "error" => $e->getMessage()
    ], 500);
}