<?php
header("Content-Type: application/json");

require_once "../config/database.php";
require_once "../helpers/auth.php";

/* ===============================
   METHOD VALIDATION
=============================== */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(["success"=>false,"message"=>"Invalid request method"]);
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

$payment_id = $data['payment_id'] ?? null;

if (!$payment_id || !is_numeric($payment_id)) {
    echo json_encode(["success"=>false,"message"=>"Valid payment_id required"]);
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
        SELECT *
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
       RECALCULATE INVOICE
    =============================== */
    $newPaid    = $invoice['paid_amount'] - $payment['amount'];
    if ($newPaid < 0) $newPaid = 0;

    $newBalance = $invoice['total_amount'] - $newPaid;
    $newStatus  = ($newPaid == 0) ? 'OPEN' : (($newBalance == 0) ? 'PAID' : 'OPEN');

    /* ===============================
       DELETE PAYMENT
    =============================== */
    $pdo->prepare("
        DELETE FROM payments
        WHERE id = ?
    ")->execute([$payment_id]);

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
        "message" => "Payment deleted successfully",
        "invoice_id" => (int)$invoice['id'],
        "paid_amount" => $newPaid,
        "balance_amount" => $newBalance,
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
