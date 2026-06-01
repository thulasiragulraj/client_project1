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

$salary_id      = (int)($input['salary_id'] ?? 0);
$amount_paid    = (float)($input['amount_paid'] ?? 0);
$payment_method = strtoupper(trim($input['payment_method'] ?? 'CASH'));
$notes          = trim($input['notes'] ?? '');

/* =========================
   VALIDATIONS
========================= */
if ($salary_id <= 0) {
    response(false, "Valid salary_id required", null, 422);
}

if ($amount_paid <= 0) {
    response(false, "Amount must be greater than 0", null, 422);
}

$allowed_methods = ['CASH','UPI','BANK','CARD'];

if (!in_array($payment_method, $allowed_methods)) {
    response(false, "Invalid payment method", null, 422);
}

/* =========================
   FETCH SALARY
========================= */
$stmt = $pdo->prepare("
    SELECT * FROM work_employee_salaries 
    WHERE id = ?
");
$stmt->execute([$salary_id]);

$salary = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$salary) {
    response(false, "Salary record not found", null, 404);
}

$total_salary = (float)$salary['salary_amount'];
$paid_amount  = (float)$salary['paid_amount'];
$remaining    = $total_salary - $paid_amount;

/* =========================
   OVERPAY CHECK
========================= */
if ($amount_paid > $remaining) {
    response(false, "Amount exceeds remaining salary", [
        "remaining" => $remaining
    ], 422);
}

/* =========================
   TRANSACTION
========================= */
try {

    $pdo->beginTransaction();

    /* INSERT PAYMENT */
    $stmt = $pdo->prepare("
        INSERT INTO employee_salary_payments
        (work_id, employee_id, salary_id, amount_paid, payment_method, payment_date, notes, created_at)
        VALUES (?, ?, ?, ?, ?, NOW(), ?, NOW())
    ");

    $stmt->execute([
        $salary['work_id'],
        $salary['employee_id'],
        $salary_id,
        $amount_paid,
        $payment_method,
        $notes ?: null
    ]);

    /* UPDATE SALARY */
    $new_paid = $paid_amount + $amount_paid;

    $status = ($new_paid >= $total_salary) ? 'PAID' : 'PENDING';

    $stmt = $pdo->prepare("
        UPDATE work_employee_salaries
        SET paid_amount = ?, payment_status = ?
        WHERE id = ?
    ");

    $stmt->execute([$new_paid, $status, $salary_id]);

    $pdo->commit();

    response(true, "Salary payment recorded successfully", [
        "salary_id" => $salary_id,
        "paid_now" => $amount_paid,
        "total_paid" => $new_paid,
        "remaining" => $total_salary - $new_paid,
        "status" => $status
    ]);

} catch (Exception $e) {

    $pdo->rollBack();

    response(false, "Failed to record payment", [
        "error" => $e->getMessage()
    ], 500);
}