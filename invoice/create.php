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

if (!is_array($input)) {
    response(false, "Invalid JSON payload", null, 400);
}

$work_id   = (int)($input['work_id'] ?? 0);
$from_date = trim($input['from_date'] ?? '');
$to_date   = trim($input['to_date'] ?? '');
$products  = $input['products'] ?? [];

/* =========================
   VALIDATIONS
========================= */
if ($work_id <= 0) {
    response(false, "Valid work_id required", null, 422);
}

if ($from_date === '' || $to_date === '') {
    response(false, "from_date and to_date required", null, 422);
}

if (!strtotime($from_date) || !strtotime($to_date)) {
    response(false, "Invalid date format", null, 422);
}

if ($from_date > $to_date) {
    response(false, "from_date must be <= to_date", null, 422);
}

if (!is_array($products) || empty($products)) {
    response(false, "Products required", null, 422);
}

$total_days = ((strtotime($to_date) - strtotime($from_date)) / 86400) + 1;

try {

    $pdo->beginTransaction();

    /* =========================
       FETCH WORK
    ========================= */
    $stmt = $pdo->prepare("
        SELECT
            w.id,
            w.status,
            w.quotation_id,
            q.customer_id
        FROM works w
        JOIN quotations q ON q.id = w.quotation_id
        WHERE w.id = ?
        LIMIT 1
    ");
    $stmt->execute([$work_id]);

    $work = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$work) {
        throw new Exception("Work not found");
    }

    if ($work['status'] !== 'COMPLETED') {
        throw new Exception("Invoice can be created only for completed works");
    }

    /* =========================
       PREVENT DUPLICATE INVOICE
    ========================= */
    $stmt = $pdo->prepare("
        SELECT id
        FROM invoices
        WHERE work_id = ?
        LIMIT 1
    ");
    $stmt->execute([$work_id]);

    if ($stmt->fetch()) {
        throw new Exception("Invoice already exists for this work");
    }

    $quotation_id = (int)$work['quotation_id'];
    $customer_id  = (int)$work['customer_id'];

    $sub_total = 0;
    $gst_total = 0;
    $items = [];

    /* =========================
       PRODUCT PROCESS
    ========================= */
    foreach ($products as $i => $product) {

        $product_id     = (int)($product['product_id'] ?? 0);
        $price_per_day  = (float)($product['price_per_day'] ?? -1);
        $gst_percentage = (float)($product['gst_percentage'] ?? -1);

        if ($product_id <= 0) {
            throw new Exception("Invalid product_id at index $i");
        }

        if ($price_per_day < 0) {
            throw new Exception("Invalid price_per_day at index $i");
        }

        if ($gst_percentage < 0) {
            throw new Exception("Invalid gst_percentage at index $i");
        }

        $stmt = $pdo->prepare("
            SELECT id
            FROM products
            WHERE id = ?
              AND status = 'ACTIVE'
            LIMIT 1
        ");
        $stmt->execute([$product_id]);

        if (!$stmt->fetch()) {
            throw new Exception("Product not found ID: $product_id");
        }

        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM product_bookings
            WHERE product_id = ?
              AND status = 'BOOKED'
              AND from_date <= ?
              AND to_date >= ?
        ");
        $stmt->execute([$product_id, $to_date, $from_date]);

        if ($stmt->fetchColumn() > 0) {
            throw new Exception("Product not available ID: $product_id");
        }

        $amount = $price_per_day * $total_days;
        $gst    = ($amount * $gst_percentage) / 100;

        $sub_total += $amount;
        $gst_total += $gst;

        $items[] = [
            "product_id"     => $product_id,
            "price_per_day"  => $price_per_day,
            "gst_percentage" => $gst_percentage,
            "total_days"     => $total_days,
            "amount"         => $amount,
            "gst_amount"     => $gst
        ];
    }

    $grand_total = $sub_total + $gst_total;

    /* =========================
       INSERT INVOICE
    ========================= */
    $stmt = $pdo->prepare("
        INSERT INTO invoices (
            quotation_id,
            work_id,
            customer_id,
            invoice_date,
            sub_total,
            gst_amount,
            total_amount,
            paid_amount,
            balance_amount,
            status
        ) VALUES (
            ?, ?, ?, CURDATE(),
            ?, ?, ?, 0, ?, 'OPEN'
        )
    ");

    $stmt->execute([
        $quotation_id,
        $work_id,
        $customer_id,
        $sub_total,
        $gst_total,
        $grand_total,
        $grand_total
    ]);

    $invoice_id = $pdo->lastInsertId();

    $invoice_no = 'INV-' . date('Ymd') . '-' . str_pad($invoice_id, 4, '0', STR_PAD_LEFT);

    $pdo->prepare("
        UPDATE invoices
        SET invoice_no = ?
        WHERE id = ?
    ")->execute([$invoice_no, $invoice_id]);

    /* =========================
       INSERT ITEMS
    ========================= */
    $stmt = $pdo->prepare("
        INSERT INTO invoice_items (
            invoice_id,
            product_id,
            price_per_day,
            gst_percentage,
            total_days,
            amount,
            gst_amount
        ) VALUES (?, ?, ?, ?, ?, ?, ?)
    ");

    foreach ($items as $item) {
        $stmt->execute([
            $invoice_id,
            $item['product_id'],
            $item['price_per_day'],
            $item['gst_percentage'],
            $item['total_days'],
            $item['amount'],
            $item['gst_amount']
        ]);
    }

    /* =========================
       PRODUCT BOOKINGS
    ========================= */
    $stmt = $pdo->prepare("
        INSERT INTO product_bookings (
            product_id,
            invoice_id,
            from_date,
            to_date,
            status
        ) VALUES (?, ?, ?, ?, 'BOOKED')
    ");

    foreach ($items as $item) {
        $stmt->execute([
            $item['product_id'],
            $invoice_id,
            $from_date,
            $to_date
        ]);
    }

    $pdo->commit();

    response(true, "Invoice created successfully", [
        "invoice_id"      => (int)$invoice_id,
        "invoice_no"      => $invoice_no,
        "work_id"         => $work_id,
        "quotation_id"    => $quotation_id,
        "customer_id"     => $customer_id,
        "sub_total"       => round($sub_total, 2),
        "gst_amount"      => round($gst_total, 2),
        "total_amount"    => round($grand_total, 2),
        "balance_amount"  => round($grand_total, 2),
        "status"          => "OPEN"
    ], 201);

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    response(false, "Invoice creation failed", [
        "error" => $e->getMessage()
    ], 500);
}