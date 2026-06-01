<?php
ob_start();

/* =========================
   HEADERS
========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, PUT, OPTIONS");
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
if (!in_array($_SERVER['REQUEST_METHOD'], ['POST','PUT'])) {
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

$id             = (int)($input['id'] ?? 0);
$amount_paid    = $input['amount_paid'] ?? null;
$payment_method = isset($input['payment_method']) ? strtoupper(trim($input['payment_method'])) : null;
$reference_no   = array_key_exists('reference_no', $input) ? trim($input['reference_no']) : null;
$notes          = array_key_exists('notes', $input) ? trim($input['notes']) : null;
$payment_date   = array_key_exists('payment_date', $input) ? trim($input['payment_date']) : null;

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

if ($id <= 0) {
    response(false, "Valid payment id required", null, 422);
}

if ($payment_method !== null && !in_array($payment_method, $allowed_methods)) {
    response(false, "Invalid payment_method", null, 422);
}

if ($amount_paid !== null && (!is_numeric($amount_paid) || $amount_paid <= 0)) {
    response(false, "amount_paid must be greater than 0", null, 422);
}

if ($payment_date !== null && $payment_date !== '' && !strtotime($payment_date)) {
    response(false, "Invalid payment_date", null, 422);
}

try {

    $pdo->beginTransaction();

    /* =========================
       FETCH EXISTING PAYMENT
    ========================= */
    $stmt = $pdo->prepare("
        SELECT *
        FROM work_expense_payments
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$id]);

    $payment = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$payment) {
        throw new Exception("Payment not found");
    }

    /* =========================
       BUILD UPDATE
    ========================= */
    $fields = [];
    $params = [];

    if ($amount_paid !== null) {
        $fields[] = "amount_paid = ?";
        $params[] = $amount_paid;
    }

    if ($payment_method !== null) {
        $fields[] = "payment_method = ?";
        $params[] = $payment_method;
    }

    if ($reference_no !== null) {
        $fields[] = "reference_no = ?";
        $params[] = ($reference_no !== '' ? $reference_no : null);
    }

    if ($notes !== null) {
        $fields[] = "notes = ?";
        $params[] = ($notes !== '' ? $notes : null);
    }

    if ($payment_date !== null) {
        $fields[] = "payment_date = ?";
        $params[] = ($payment_date !== '' ? $payment_date : null);
    }

    if (empty($fields)) {
        response(false, "Nothing to update", null, 400);
    }

    $params[] = $id;

    /* =========================
       UPDATE PAYMENT ROW
    ========================= */
    $sql = "
        UPDATE work_expense_payments
        SET " . implode(", ", $fields) . "
        WHERE id = ?
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    /* =========================
       FETCH MASTER EXPENSE
    ========================= */
    $stmt = $pdo->prepare("
        SELECT *
        FROM work_expenses
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$payment['work_expense_id']]);

    $expense = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$expense) {
        throw new Exception("Master work expense not found");
    }

    /* =========================
       RECALCULATE TOTAL PAID
    ========================= */
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(amount_paid),0)
        FROM work_expense_payments
        WHERE work_expense_id = ?
    ");
    $stmt->execute([$payment['work_expense_id']]);

    $new_paid = (float)$stmt->fetchColumn();
    $total_expense = (float)$expense['total_expense'];

    if ($new_paid > $total_expense) {
        throw new Exception("Updated payments exceed total expense");
    }

    $balance = round($total_expense - $new_paid, 2);

    if ($balance <= 0) {
        $balance = 0;
        $status = 'PAID';
    } elseif ($new_paid > 0) {
        $status = 'PARTIAL';
    } else {
        $status = 'UNPAID';
    }

    /* =========================
       UPDATE MASTER EXPENSE
    ========================= */
    $stmt = $pdo->prepare("
        UPDATE work_expenses
        SET
            paid_amount = ?,
            balance_amount = ?,
            payment_status = ?
        WHERE id = ?
    ");

    $stmt->execute([
        $new_paid,
        $balance,
        $status,
        $payment['work_expense_id']
    ]);

    $pdo->commit();

    /* =========================
       FETCH UPDATED PAYMENT
    ========================= */
    $stmt = $pdo->prepare("
        SELECT *
        FROM work_expense_payments
        WHERE id = ?
    ");
    $stmt->execute([$id]);

    $updated = $stmt->fetch(PDO::FETCH_ASSOC);

    response(true, "Salary payment updated successfully", [
        "payment" => $updated,
        "summary" => [
            "paid_amount" => $new_paid,
            "balance_amount" => $balance,
            "payment_status" => $status
        ]
    ]);

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    response(false, "Failed to update salary payment", [
        "error" => $e->getMessage()
    ], 500);
}