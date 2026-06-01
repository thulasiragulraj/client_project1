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
require_once("../config/database.php");
require_once("../helpers/auth.php");

/* =========================
   RESPONSE
========================= */
function response($success, $message, $data = null, $code = 200){
    http_response_code($code);
    echo json_encode([
        "success" => $success,
        "message" => $message,
        "data"    => $data
    ]);
    exit;
}

/* =========================
   METHOD / ROLE CHECK
========================= */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    response(false, "Invalid request method", null, 405);
}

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

$work_expense_id = (int)($input['work_expense_id'] ?? 0);
$amount_paid     = (float)($input['amount_paid'] ?? 0);
$payment_method  = strtoupper(trim($input['payment_method'] ?? 'CASH'));
$reference_no    = trim($input['reference_no'] ?? '');
$notes           = trim($input['notes'] ?? '');
$payment_date    = trim($input['payment_date'] ?? '');

/* =========================
   VALIDATIONS
========================= */
$allowed_methods = [
    'CASH',
    'UPI',
    'CARD',
    'BANK_TRANSFER',
    'CHEQUE',
    'OTHER'
];

if ($work_expense_id <= 0) {
    response(false, "Valid work_expense_id required", null, 422);
}

if ($amount_paid <= 0) {
    response(false, "amount_paid must be greater than 0", null, 422);
}

if (!in_array($payment_method, $allowed_methods)) {
    response(false, "Invalid payment_method", null, 422);
}

if ($payment_date !== '' && !strtotime($payment_date)) {
    response(false, "Invalid payment_date", null, 422);
}

try {

    $pdo->beginTransaction();

    /* =========================
       FETCH MASTER EXPENSE
    ========================= */
    $stmt = $pdo->prepare("
        SELECT *
        FROM work_expenses
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$work_expense_id]);

    $expense = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$expense) {
        throw new Exception("Work expense not found");
    }

    $total_expense   = (float)$expense['total_expense'];
    $current_paid    = (float)$expense['paid_amount'];
    $current_balance = (float)$expense['balance_amount'];

    /* =========================
       OVERPAY VALIDATION
    ========================= */
    if ($amount_paid > $current_balance) {
        throw new Exception("Payment exceeds remaining balance");
    }

    /* =========================
       CALCULATE NEW TOTALS
    ========================= */
    $new_paid = round($current_paid + $amount_paid, 2);
    $balance  = round($total_expense - $new_paid, 2);

    if ($balance <= 0) {
        $balance = 0;
        $status  = 'PAID';

    } elseif ($new_paid > 0) {
        $status  = 'PARTIAL';

    } else {
        $status  = 'UNPAID';
    }

    /* =========================
       INSERT PAYMENT HISTORY
    ========================= */
    $stmt = $pdo->prepare("
        INSERT INTO work_expense_payments
        (
            work_expense_id,
            work_id,
            staff_id,
            amount_paid,
            payment_method,
            reference_no,
            notes,
            payment_date,
            received_by
        )
        VALUES
        (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    $stmt->execute([
        $work_expense_id,
        $expense['work_id'],
        $expense['staff_id'],
        $amount_paid,
        $payment_method,
        $reference_no ?: null,
        $notes ?: null,
        $payment_date ?: date('Y-m-d H:i:s'),
        $current_user_id
    ]);

    $payment_id = $pdo->lastInsertId();

    /* =========================
       UPDATE MASTER EXPENSE
    ========================= */
    $stmt = $pdo->prepare("
        UPDATE work_expenses
        SET
            paid_amount     = ?,
            balance_amount  = ?,
            payment_status  = ?
        WHERE id = ?
    ");

    $stmt->execute([
        $new_paid,
        $balance,
        $status,
        $work_expense_id
    ]);

    $pdo->commit();

    /* =========================
       FETCH CREATED PAYMENT
    ========================= */
    $stmt = $pdo->prepare("
        SELECT
            wep.*,
            u.name AS staff_name,
            w.work_name,
            ru.name AS received_by_name
        FROM work_expense_payments wep
        LEFT JOIN users u  ON u.id = wep.staff_id
        LEFT JOIN works w  ON w.id = wep.work_id
        LEFT JOIN users ru ON ru.id = wep.received_by
        WHERE wep.id = ?
    ");

    $stmt->execute([$payment_id]);

    $payment = $stmt->fetch(PDO::FETCH_ASSOC);

    response(true, "Staff payment added successfully", [
        "payment" => $payment,
        "summary" => [
            "total_expense"  => $total_expense,
            "paid_amount"    => $new_paid,
            "balance_amount" => $balance,
            "payment_status" => $status
        ]
    ], 201);

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    response(false, "Failed to add staff payment", [
        "error" => $e->getMessage()
    ], 500);
}