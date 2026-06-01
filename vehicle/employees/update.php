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

$assignment_id = (int)($input['assignment_id'] ?? 0);
$role          = strtoupper(trim($input['role'] ?? ''));
$salary        = isset($input['salary_amount']) ? (float)$input['salary_amount'] : null;

/* =========================
   VALIDATIONS
========================= */
if ($assignment_id <= 0) {
    response(false, "Valid assignment_id required", null, 422);
}

if ($role !== '') {
    $allowed_roles = ['FABRICATION','INSTALLATION','HELPER'];
    if (!in_array($role, $allowed_roles)) {
        response(false, "Invalid role value", null, 422);
    }
}

if ($salary !== null && $salary <= 0) {
    response(false, "salary_amount must be greater than 0", null, 422);
}

if ($role === '' && $salary === null) {
    response(false, "Nothing to update", null, 422);
}

/* =========================
   FETCH ASSIGNMENT
========================= */
$stmt = $pdo->prepare("
    SELECT work_id, employee_id, role
    FROM work_employee_assignments
    WHERE id = ?
");
$stmt->execute([$assignment_id]);

$assignment = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$assignment) {
    response(false, "Assignment not found", null, 404);
}

$work_id     = (int)$assignment['work_id'];
$employee_id = (int)$assignment['employee_id'];

/* =========================
   TRANSACTION
========================= */
try {

    $pdo->beginTransaction();

    /* -------------------------
       UPDATE ROLE (optional)
    ------------------------- */
    if ($role !== '') {
        $stmt = $pdo->prepare("
            UPDATE work_employee_assignments
            SET role = ?
            WHERE id = ?
        ");
        $stmt->execute([$role, $assignment_id]);
    }

    /* -------------------------
       UPDATE SALARY (optional)
    ------------------------- */
    if ($salary !== null) {

        // Check if salary row exists
        $stmt = $pdo->prepare("
            SELECT id FROM work_employee_salaries
            WHERE work_id = ? AND employee_id = ?
        ");
        $stmt->execute([$work_id, $employee_id]);

        $salary_row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($salary_row) {
            // Update existing
            $stmt = $pdo->prepare("
                UPDATE work_employee_salaries
                SET salary_amount = ?
                WHERE work_id = ? AND employee_id = ?
            ");
            $stmt->execute([$salary, $work_id, $employee_id]);
        } else {
            // Insert if missing (safety)
            $stmt = $pdo->prepare("
                INSERT INTO work_employee_salaries
                (work_id, employee_id, salary_amount, payment_status, created_at)
                VALUES (?, ?, ?, 'PENDING', NOW())
            ");
            $stmt->execute([$work_id, $employee_id, $salary]);
        }
    }

    $pdo->commit();

    response(true, "Assignment updated successfully", [
        "assignment_id" => $assignment_id,
        "updated_role" => $role ?: $assignment['role'],
        "updated_salary" => $salary
    ]);

} catch (Exception $e) {

    $pdo->rollBack();

    response(false, "Failed to update assignment", [
        "error" => $e->getMessage()
    ], 500);
}