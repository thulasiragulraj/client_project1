<?php
ob_start();

/* ========================= HEADERS ========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: PUT, POST, OPTIONS");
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
        "data" => $data
    ]);
    exit;
}

/* ========================= METHOD ========================= */
if (!in_array($_SERVER['REQUEST_METHOD'], ['PUT', 'POST'])) {
    response(false, "Invalid request method", null, 405);
}

/* ========================= ROLE CHECK ========================= */
if ($current_user_role !== 'OWNER') {
    response(false, "Access denied. OWNER only", null, 403);
}

/* ========================= INPUT ========================= */
$input = json_decode(file_get_contents("php://input"), true);

if (!$input) {
    response(false, "Invalid JSON input", null, 400);
}

$salary_id  = (int)($input['salary_id'] ?? 0);
$base_salary = isset($input['base_salary']) ? (float)$input['base_salary'] : null;
$payment_status = $input['payment_status'] ?? null;

/* ========================= VALIDATION ========================= */
if ($salary_id <= 0) {
    response(false, "Valid salary_id required", null, 422);
}

if ($base_salary !== null && $base_salary <= 0) {
    response(false, "base_salary must be greater than 0", null, 422);
}

if ($payment_status !== null && !in_array($payment_status, ['PENDING', 'PAID'])) {
    response(false, "Invalid payment_status", null, 422);
}

/* ========================= FETCH EXISTING ========================= */
$stmt = $pdo->prepare("
    SELECT work_id, driver_id, base_salary 
    FROM driver_work_salaries 
    WHERE id = ?
");
$stmt->execute([$salary_id]);

$salary = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$salary) {
    response(false, "Salary record not found", null, 404);
}

$work_id  = (int)$salary['work_id'];
$driver_id = (int)$salary['driver_id'];
$current_base_salary = (float)$salary['base_salary'];

/* ========================= GET EXPENSES ========================= */
$stmt = $pdo->prepare("
    SELECT SUM(amount) 
    FROM driver_work_expenses 
    WHERE work_id = ?
");
$stmt->execute([$work_id]);

$total_expenses = (float)($stmt->fetchColumn() ?? 0);

/* ========================= CALCULATION ========================= */
$new_base_salary = $base_salary !== null ? $base_salary : $current_base_salary;
$total_salary = $new_base_salary + $total_expenses;

/* ========================= BUILD UPDATE ========================= */
$fields = [];
$params = [];

/* base_salary + total recalculation */
if ($base_salary !== null) {
    $fields[] = "base_salary = ?";
    $params[] = $new_base_salary;

    $fields[] = "total_expenses = ?";
    $params[] = $total_expenses;

    $fields[] = "total_salary = ?";
    $params[] = $total_salary;
}

/* payment_status update */
if ($payment_status !== null) {
    $fields[] = "payment_status = ?";
    $params[] = $payment_status;
}

/* Nothing to update */
if (empty($fields)) {
    response(false, "No fields to update", null, 400);
}

/* ========================= EXECUTE ========================= */
try {

    $pdo->beginTransaction();

    $sql = "
        UPDATE driver_work_salaries
        SET " . implode(", ", $fields) . "
        WHERE id = ?
    ";

    $params[] = $salary_id;

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $pdo->commit();

    response(true, "Salary updated successfully", [
        "salary_id" => $salary_id,
        "driver_id" => $driver_id,
        "base_salary" => $new_base_salary,
        "total_expenses" => $total_expenses,
        "total_salary" => $total_salary,
        "payment_status" => $payment_status ?? "UNCHANGED"
    ]);

} catch (Exception $e) {

    $pdo->rollBack();

    response(false, "Failed to update salary", [
        "error" => $e->getMessage()
    ], 500);
}