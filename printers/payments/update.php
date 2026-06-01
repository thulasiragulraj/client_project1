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
        SELECT id, invoice_id
        FROM print_invoice_payments
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$payment_id]);

    $payment = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$payment) {
        throw new Exception("Payment not found");
    }

    $invoice_id = (int)$payment['invoice_id'];

    /* ===============================
       FETCH INVOICE
    =============================== */
    $stmt = $pdo->prepare("
        SELECT id, final_total
        FROM print_invoices
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$invoice_id]);

    $invoice = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$invoice) {
        throw new Exception("Linked invoice not found");
    }

    $final_total = (float)$invoice['final_total'];

    /* ===============================
       UPDATE PAYMENT
    =============================== */
    $stmt = $pdo->prepare("
        UPDATE print_invoice_payments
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
       RECALCULATE INVOICE PAYMENT TOTAL
    =============================== */
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(amount),0)
        FROM print_invoice_payments
        WHERE invoice_id = ?
    ");
    $stmt->execute([$invoice_id]);

    $total_paid = (float)$stmt->fetchColumn();

    if ($total_paid > $final_total) {
        throw new Exception("Updated payment causes overpayment");
    }

    $balance = $final_total - $total_paid;

    if ($balance <= 0) {
        $balance = 0;
        $status = 'PAID';
    } elseif ($total_paid > 0) {
        $status = 'PARTIAL';
    } else {
        $status = 'UNPAID';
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
        $total_paid,
        $balance,
        $status,
        $invoice_id
    ]);

    $pdo->commit();

    response(true,"Payment updated successfully",[
        "payment_id"      => $payment_id,
        "invoice_id"      => $invoice_id,
        "paid_amount"     => $total_paid,
        "balance_amount"  => $balance,
        "invoice_status"  => $status
    ]);

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    response(false,"Failed to update payment",[
        "error"=>$e->getMessage()
    ],500);
}