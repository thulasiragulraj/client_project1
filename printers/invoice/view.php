<?php
ob_start();

/* ===============================
   HEADERS + CORS
=============================== */
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

/* ===============================
   PREFLIGHT
=============================== */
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
   METHOD CHECK
=============================== */
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    response(false,"Invalid request method",null,405);
}

/* ===============================
   ROLE CHECK
=============================== */
if (!in_array($current_user_role,['OWNER','PRINTER'])) {
    response(false,"Access denied. OWNER / PRINTER only",null,403);
}


/* ===============================
   INPUT
=============================== */
$invoice_id = (int)($_GET['id'] ?? 0);

if ($invoice_id <= 0) {
    response(false,"Valid invoice id required",null,422);
}

try {

    /* ===============================
       FETCH INVOICE HEADER
    =============================== */
    $stmt = $pdo->prepare("
        SELECT
            pi.*,

            c.id AS customer_id,
            c.name AS customer_name,

            p.id AS printer_user_id,
            p.name AS printer_name,

            cb.id AS created_by_id,
            cb.name AS created_by_name

        FROM print_invoices pi

        INNER JOIN customers c
            ON c.id = pi.customer_id

        LEFT JOIN users p
            ON p.id = pi.printer_id

        LEFT JOIN users cb
            ON cb.id = pi.created_by

        WHERE pi.id = ?
        LIMIT 1
    ");

    $stmt->execute([$invoice_id]);

    $invoice = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$invoice) {
        response(false,"Invoice not found",null,404);
    }

    /* ===============================
       FETCH ITEMS
    =============================== */
    $stmt = $pdo->prepare("
        SELECT
            pii.*,

            pp.name AS product_name,
            pp.pricing_type,

            pv.variant_name,
            pv.size_label,
            pv.material,
            pv.color_type

        FROM print_invoice_items pii

        INNER JOIN print_products pp
            ON pp.id = pii.product_id

        LEFT JOIN print_product_variants pv
            ON pv.id = pii.variant_id

        WHERE pii.invoice_id = ?

        ORDER BY pii.id ASC
    ");

    $stmt->execute([$invoice_id]);

    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /* ===============================
       FETCH PAYMENTS
    =============================== */
    $stmt = $pdo->prepare("
        SELECT
            pip.*,
            u.name AS received_by_name

        FROM print_invoice_payments pip

        LEFT JOIN users u
            ON u.id = pip.received_by

        WHERE pip.invoice_id = ?

        ORDER BY pip.id ASC
    ");

    $stmt->execute([$invoice_id]);

    $payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /* ===============================
       SUMMARY
    =============================== */
    $summary = [
        "item_count"      => count($items),
        "payment_count"   => count($payments),
        "total_qty"       => array_sum(array_column($items,'qty')),
        "subtotal"        => (float)$invoice['subtotal'],
        "tax_amount"      => (float)$invoice['tax_amount'],
        "discount_amount" => (float)$invoice['discount_amount'],
        "final_total"     => (float)$invoice['final_total'],
        "paid_amount"     => (float)$invoice['paid_amount'],
        "balance_amount"  => (float)$invoice['balance_amount']
    ];

    response(true,"Invoice fetched successfully",[
        "invoice"  => $invoice,
        "items"    => $items,
        "payments" => $payments,
        "summary"  => $summary
    ]);

} catch (Exception $e) {

    response(false,"Failed to fetch invoice",[
        "error" => $e->getMessage()
    ],500);
}