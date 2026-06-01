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
   ROLE CHECK
========================= */
if ($current_user_role !== 'OWNER') {
    response(false, "Access denied. OWNER only", null, 403);
}

/* =========================
   INPUT
========================= */
$input = json_decode(file_get_contents("php://input"), true);

$invoice_id      = (int)($input['invoice_id'] ?? 0);
$amount          = (float)($input['amount'] ?? 0);
$payment_method  = strtoupper(trim($input['payment_method'] ?? 'CASH'));
$reference_no    = trim($input['reference_no'] ?? '');
$notes           = trim($input['notes'] ?? '');

/* =========================
   VALIDATIONS
========================= */
$allowed_methods = [
    'CASH',
    'BANK_TRANSFER',
    'UPI',
    'CARD',
    'CHEQUE',
    'OTHER'
];

if ($invoice_id <= 0) {
    response(false, "Valid invoice_id required", null, 422);
}

if ($amount <= 0) {
    response(false, "Payment amount must be greater than 0", null, 422);
}

if (!in_array($payment_method, $allowed_methods)) {
    response(false, "Invalid payment_method", null, 422);
}

try {

    $pdo->beginTransaction();

    /* =========================
       GET INVOICE
    ========================= */
    $stmt = $pdo->prepare("
        SELECT 
            id,
            final_total,
            paid_amount,
            balance_amount,
            status
        FROM vehicle_invoices
        WHERE id = ?
        FOR UPDATE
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
    $final_total     = (float)$invoice['final_total'];
    $current_balance = (float)$invoice['balance_amount'];

    /* =========================
       OVERPAY VALIDATION
    ========================= */
    if ($amount > $current_balance) {
        throw new Exception(
            "Payment exceeds balance amount. Remaining balance: {$current_balance}"
        );
    }

    /* =========================
       INSERT PAYMENT
    ========================= */
    $stmt = $pdo->prepare("
        INSERT INTO vehicle_invoice_payments (
            invoice_id,
            payment_date,
            amount,
            payment_method,
            reference_no,
            notes,
            received_by
        ) VALUES (
            ?,
            NOW(),
            ?,
            ?,
            ?,
            ?,
            ?
        )
    ");

    $stmt->execute([
        $invoice_id,
        $amount,
        $payment_method,
        $reference_no ?: null,
        $notes ?: null,
        $current_user_id
    ]);

    /* =========================
       RECALCULATE TOTAL PAID
    ========================= */
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(amount),0)
        FROM vehicle_invoice_payments
        WHERE invoice_id = ?
    ");
    $stmt->execute([$invoice_id]);

    $new_paid_amount = (float)$stmt->fetchColumn();

    $new_balance = $final_total - $new_paid_amount;

    if ($new_balance <= 0) {
        $new_balance = 0;
        $new_status = 'PAID';
    } elseif ($new_paid_amount > 0) {
        $new_status = 'PARTIAL';
    } else {
        $new_status = 'UNPAID';
    }

    /* =========================
       UPDATE INVOICE
    ========================= */
    $stmt = $pdo->prepare("
        UPDATE vehicle_invoices
        SET 
            paid_amount = ?,
            balance_amount = ?,
            status = ?,
            updated_by = ?
        WHERE id = ?
    ");

    $stmt->execute([
        $new_paid_amount,
        $new_balance,
        $new_status,
        $current_user_id,
        $invoice_id
    ]);

    $pdo->commit();

    response(true, "Payment added successfully", [
        "invoice_id" => $invoice_id,
        "final_total" => $final_total,
        "paid_amount" => $new_paid_amount,
        "balance_amount" => $new_balance,
        "status" => $new_status
    ], 201);

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    response(false, "Failed to add payment", [
        "error" => $e->getMessage()
    ], 500);
}