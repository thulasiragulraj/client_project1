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

$salary_id       = (int)($input['salary_id'] ?? 0);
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

if ($salary_id <= 0) {
    response(false,"Valid salary_id required",null,422);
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
       FETCH SALARY
    =============================== */
    $stmt = $pdo->prepare("
        SELECT *
        FROM printer_salaries
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$salary_id]);

    $salary = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$salary) {
        throw new Exception("Salary record not found");
    }

    if ($salary['status'] === 'PAID') {
        throw new Exception("Salary already fully paid");
    }

    $current_paid   = (float)$salary['paid_amount'];
    $final_salary   = (float)$salary['final_salary'];

    $new_paid_amount = $current_paid + $amount;

    if ($new_paid_amount > $final_salary) {
        throw new Exception("Payment exceeds salary balance");
    }

    $new_balance = $final_salary - $new_paid_amount;

    if ($new_balance <= 0) {
        $new_balance = 0;
        $new_status = 'PAID';
    } elseif ($new_paid_amount > 0) {
        $new_status = 'PARTIAL';
    } else {
        $new_status = 'UNPAID';
    }

    /* ===============================
       INSERT PAYMENT
    =============================== */
    $stmt = $pdo->prepare("
        INSERT INTO printer_salary_payments (
            salary_id,
            amount,
            payment_method,
            reference_no,
            notes,
            paid_by
        ) VALUES (?,?,?,?,?,?)
    ");

    $stmt->execute([
        $salary_id,
        $amount,
        $payment_method,
        $reference_no ?: null,
        $notes ?: null,
        $current_user_id
    ]);

    $payment_id = $pdo->lastInsertId();

    /* ===============================
       UPDATE SALARY RECORD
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
        $new_paid_amount,
        $new_balance,
        $new_status,
        $salary_id
    ]);

    $pdo->commit();

    response(true,"Salary payment created successfully",[
        "payment_id"      => $payment_id,
        "salary_id"       => $salary_id,
        "paid_amount"     => $new_paid_amount,
        "balance_amount"  => $new_balance,
        "status"          => $new_status
    ]);

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    response(false,"Failed to create salary payment",[
        "error"=>$e->getMessage()
    ],500);
}