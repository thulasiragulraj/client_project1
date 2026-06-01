<?php
ob_start();

/* ===============================
   HEADERS + CORS
=============================== */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

/* ===============================
   DB + AUTH
=============================== */
require_once("../../config/database.php");
require_once("../../helpers/auth.php");

/* ===============================
   RESPONSE
=============================== */
function response($success,$message,$data=null,$code=200){
    http_response_code($code);
    echo json_encode([
        "success"=>$success,
        "message"=>$message,
        "data"=>$data
    ]);
    exit;
}

/* ===============================
   METHOD / ROLE
=============================== */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    response(false,"Invalid request method",null,405);
}

if ($current_user_role !== 'OWNER') {
    response(false,"Access denied. OWNER only",null,403);
}

/* ===============================
   INPUT
=============================== */
$input = json_decode(file_get_contents("php://input"), true);

$payment_id      = (int)($input['payment_id'] ?? 0);
$amount          = (float)($input['amount'] ?? 0);
$payment_method  = strtoupper(trim($input['payment_method'] ?? 'CASH'));
$reference_no    = trim($input['reference_no'] ?? '');
$notes           = trim($input['notes'] ?? '');

/* ===============================
   VALIDATIONS
=============================== */
$allowed_methods = [
    'CASH',
    'UPI',
    'CARD',
    'BANK_TRANSFER',
    'CHEQUE'
];

if ($payment_id <= 0) {
    response(false,"Valid payment_id required",null,422);
}

if ($amount <= 0) {
    response(false,"Amount must be greater than 0",null,422);
}

if (!in_array($payment_method,$allowed_methods)) {
    response(false,"Invalid payment_method",null,422);
}

try {

    $pdo->beginTransaction();

    /* ===============================
       FETCH PAYMENT
    =============================== */
    $stmt = $pdo->prepare("
        SELECT id, salary_id
        FROM printer_salary_payments
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$payment_id]);

    $payment = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$payment) {
        throw new Exception("Salary payment not found");
    }

    $salary_id = (int)$payment['salary_id'];

    /* ===============================
       FETCH SALARY
    =============================== */
    $stmt = $pdo->prepare("
        SELECT id, final_salary
        FROM printer_salaries
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$salary_id]);

    $salary = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$salary) {
        throw new Exception("Linked salary record not found");
    }

    $final_salary = (float)$salary['final_salary'];

    /* ===============================
       UPDATE PAYMENT
    =============================== */
    $stmt = $pdo->prepare("
        UPDATE printer_salary_payments
        SET
            amount = ?,
            payment_method = ?,
            reference_no = ?,
            notes = ?
        WHERE id = ?
    ");

    $stmt->execute([
        $amount,
        $payment_method,
        $reference_no ?: null,
        $notes ?: null,
        $payment_id
    ]);

    /* ===============================
       RECALCULATE TOTAL PAID
    =============================== */
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(amount),0)
        FROM printer_salary_payments
        WHERE salary_id = ?
    ");
    $stmt->execute([$salary_id]);

    $total_paid = (float)$stmt->fetchColumn();

    if ($total_paid > $final_salary) {
        throw new Exception("Updated payment causes salary overpayment");
    }

    $balance = round($final_salary - $total_paid, 2);

    if ($balance <= 0) {
        $balance = 0;
        $status = 'PAID';
    } elseif ($total_paid > 0) {
        $status = 'PARTIAL';
    } else {
        $status = 'UNPAID';
    }

    /* ===============================
       UPDATE SALARY
    =============================== */
    $stmt = $pdo->prepare("
        UPDATE printer_salaries
        SET
            paid_amount = ?,
            balance_amount = ?,
            status = ?
        WHERE id = ?
    ");

    $stmt->execute([
        $total_paid,
        $balance,
        $status,
        $salary_id
    ]);

    $pdo->commit();

    response(true,"Salary payment updated successfully",[
        "payment_id"      => $payment_id,
        "salary_id"       => $salary_id,
        "paid_amount"     => $total_paid,
        "balance_amount"  => $balance,
        "status"          => $status
    ]);

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    response(false,"Failed to update salary payment",[
        "error"=>$e->getMessage()
    ],500);
}