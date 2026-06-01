<?php
/* ===============================
   HEADERS + CORS
================================ */
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once "../config/database.php";
require_once "../helpers/auth.php";

/* ===============================
   METHOD CHECK
================================ */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit(json_encode(["success"=>false,"message"=>"Invalid request method"]));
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
   INPUT
================================ */
$data = json_decode(file_get_contents("php://input"), true);

if (!is_array($data)) {
    exit(json_encode(["success"=>false,"message"=>"Invalid JSON"]));
}

$invoice_id   = $data['invoice_id'] ?? null;
$amount       = $data['amount'] ?? null;
$payment_mode = $data['payment_mode'] ?? null;
$payment_date = $data['payment_date'] ?? date('Y-m-d');

/* ===============================
   VALIDATION
================================ */
if (!$invoice_id || !is_numeric($invoice_id)) {
    exit(json_encode(["success"=>false,"message"=>"Invalid invoice_id"]));
}

if (!is_numeric($amount) || $amount <= 0) {
    exit(json_encode(["success"=>false,"message"=>"Invalid amount"]));
}

$allowed_modes = ['CASH','UPI','BANK'];
if (!in_array($payment_mode, $allowed_modes)) {
    exit(json_encode(["success"=>false,"message"=>"Invalid payment_mode"]));
}

if (!strtotime($payment_date)) {
    exit(json_encode(["success"=>false,"message"=>"Invalid payment_date"]));
}

try {

    $pdo->beginTransaction();

    /* ===============================
       FETCH INVOICE
    =============================== */
    $inv = $pdo->prepare("
        SELECT id, total_amount
        FROM invoices
        WHERE id = ?
        LIMIT 1
    ");
    $inv->execute([$invoice_id]);
    $invoice = $inv->fetch(PDO::FETCH_ASSOC);

    if (!$invoice) {
        throw new Exception("Invoice not found");
    }

    $totalAmount = (float)$invoice['total_amount'];

    /* ===============================
       CURRENT PAID
    =============================== */
    $sum = $pdo->prepare("
        SELECT COALESCE(SUM(amount),0)
        FROM payments
        WHERE invoice_id = ?
    ");
    $sum->execute([$invoice_id]);
    $currentPaid = (float)$sum->fetchColumn();

    $balance = $totalAmount - $currentPaid;

    /* ===============================
       OVERPAYMENT CHECK
    =============================== */
    if ($amount > $balance) {
        throw new Exception("Payment exceeds balance. Remaining: $balance");
    }

    /* ===============================
       INSERT PAYMENT
    =============================== */
    $pdo->prepare("
        INSERT INTO payments
        (invoice_id, amount, payment_mode, payment_date)
        VALUES (?, ?, ?, ?)
    ")->execute([
        $invoice_id,
        $amount,
        $payment_mode,
        $payment_date
    ]);

    /* ===============================
       RECALCULATE
    =============================== */
    $newPaid = $currentPaid + $amount;
    $newBalance = $totalAmount - $newPaid;

    /* ===============================
       STATUS LOGIC (UPDATED)
    =============================== */
    if ($newPaid == 0) {
        $status = 'OPEN';
    } elseif ($newPaid < $totalAmount) {
        $status = 'PARTIAL';
    } else {
        $status = 'PAID';
        $newBalance = 0;
    }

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
        $status,
        $invoice_id
    ]);

    $pdo->commit();

    echo json_encode([
        "success" => true,
        "message" => "Payment added successfully",
        "data" => [
            "invoice_id"     => (int)$invoice_id,
            "paid_amount"    => $newPaid,
            "balance_amount" => $newBalance,
            "status"         => $status
        ]
    ]);

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    http_response_code(500);

    echo json_encode([
        "success" => false,
        "message" => $e->getMessage()
    ]);
}