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
   RESPONSE FUNCTION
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

$invoice_id = (int)($input['invoice_id'] ?? 0);
$from_date  = trim($input['from_date'] ?? '');
$to_date    = trim($input['to_date'] ?? '');
$products   = $input['products'] ?? [];

/* =========================
   BASIC VALIDATIONS
========================= */
if ($invoice_id <= 0) {
    response(false, "Valid invoice_id required", null, 422);
}

if ($from_date === '' || $to_date === '') {
    response(false, "from_date and to_date required", null, 422);
}

if (!strtotime($from_date) || !strtotime($to_date)) {
    response(false, "Invalid date format", null, 422);
}

if ($from_date > $to_date) {
    response(false, "from_date must be less than or equal to to_date", null, 422);
}

if (!is_array($products) || empty($products)) {
    response(false, "Products required", null, 422);
}

/* =========================
   TOTAL DAYS
========================= */
$total_days = ((strtotime($to_date) - strtotime($from_date)) / 86400) + 1;

if ($total_days <= 0) {
    response(false, "Invalid rental days", null, 422);
}

try {

    $pdo->beginTransaction();

    /* =========================
       FETCH INVOICE
    ========================= */
    $stmt = $pdo->prepare("
        SELECT
            i.*,
            q.id AS quotation_id
        FROM invoices i
        JOIN quotations q
            ON q.id = i.quotation_id
        WHERE i.id = ?
        LIMIT 1
    ");

    $stmt->execute([$invoice_id]);

    $invoice = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$invoice) {
        throw new Exception("Invoice not found");
    }

    /* =========================
       STATUS VALIDATION
    ========================= */
    if ($invoice['status'] === 'CANCELLED') {
        throw new Exception("Cancelled invoice cannot be updated");
    }

    if ($invoice['status'] === 'PAID') {
        throw new Exception("Paid invoice cannot be updated");
    }

    /* =========================
       PRODUCT DUPLICATE CHECK
    ========================= */
    $productIds = [];

    foreach ($products as $i => $row) {

        $product_id = (int)($row['product_id'] ?? 0);

        if (in_array($product_id, $productIds)) {
            throw new Exception("Duplicate product selected at index $i");
        }

        $productIds[] = $product_id;
    }

    /* =========================
       CALCULATIONS
    ========================= */
    $sub_total = 0;
    $gst_total = 0;

    $invoice_items = [];

    foreach ($products as $i => $product) {

        $product_id     = (int)($product['product_id'] ?? 0);
        $price_per_day  = (float)($product['price_per_day'] ?? -1);
        $gst_percentage = (float)($product['gst_percentage'] ?? -1);

        /* =========================
           FIELD VALIDATIONS
        ========================= */
        if ($product_id <= 0) {
            throw new Exception("Invalid product_id at index $i");
        }

        if ($price_per_day < 0) {
            throw new Exception("Invalid price_per_day at index $i");
        }

        if ($gst_percentage < 0 || $gst_percentage > 100) {
            throw new Exception("Invalid gst_percentage at index $i");
        }

        /* =========================
           PRODUCT VALIDATION
        ========================= */
        $stmt = $pdo->prepare("
            SELECT
                id,
                product_name,
                status
            FROM products
            WHERE id = ?
            LIMIT 1
        ");

        $stmt->execute([$product_id]);

        $productData = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$productData) {
            throw new Exception("Product not found ID: $product_id");
        }

        if ($productData['status'] !== 'ACTIVE') {
            throw new Exception("Inactive product ID: $product_id");
        }

        /* =========================
           PRODUCT AVAILABILITY
        ========================= */
        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM product_bookings
            WHERE product_id = ?
              AND invoice_id != ?
              AND status = 'BOOKED'
              AND from_date <= ?
              AND to_date >= ?
        ");

        $stmt->execute([
            $product_id,
            $invoice_id,
            $to_date,
            $from_date
        ]);

        $alreadyBooked = (int)$stmt->fetchColumn();

        if ($alreadyBooked > 0) {
            throw new Exception(
                "Product already booked ID: $product_id"
            );
        }

        /* =========================
           CALCULATIONS
        ========================= */
        $amount = round(($price_per_day * $total_days), 2);

        $gst_amount = round(
            (($amount * $gst_percentage) / 100),
            2
        );

        $line_total = round(($amount + $gst_amount), 2);

        $sub_total += $amount;
        $gst_total += $gst_amount;

        $invoice_items[] = [
            "product_id"     => $product_id,
            "product_name"   => $productData['product_name'],
            "price_per_day"  => $price_per_day,
            "gst_percentage" => $gst_percentage,
            "total_days"     => $total_days,
            "amount"         => $amount,
            "gst_amount"     => $gst_amount,
            "line_total"     => $line_total
        ];
    }

    /* =========================
       FINAL TOTALS
    ========================= */
    $sub_total   = round($sub_total, 2);
    $gst_total   = round($gst_total, 2);
    $grand_total = round(($sub_total + $gst_total), 2);

    /* =========================
       PAID AMOUNT
    ========================= */
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(amount),0)
        FROM payments
        WHERE invoice_id = ?
    ");

    $stmt->execute([$invoice_id]);

    $paid_amount = round((float)$stmt->fetchColumn(), 2);

    /* =========================
       OVERPAY CHECK
    ========================= */
    if ($paid_amount > $grand_total) {
        throw new Exception(
            "Paid amount exceeds invoice total. Cannot update invoice."
        );
    }

    $balance_amount = round(($grand_total - $paid_amount), 2);

    /* =========================
       STATUS
    ========================= */
    if ($balance_amount <= 0) {

        $balance_amount = 0;
        $new_status = 'PAID';

    } elseif ($paid_amount > 0) {

        $new_status = 'PARTIAL';

    } else {

        $new_status = 'OPEN';
    }

    /* =========================
       UPDATE INVOICE
    ========================= */
    $stmt = $pdo->prepare("
        UPDATE invoices
        SET
            sub_total      = ?,
            gst_amount     = ?,
            total_amount   = ?,
            paid_amount    = ?,
            balance_amount = ?,
            status         = ?,
            updated_at     = NOW()
        WHERE id = ?
    ");

    $stmt->execute([
        $sub_total,
        $gst_total,
        $grand_total,
        $paid_amount,
        $balance_amount,
        $new_status,
        $invoice_id
    ]);

    /* =========================
       DELETE OLD ITEMS
    ========================= */
    $stmt = $pdo->prepare("
        DELETE FROM invoice_items
        WHERE invoice_id = ?
    ");

    $stmt->execute([$invoice_id]);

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

    foreach ($invoice_items as $item) {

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
       RESET BOOKINGS
    ========================= */
    $stmt = $pdo->prepare("
        DELETE FROM product_bookings
        WHERE invoice_id = ?
    ");

    $stmt->execute([$invoice_id]);

    /* =========================
       INSERT BOOKINGS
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

    foreach ($invoice_items as $item) {

        $stmt->execute([
            $item['product_id'],
            $invoice_id,
            $from_date,
            $to_date
        ]);
    }

    /* =========================
       UPDATE QUOTATION DATES
    ========================= */
    $stmt = $pdo->prepare("
        UPDATE quotations
        SET
            from_date = ?,
            to_date   = ?,
            updated_at = NOW()
        WHERE id = ?
    ");

    $stmt->execute([
        $from_date,
        $to_date,
        $invoice['quotation_id']
    ]);

    $pdo->commit();

    response(true, "Invoice updated successfully", [

        "invoice_id"      => (int)$invoice_id,
        "invoice_no"      => $invoice['invoice_no'],

        "from_date"       => $from_date,
        "to_date"         => $to_date,
        "total_days"      => $total_days,

        "sub_total"       => $sub_total,
        "gst_amount"      => $gst_total,
        "total_amount"    => $grand_total,

        "paid_amount"     => $paid_amount,
        "balance_amount"  => $balance_amount,

        "status"          => $new_status,

        "products"        => $invoice_items

    ]);

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    response(false, "Invoice update failed", [
        "error" => $e->getMessage()
    ], 500);
}