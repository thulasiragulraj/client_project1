<?php
ob_start();

/* =========================
   HEADERS
========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: PUT, POST, OPTIONS");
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
if (!in_array($_SERVER['REQUEST_METHOD'], ['PUT', 'POST'])) {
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

$payment_id      = (int)($input['payment_id'] ?? 0);
$amount          = (float)($input['amount'] ?? 0);
$payment_method  = strtoupper(trim($input['payment_method'] ?? ''));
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

if ($payment_id <= 0) {
    response(false, "Valid payment_id required", null, 422);
}

if ($amount <= 0) {
    response(false, "Amount must be greater than 0", null, 422);
}

if (!in_array($payment_method, $allowed_methods)) {
    response(false, "Invalid payment_method", null, 422);
}

try {

    $pdo->beginTransaction();

    /* =========================
       GET EXISTING PAYMENT
    ========================= */
    $stmt = $pdo->prepare("
        SELECT *
        FROM vehicle_invoice_payments
        WHERE id = ?
        FOR UPDATE
    ");
    $stmt->execute([$payment_id]);

    $payment = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$payment) {
        throw new Exception("Payment not found");
    }

    $invoice_id = (int)$payment['invoice_id'];

    /* =========================
       GET INVOICE
    ========================= */
    $stmt = $pdo->prepare("
        SELECT *
        FROM vehicle_invoices
        WHERE id = ?
        FOR UPDATE
    ");
    $stmt->execute([$invoice_id]);

    $invoice = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$invoice) {
        throw new Exception("Related invoice not found");
    }

    $final_total = (float)$invoice['final_total'];

    /* =========================
       CALCULATE OTHER PAYMENTS TOTAL
    ========================= */
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(amount),0)
        FROM vehicle_invoice_payments
        WHERE invoice_id = ?
        AND id != ?
    ");
    $stmt->execute([$invoice_id, $payment_id]);

    $other_payments_total = (float)$stmt->fetchColumn();

    $new_paid_amount = $other_payments_total + $amount;

    if ($new_paid_amount > $final_total) {
        throw new Exception(
            "Updated payment exceeds invoice total. Max allowed: " .
            ($final_total - $other_payments_total)
        );
    }

    /* =========================
       UPDATE PAYMENT
    ========================= */
    $stmt = $pdo->prepare("
        UPDATE vehicle_invoice_payments
        SET
            amount = ?,
            payment_method = ?,
            reference_no = ?,
            notes = ?,
            updated_at = NOW()
        WHERE id = ?
    ");

    $stmt->execute([
        $amount,
        $payment_method,
        $reference_no ?: null,
        $notes ?: null,
        $payment_id
    ]);

    /* =========================
       RECALCULATE INVOICE
    ========================= */
    $balance_amount = $final_total - $new_paid_amount;

    if ($balance_amount <= 0) {
        $balance_amount = 0;
        $status = 'PAID';
    } elseif ($new_paid_amount > 0) {
        $status = 'PARTIAL';
    } else {
        $status = 'UNPAID';
    }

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
        $balance_amount,
        $status,
        $current_user_id,
        $invoice_id
    ]);

    $pdo->commit();

    response(true, "Payment updated successfully", [
        "payment_id" => $payment_id,
        "invoice_id" => $invoice_id,
        "paid_amount" => $new_paid_amount,
        "balance_amount" => $balance_amount,
        "status" => $status
    ]);

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    response(false, "Failed to update payment", [
        "error" => $e->getMessage()
    ], 500);
}