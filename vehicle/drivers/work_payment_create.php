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

/* ========================= ROLE CHECK ========================= */
if ($current_user_role !== 'OWNER') {
    response(false, "Access denied. OWNER only", null, 403);
}

/* ========================= INPUT ========================= */
$input = json_decode(file_get_contents("php://input"), true);

if (!$input) {
    response(false, "Invalid JSON input", null, 400);
}

$salary_id      = (int)($input['salary_id'] ?? 0);
$amount_paid    = (float)($input['amount_paid'] ?? 0);
$payment_method = trim($input['payment_method'] ?? 'CASH');
$notes          = trim($input['notes'] ?? '');

/* ========================= VALIDATION ========================= */
if ($salary_id <= 0) {
    response(false, "Valid salary_id required", null, 422);
}

if ($amount_paid <= 0) {
    response(false, "amount_paid must be greater than 0", null, 422);
}

/* ========================= TRANSACTION START ========================= */
try {

    $pdo->beginTransaction();

    /* ========================= LOCK SALARY ROW ========================= */
    $stmt = $pdo->prepare("
        SELECT id, work_id, driver_id, total_salary, paid_amount
        FROM driver_work_salaries
        WHERE id = ?
        FOR UPDATE
    ");
    $stmt->execute([$salary_id]);

    $salary = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$salary) {
        $pdo->rollBack();
        response(false, "Salary not found", null, 404);
    }

    $total_salary = (float)$salary['total_salary'];
    $paid_amount  = (float)$salary['paid_amount'];
    $work_id      = (int)$salary['work_id'];
    $driver_id    = (int)$salary['driver_id'];

    /* ========================= CALCULATIONS ========================= */
    $remaining = $total_salary - $paid_amount;

    if ($remaining <= 0) {
        $pdo->rollBack();
        response(false, "Salary already fully paid", null, 409);
    }

    if ($amount_paid > $remaining) {
        $pdo->rollBack();
        response(false, "Amount exceeds remaining salary", [
            "remaining" => $remaining
        ], 422);
    }

    $new_paid_amount = $paid_amount + $amount_paid;
    $new_status = ($new_paid_amount >= $total_salary) ? 'PAID' : 'PENDING';

    /* ========================= INSERT PAYMENT ========================= */
    $stmt = $pdo->prepare("
        INSERT INTO driver_salary_payments
        (work_id, driver_id, salary_id, amount_paid, payment_method, notes, payment_date, created_at)
        VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())
    ");

    $stmt->execute([
        $work_id,
        $driver_id,
        $salary_id,
        $amount_paid,
        $payment_method,
        $notes
    ]);

    $payment_id = $pdo->lastInsertId();

    /* ========================= UPDATE SALARY ========================= */
    $stmt = $pdo->prepare("
        UPDATE driver_work_salaries
        SET 
            paid_amount = ?,
            payment_status = ?
        WHERE id = ?
    ");

    $stmt->execute([
        $new_paid_amount,
        $new_status,
        $salary_id
    ]);

    $pdo->commit();

    /* ========================= RESPONSE ========================= */
    response(true, "Payment added successfully", [
        "payment_id" => $payment_id,
        "salary_id" => $salary_id,
        "paid_now" => $amount_paid,
        "previous_paid" => $paid_amount,
        "total_paid" => $new_paid_amount,
        "remaining" => $total_salary - $new_paid_amount,
        "total_salary" => $total_salary,
        "status" => $new_status
    ], 201);

} catch (Exception $e) {

    $pdo->rollBack();

    response(false, "Failed to add payment", [
        "error" => $e->getMessage()
    ], 500);
}