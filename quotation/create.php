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
    http_response_code(400);
    exit(json_encode(["success"=>false,"message"=>"Invalid JSON"]));
}

/* ===============================
   INPUTS
================================ */
$customer_id = $data['customer_id'] ?? null;
$from_date   = $data['from_date'] ?? null;
$to_date     = $data['to_date'] ?? null;
$products    = $data['products'] ?? [];

/* ===============================
   VALIDATIONS
================================ */
if (!$customer_id || !is_numeric($customer_id)) {
    exit(json_encode(["success"=>false,"message"=>"Invalid customer_id"]));
}

if (!$from_date || !$to_date) {
    exit(json_encode(["success"=>false,"message"=>"Dates required"]));
}

if (!strtotime($from_date) || !strtotime($to_date)) {
    exit(json_encode(["success"=>false,"message"=>"Invalid date format"]));
}

if ($from_date > $to_date) {
    exit(json_encode(["success"=>false,"message"=>"from_date must be <= to_date"]));
}

if (!is_array($products) || count($products) === 0) {
    exit(json_encode(["success"=>false,"message"=>"Products required"]));
}

/* ===============================
   TOTAL DAYS
================================ */
$total_days = ((strtotime($to_date) - strtotime($from_date)) / 86400) + 1;

/* ===============================
   CUSTOMER CHECK
================================ */
$cust = $pdo->prepare("SELECT id FROM customers WHERE id=? AND status='ACTIVE'");
$cust->execute([$customer_id]);

if (!$cust->fetch()) {
    exit(json_encode(["success"=>false,"message"=>"Customer not found"]));
}

/* ===============================
   INIT
================================ */
$sub_total  = 0;
$gst_amount = 0;
$items      = [];

try {

    $pdo->beginTransaction();

    foreach ($products as $i => $p) {

        $product_id     = $p['product_id'] ?? null;
        $price_per_day  = $p['price_per_day'] ?? null;
        $gst_percentage = $p['gst_percentage'] ?? null;

        if (!is_numeric($product_id)) {
            throw new Exception("Invalid product_id at index $i");
        }

        if (!is_numeric($price_per_day) || $price_per_day < 0) {
            throw new Exception("Invalid price_per_day at index $i");
        }

        if (!is_numeric($gst_percentage) || $gst_percentage < 0) {
            throw new Exception("Invalid gst_percentage at index $i");
        }

        /* PRODUCT CHECK */
        $prod = $pdo->prepare("SELECT id, product_name FROM products WHERE id=? AND status='ACTIVE'");
        $prod->execute([$product_id]);
        $product = $prod->fetch(PDO::FETCH_ASSOC);

        if (!$product) {
            throw new Exception("Product not found ID: $product_id");
        }

        /* AVAILABILITY */
        $chk = $pdo->prepare("
            SELECT COUNT(*) FROM product_bookings
            WHERE product_id=? AND status='BOOKED'
            AND from_date <= ? AND to_date >= ?
        ");
        $chk->execute([$product_id, $to_date, $from_date]);

        if ($chk->fetchColumn() > 0) {
            throw new Exception("Product not available ID: $product_id");
        }

        /* CALC */
        $amount = $price_per_day * $total_days;
        $gst    = ($amount * $gst_percentage) / 100;

        $sub_total  += $amount;
        $gst_amount += $gst;

        $items[] = [
            "product_id"     => $product_id,
            "price_per_day"  => $price_per_day,
            "gst_percentage" => $gst_percentage,
            "total_days"     => $total_days,
            "amount"         => $amount,
            "gst_amount"     => $gst
        ];
    }

    $grand_total = $sub_total + $gst_amount;

    /* INSERT QUOTATION */
    $quotation_no = "QT" . time();

    $pdo->prepare("
        INSERT INTO quotations
        (quotation_no, customer_id, from_date, to_date, total_days,
         sub_total, gst_amount, grand_total, status)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'DRAFT')
    ")->execute([
        $quotation_no,
        $customer_id,
        $from_date,
        $to_date,
        $total_days,
        $sub_total,
        $gst_amount,
        $grand_total
    ]);

    $quotation_id = $pdo->lastInsertId();

    /* INSERT ITEMS (GST INCLUDED) */
    $stmt = $pdo->prepare("
        INSERT INTO quotation_items
        (quotation_id, product_id, price_per_day, gst_percentage, total_days, amount, gst_amount)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");

    foreach ($items as $it) {
        $stmt->execute([
            $quotation_id,
            $it['product_id'],
            $it['price_per_day'],
            $it['gst_percentage'],
            $it['total_days'],
            $it['amount'],
            $it['gst_amount']
        ]);
    }

    $pdo->commit();

    echo json_encode([
        "success" => true,
        "message" => "Quotation created",
        "data" => [
            "quotation_id" => $quotation_id,
            "quotation_no" => $quotation_no,
            "sub_total"    => $sub_total,
            "gst_amount"   => $gst_amount,
            "grand_total"  => $grand_total
        ]
    ]);

} catch (Exception $e) {
    $pdo->rollBack();
    http_response_code(500);

    echo json_encode([
        "success" => false,
        "message" => $e->getMessage()
    ]);
}