<?php
ob_start();

/* ========================= HEADERS ========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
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
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    response(false, "Invalid request method", null, 405);
}

/* ========================= ROLE ========================= */
if ($current_user_role !== 'OWNER') {
    response(false, "Access denied. OWNER only", null, 403);
}

/* ========================= INPUT ========================= */
$input = json_decode(file_get_contents("php://input"), true);

if (!$input) {
    response(false, "Invalid JSON input", null, 400);
}

$work_id     = (int)($input['work_id'] ?? 0);
$base_salary = (float)($input['base_salary'] ?? 0);

/* ========================= VALIDATION ========================= */
if ($work_id <= 0) {
    response(false, "Valid work_id required", null, 422);
}

if ($base_salary <= 0) {
    response(false, "base_salary must be greater than 0", null, 422);
}

/* ========================= GET DRIVER ========================= */
$stmt = $pdo->prepare("
    SELECT driver_id FROM vehicle_works WHERE id = ?
");
$stmt->execute([$work_id]);

$work = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$work) {
    response(false, "Work not found", null, 404);
}

$driver_id = (int)$work['driver_id'];

/* ========================= DUPLICATE CHECK ========================= */
$stmt = $pdo->prepare("
    SELECT id FROM driver_work_salaries WHERE work_id = ?
");
$stmt->execute([$work_id]);

if ($stmt->fetch()) {
    response(false, "Salary already exists for this work", null, 409);
}

/* ========================= GET EXPENSE ========================= */
$stmt = $pdo->prepare("
    SELECT SUM(amount) FROM driver_work_expenses
    WHERE work_id = ?
");
$stmt->execute([$work_id]);

$total_expenses = (float)($stmt->fetchColumn() ?? 0);

/* ========================= CALCULATION ========================= */
$total_salary = $base_salary + $total_expenses;

/* ========================= TRANSACTION ========================= */
try {

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        INSERT INTO driver_work_salaries
        (work_id, driver_id, base_salary, total_expenses, total_salary, payment_status, created_at)
        VALUES (?, ?, ?, ?, ?, 'PENDING', NOW())
    ");

    $stmt->execute([
        $work_id,
        $driver_id,
        $base_salary,
        $total_expenses,
        $total_salary
    ]);

    $salary_id = $pdo->lastInsertId();

    $pdo->commit();

    response(true, "Salary created successfully", [
        "salary_id" => $salary_id,
        "driver_id" => $driver_id,
        "base_salary" => $base_salary,
        "total_expenses" => $total_expenses,
        "total_salary" => $total_salary
    ], 201);

} catch (Exception $e) {

    $pdo->rollBack();

    response(false, "Failed to create salary", [
        "error" => $e->getMessage()
    ], 500);
}