<?php
ob_start();

/* =========================
   HEADERS
========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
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
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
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
$payment_id = (int)($_GET['id'] ?? 0);

if ($payment_id <= 0) {
    response(false, "Valid payment id required", null, 422);
}

try {

    /* =========================
       PAYMENT DETAILS
    ========================= */
    $stmt = $pdo->prepare("
        SELECT
            vip.*,

            vi.work_id,
            vi.customer_id,
            vi.from_date AS invoice_from_date,
            vi.to_date AS invoice_to_date,
            vi.total_days,
            vi.subtotal,
            vi.fabrication_amount,
            vi.tax_amount,
            vi.final_total,
            vi.paid_amount,
            vi.balance_amount,
            vi.status AS invoice_status,

            c.name AS customer_name,
            c.phone AS customer_phone,
            c.email AS customer_email,
            c.address AS customer_address,

            vw.actual_km,
            vw.status AS work_status

        FROM vehicle_invoice_payments vip

        LEFT JOIN vehicle_invoices vi
            ON vi.id = vip.invoice_id

        LEFT JOIN customers c
            ON c.id = vi.customer_id

        LEFT JOIN vehicle_works vw
            ON vw.id = vi.work_id

        WHERE vip.id = ?
        LIMIT 1
    ");
    $stmt->execute([$payment_id]);

    $payment = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$payment) {
        response(false, "Payment not found", null, 404);
    }

    /* =========================
       PAYMENT HISTORY OF SAME INVOICE
    ========================= */
    $stmt = $pdo->prepare("
        SELECT
            id,
            payment_date,
            amount,
            payment_method,
            reference_no,
            notes,
            created_at
        FROM vehicle_invoice_payments
        WHERE invoice_id = ?
        ORDER BY payment_date ASC, id ASC
    ");
    $stmt->execute([$payment['invoice_id']]);

    $payment_history = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /* =========================
       TOTAL PAYMENT COUNT / SUM
    ========================= */
    $payment_count = count($payment_history);

    $total_paid = 0;

    foreach ($payment_history as $row) {
        $total_paid += (float)$row['amount'];
    }

    response(true, "Payment fetched successfully", [

        "payment" => $payment,

        "payment_history" => $payment_history,

        "summary" => [
            "payment_count" => $payment_count,
            "selected_payment_amount" => (float)$payment['amount'],
            "invoice_final_total" => (float)$payment['final_total'],
            "invoice_paid_amount" => (float)$payment['paid_amount'],
            "invoice_balance_amount" => (float)$payment['balance_amount'],
            "calculated_total_paid" => $total_paid
        ]

    ]);

} catch (Exception $e) {

    response(false, "Failed to fetch payment", [
        "error" => $e->getMessage()
    ], 500);
}