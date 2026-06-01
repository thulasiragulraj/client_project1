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
   ROLE CHECK (OWNER ONLY)
========================= */
if ($current_user_role !== 'OWNER') {
    response(false, "Access denied. OWNER only", null, 403);
}

/* =========================
   INPUT
========================= */
$input = json_decode(file_get_contents("php://input"), true);

if (!$input) {
    response(false, "Invalid JSON input", null, 400);
}

$work_id      = (int)($input['work_id'] ?? 0);
$employee_id  = (int)($input['employee_id'] ?? 0);
$role         = strtoupper(trim($input['role'] ?? ''));
$salary       = (float)($input['salary_amount'] ?? 0);

/* =========================
   VALIDATIONS
========================= */
if ($work_id <= 0) {
    response(false, "Valid work_id required", null, 422);
}

if ($employee_id <= 0) {
    response(false, "Valid employee_id required", null, 422);
}

$allowed_roles = ['FABRICATION','INSTALLATION','HELPER'];

if (!in_array($role, $allowed_roles)) {
    response(false, "Invalid role value", null, 422);
}

if ($salary <= 0) {
    response(false, "Salary must be greater than 0", null, 422);
}

/* =========================
   CHECK WORK EXISTS
========================= */
$stmt = $pdo->prepare("SELECT id FROM vehicle_works WHERE id = ?");
$stmt->execute([$work_id]);

if (!$stmt->fetch()) {
    response(false, "Work not found", null, 404);
}

/* =========================
   CHECK EMPLOYEE VALID
========================= */
$stmt = $pdo->prepare("
    SELECT id FROM users 
    WHERE id = ? AND role = 'EMPLOYEE' AND status = 'ACTIVE'
");
$stmt->execute([$employee_id]);

if (!$stmt->fetch()) {
    response(false, "Invalid or inactive employee", null, 422);
}

/* =========================
   DUPLICATE CHECK
========================= */
$stmt = $pdo->prepare("
    SELECT id FROM work_employee_assignments
    WHERE work_id = ? AND employee_id = ?
");
$stmt->execute([$work_id, $employee_id]);

if ($stmt->fetch()) {
    response(false, "Employee already assigned to this work", null, 409);
}

/* =========================
   TRANSACTION
========================= */
try {

    $pdo->beginTransaction();

    /* INSERT ASSIGNMENT */
    $stmt = $pdo->prepare("
        INSERT INTO work_employee_assignments
        (work_id, employee_id, role, created_at)
        VALUES (?, ?, ?, NOW())
    ");
    $stmt->execute([$work_id, $employee_id, $role]);

    /* INSERT SALARY */
    $stmt = $pdo->prepare("
        INSERT INTO work_employee_salaries
        (work_id, employee_id, salary_amount, payment_status, created_at)
        VALUES (?, ?, ?, 'PENDING', NOW())
    ");
    $stmt->execute([$work_id, $employee_id, $salary]);

    $pdo->commit();

    response(true, "Employee assigned successfully", [
        "work_id" => $work_id,
        "employee_id" => $employee_id,
        "role" => $role,
        "salary_amount" => $salary
    ], 201);

} catch (Exception $e) {

    $pdo->rollBack();

    response(false, "Failed to assign employee", [
        "error" => $e->getMessage()
    ], 500);
}