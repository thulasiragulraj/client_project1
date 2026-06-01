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
require_once("../config/database.php");
require_once("../helpers/auth.php");

/* =========================
   RESPONSE HELPER
========================= */
function response($success, $message, $data = null, $code = 200)
{
    http_response_code($code);

    echo json_encode([
        "success" => $success,
        "message" => $message,
        "data"    => $data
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
$invoice_id = (int)($_GET['invoice_id'] ?? 0);

if ($invoice_id <= 0) {
    response(false, "Valid invoice_id is required", null, 422);
}

try {

    /* =========================
       FETCH INVOICE HEADER
    ========================= */
    $stmt = $pdo->prepare("
        SELECT
            i.id,
            i.invoice_no,
            i.invoice_date,

            i.work_id,
            w.work_name,

            i.quotation_id,
            q.quotation_no,

            i.customer_id,
            c.name AS customer_name,
            c.phone,
            c.email,
            c.address,

            i.sub_total,
            i.gst_amount,
            i.total_amount,
            i.paid_amount,
            i.balance_amount,
            i.status,

            i.created_at,
            i.updated_at

        FROM invoices i

        LEFT JOIN works w
            ON w.id = i.work_id

        LEFT JOIN quotations q
            ON q.id = i.quotation_id

        LEFT JOIN customers c
            ON c.id = i.customer_id

        WHERE i.id = ?
        LIMIT 1
    ");

    $stmt->execute([$invoice_id]);

    $invoice = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$invoice) {
        response(false, "Invoice not found", null, 404);
    }

    /* =========================
       FETCH INVOICE ITEMS
    ========================= */
    $stmt = $pdo->prepare("
        SELECT
            ii.id,
            ii.product_id,
            p.product_name,

            ii.price_per_day,
            ii.gst_percentage,
            ii.total_days,

            ii.amount,
            ii.gst_amount,

            ii.created_at

        FROM invoice_items ii

        JOIN products p
            ON p.id = ii.product_id

        WHERE ii.invoice_id = ?

        ORDER BY ii.id ASC
    ");

    $stmt->execute([$invoice_id]);

    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /* =========================
       FETCH PAYMENTS
    ========================= */
   $stmt = $pdo->prepare("
    SELECT
        id,
        invoice_id,
        amount,
        payment_mode,
        payment_date,
        created_at
    FROM payments
    WHERE invoice_id = ?
    ORDER BY id DESC
");

    $stmt->execute([$invoice_id]);

    $payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /* =========================
       RESPONSE
    ========================= */
    response(true, "Invoice details fetched successfully", [
        "invoice" => $invoice,
        "items"   => $items,
        "payments"=> $payments
    ]);

} catch (Exception $e) {

    response(false, "Failed to fetch invoice details", [
        "error" => $e->getMessage()
    ], 500);
}