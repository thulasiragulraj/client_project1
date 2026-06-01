<?php
ob_start();

/* ===============================
   HEADERS + CORS
=============================== */
header("Content-Type: application/json");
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

$invoice_id      = (int)($input['invoice_id'] ?? 0);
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

if ($invoice_id <= 0) {
    response(false,"Valid invoice_id required",null,422);
}

if ($amount <= 0) {
    response(false,"Payment amount must be greater than 0",null,422);
}

if (!in_array($payment_method,$allowed_methods)) {
    response(false,"Invalid payment_method",null,422);
}

try {

    $pdo->beginTransaction();

    /* ===============================
       FETCH INVOICE
    =============================== */
    $stmt = $pdo->prepare("
        SELECT
            id,
            invoice_no,
            final_total,
            paid_amount,
            balance_amount,
            status
        FROM print_invoices
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$invoice_id]);

    $invoice = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$invoice) {
        throw new Exception("Invoice not found");
    }

    if ($invoice['status'] === 'PAID') {
        throw new Exception("Invoice already fully paid");
    }

    $current_paid    = (float)$invoice['paid_amount'];
    $current_balance = (float)$invoice['balance_amount'];
    $final_total     = (float)$invoice['final_total'];

    if ($amount > $current_balance) {
        throw new Exception("Payment exceeds balance amount");
    }

    /* ===============================
       INSERT PAYMENT
    =============================== */
    $stmt = $pdo->prepare("
        INSERT INTO print_invoice_payments (
            invoice_id,
            amount,
            payment_method,
            reference_no,
            notes,
            received_by
        ) VALUES (?,?,?,?,?,?)
    ");

    $stmt->execute([
        $invoice_id,
        $amount,
        $payment_method,
        $reference_no ?: null,
        $notes ?: null,
        $current_user_id
    ]);

    $payment_id = $pdo->lastInsertId();

    /* ===============================
       RECALCULATE TOTALS
    =============================== */
    $new_paid_amount = $current_paid + $amount;
    $new_balance     = $final_total - $new_paid_amount;

    if ($new_balance <= 0) {
        $new_balance = 0;
        $new_status  = 'PAID';
    } elseif ($new_paid_amount > 0) {
        $new_status  = 'PARTIAL';
    } else {
        $new_status  = 'UNPAID';
    }

    /* ===============================
       UPDATE INVOICE
    =============================== */
    $stmt = $pdo->prepare("
        UPDATE print_invoices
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
        $invoice_id
    ]);

    $pdo->commit();

    response(true,"Payment recorded successfully",[
        "payment_id"      => $payment_id,
        "invoice_id"      => $invoice_id,
        "invoice_no"      => $invoice['invoice_no'],
        "paid_now"        => $amount,
        "paid_amount"     => $new_paid_amount,
        "balance_amount"  => $new_balance,
        "status"          => $new_status
    ]);

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    response(false,"Failed to record payment",[
        "error"=>$e->getMessage()
    ],500);
}