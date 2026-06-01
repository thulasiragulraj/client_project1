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
$invoice_id = (int)($_GET['id'] ?? 0);

if ($invoice_id <= 0) {
    response(false, "Valid invoice id required", null, 422);
}

try {

    /* =========================
       INVOICE HEADER
    ========================= */
    $stmt = $pdo->prepare("
        SELECT
            vi.*,

            c.name  AS customer_name,
            c.phone AS customer_phone,
            c.email AS customer_email,
            c.address AS customer_address,

            vw.quotation_id,
            vw.driver_id,
            vw.start_date AS work_start_date,
            vw.end_date AS work_end_date,
            vw.start_km,
            vw.end_km,
            vw.actual_km AS work_actual_km,
            vw.status AS work_status

        FROM vehicle_invoices vi

        LEFT JOIN customers c
            ON c.id = vi.customer_id

        LEFT JOIN vehicle_works vw
            ON vw.id = vi.work_id

        WHERE vi.id = ?
        LIMIT 1
    ");
    $stmt->execute([$invoice_id]);

    $invoice = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$invoice) {
        response(false, "Invoice not found", null, 404);
    }

    /* =========================
       INVOICE ITEMS
    ========================= */
    $stmt = $pdo->prepare("
        SELECT
            vii.*,

            v.vehicle_name,
            v.vehicle_number,

            vp.name AS product_name

        FROM vehicle_invoice_items vii

        LEFT JOIN vehicles v
            ON v.id = vii.vehicle_id

        LEFT JOIN vehicle_products vp
            ON vp.id = vii.product_id

        WHERE vii.invoice_id = ?
        ORDER BY vii.sort_order ASC, vii.id ASC
    ");
    $stmt->execute([$invoice_id]);

    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /* =========================
       PAYMENT HISTORY
    ========================= */
    $stmt = $pdo->prepare("
        SELECT
            vip.*
        FROM vehicle_invoice_payments vip
        WHERE vip.invoice_id = ?
        ORDER BY vip.payment_date ASC, vip.id ASC
    ");
    $stmt->execute([$invoice_id]);

    $payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /* =========================
       FABRICATION CHARGES
    ========================= */
    $stmt = $pdo->prepare("
        SELECT
            id,
            type,
            description,
            amount,
            created_at
        FROM work_fabrication_charges
        WHERE work_id = ?
        ORDER BY id ASC
    ");
    $stmt->execute([$invoice['work_id']]);

    $fabrication_rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /* =========================
       PAYMENT SUMMARY
    ========================= */
    $payment_count = count($payments);

    $total_paid = 0;

    foreach ($payments as $payment) {
        $total_paid += (float)$payment['amount'];
    }

    response(true, "Invoice fetched successfully", [

        "invoice" => $invoice,

        "items" => $items,

        "payments" => $payments,

        "fabrication_charges" => $fabrication_rows,

        "summary" => [
            "items_count" => count($items),
            "payment_count" => $payment_count,
            "subtotal" => (float)$invoice['subtotal'],
            "fabrication_amount" => (float)$invoice['fabrication_amount'],
            "tax_amount" => (float)$invoice['tax_amount'],
            "final_total" => (float)$invoice['final_total'],
            "paid_amount" => (float)$invoice['paid_amount'],
            "balance_amount" => (float)$invoice['balance_amount'],
            "calculated_paid_total" => $total_paid
        ]

    ]);

} catch (Exception $e) {

    response(false, "Failed to fetch invoice", [
        "error" => $e->getMessage()
    ], 500);
}