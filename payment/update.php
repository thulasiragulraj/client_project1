<?php
/* ===============================
   HEADERS + CORS
================================ */
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

/* ===============================
   PREFLIGHT
================================ */
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once "../config/database.php";
require_once "../helpers/auth.php";

/* ===============================
   METHOD VALIDATION
=============================== */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        "success" => false,
        "message" => "Invalid request method"
    ]);
    exit;
}
/* ✅ ADD HERE */
if ($current_user_role !== 'OWNER') {
    http_response_code(403);
    echo json_encode([
        "success" => false,
        "message" => "Access denied. OWNER only"
    ]);
    exit;
}

/* ===============================
   READ INPUT
=============================== */
$data = $_POST;
if (empty($data)) {
    $data = json_decode(file_get_contents("php://input"), true);
}

$payment_id   = $data['payment_id'] ?? null;
$amount       = $data['amount'] ?? null;
$payment_mode = $data['payment_mode'] ?? null;

/* ===============================
   BASIC VALIDATION
=============================== */
if (!$payment_id || !is_numeric($payment_id)) {
    echo json_encode(["success"=>false,"message"=>"Valid payment_id required"]);
    exit;
}

if (!$amount || !is_numeric($amount) || $amount <= 0) {
    echo json_encode(["success"=>false,"message"=>"Valid amount required"]);
    exit;
}

$allowedModes = ['CASH','UPI','BANK'];
if ($payment_mode && !in_array($payment_mode, $allowedModes)) {
    echo json_encode(["success"=>false,"message"=>"Invalid payment_mode"]);
    exit;
}

try {

    $pdo->beginTransaction();

    /* ===============================
       FETCH PAYMENT
    =============================== */
    $p = $pdo->prepare("
        SELECT id, invoice_id, amount
        FROM payments
        WHERE id = ?
        LIMIT 1
    ");
    $p->execute([$payment_id]);
    $payment = $p->fetch(PDO::FETCH_ASSOC);

    if (!$payment) {
        throw new Exception("Payment not found");
    }

    /* ===============================
       FETCH INVOICE
    =============================== */
    $inv = $pdo->prepare("
        SELECT id, total_amount, paid_amount, balance_amount, status
        FROM invoices
        WHERE id = ? AND status != 'CANCELLED'
        LIMIT 1
    ");
    $inv->execute([$payment['invoice_id']]);
    $invoice = $inv->fetch(PDO::FETCH_ASSOC);

    if (!$invoice) {
        throw new Exception("Invoice not found or cancelled");
    }

    /* ===============================
       RE-CALCULATE TOTALS
    =============================== */
    $oldAmount = (float)$payment['amount'];
    $newPaid   = ($invoice['paid_amount'] - $oldAmount) + $amount;

    if ($newPaid > $invoice['total_amount']) {
        throw new Exception("Updated amount exceeds invoice total");
    }

    if ($newPaid < 0) {
        throw new Exception("Invalid recalculated payment amount");
    }

    $newBalance = $invoice['total_amount'] - $newPaid;
    $newStatus  = ($newBalance == 0) ? 'PAID' : 'OPEN';

    /* ===============================
       UPDATE PAYMENT
    =============================== */
    $pdo->prepare("
        UPDATE payments
        SET amount = ?, payment_mode = ?
        WHERE id = ?
    ")->execute([
        $amount,
        $payment_mode,
        $payment_id
    ]);

    /* ===============================
       UPDATE INVOICE
    =============================== */
    $pdo->prepare("
        UPDATE invoices
        SET paid_amount = ?, balance_amount = ?, status = ?
        WHERE id = ?
    ")->execute([
        $newPaid,
        $newBalance,
        $newStatus,
        $invoice['id']
    ]);

    $pdo->commit();

    echo json_encode([
        "success" => true,
        "message" => "Payment updated successfully",
        "payment_id" => (int)$payment_id,
        "invoice_id" => (int)$invoice['id'],
        "total_amount" => (float)$invoice['total_amount'],
        "paid_amount" => (float)$newPaid,
        "balance_amount" => (float)$newBalance,
        "invoice_status" => $newStatus
    ]);

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => $e->getMessage()
    ]);
}
