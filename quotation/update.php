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
   READ RAW JSON
=============================== */
$data = json_decode(file_get_contents("php://input"), true);
if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(["success"=>false,"message"=>"Invalid JSON body"]);
    exit;
}

/* ===============================
   INPUT
=============================== */
$quotation_id = $data['quotation_id'] ?? null;
$from_date    = $data['from_date'] ?? null;
$to_date      = $data['to_date'] ?? null;
$products     = $data['products'] ?? [];

/* ===============================
   NORMALIZE PRODUCTS INPUT
   allow [1,2,3] or [{product_id:1}]
=============================== */
if (is_array($products) && isset($products[0]) && is_numeric($products[0])) {
    $products = array_map(fn($pid) => ["product_id" => $pid], $products);
}

if (!$quotation_id || !$from_date || !$to_date || !is_array($products) || count($products) === 0) {
    echo json_encode(["success"=>false,"message"=>"Missing parameters"]);
    exit;
}

/* ===============================
   DATE VALIDATION
=============================== */
if (!strtotime($from_date) || !strtotime($to_date) || $from_date > $to_date) {
    echo json_encode(["success"=>false,"message"=>"Invalid date range"]);
    exit;
}

$total_days = ((strtotime($to_date) - strtotime($from_date)) / 86400) + 1;
if ($total_days <= 0) {
    echo json_encode(["success"=>false,"message"=>"Invalid total days"]);
    exit;
}

try {

    $pdo->beginTransaction();

    /* ===============================
       FETCH QUOTATION (LOCK)
    =============================== */
    $q = $pdo->prepare("
        SELECT *
        FROM quotations
        WHERE id = ?
          AND status = 'DRAFT'
        FOR UPDATE
    ");
    $q->execute([$quotation_id]);
    $quotation = $q->fetch(PDO::FETCH_ASSOC);

    if (!$quotation) {
        $pdo->rollBack();
        echo json_encode(["success"=>false,"message"=>"Quotation not found or not editable"]);
        exit;
    }

    /* ===============================
       INVOICE LOCK CHECK
    =============================== */
    $inv = $pdo->prepare("
        SELECT id FROM invoices WHERE quotation_id = ? LIMIT 1
    ");
    $inv->execute([$quotation_id]);
    if ($inv->fetch()) {
        $pdo->rollBack();
        echo json_encode(["success"=>false,"message"=>"Quotation already invoiced"]);
        exit;
    }

    $customer_id = $quotation['customer_id'];

    /* ===============================
       INIT TOTALS
    =============================== */
    $sub_total  = 0;
    $gst_amount = 0;
    $items      = [];

    /* ===============================
       LOOP PRODUCTS
    =============================== */
    foreach ($products as $row) {

        $product_id = $row['product_id'] ?? null;
        if (!$product_id || !is_numeric($product_id)) {
            throw new Exception("Invalid product_id in products array");
        }

        /* PRODUCT CHECK */
        $p = $pdo->prepare("
            SELECT id, product_name, price_per_day, gst_percentage
            FROM products
            WHERE id = ? AND status = 'ACTIVE'
            LIMIT 1
        ");
        $p->execute([$product_id]);
        $product = $p->fetch(PDO::FETCH_ASSOC);

        if (!$product) {
            throw new Exception("Product not found or inactive");
        }

        /* DUPLICATE QUOTATION CHECK */
        $dup = $pdo->prepare("
            SELECT q.id
            FROM quotations q
            INNER JOIN quotation_items qi ON qi.quotation_id = q.id
            WHERE q.customer_id = ?
              AND qi.product_id = ?
              AND q.from_date = ?
              AND q.to_date = ?
              AND q.id != ?
              AND q.status IN ('DRAFT','SENT')
            FOR UPDATE
        ");
        $dup->execute([
            $customer_id,
            $product_id,
            $from_date,
            $to_date,
            $quotation_id
        ]);

        if ($dup->fetch()) {
            throw new Exception("Duplicate quotation exists for same product and dates");
        }

        /* CALC */
        $price_per_day = (float)$product['price_per_day'];
        $gst_percent   = (float)$product['gst_percentage'];

        $amount = $price_per_day * $total_days;
        $gst    = ($amount * $gst_percent) / 100;

        $sub_total  += $amount;
        $gst_amount += $gst;

        $items[] = [
            "product_id"    => $product_id,
            "product_name"  => $product['product_name'],
            "price_per_day" => $price_per_day,
            "total_days"    => $total_days,
            "amount"        => $amount
        ];
    }

    $grand_total = $sub_total + $gst_amount;

    /* ===============================
       UPDATE QUOTATION
    =============================== */
    $pdo->prepare("
        UPDATE quotations SET
            from_date = ?,
            to_date = ?,
            total_days = ?,
            sub_total = ?,
            gst_amount = ?,
            grand_total = ?
        WHERE id = ?
    ")->execute([
        $from_date,
        $to_date,
        $total_days,
        $sub_total,
        $gst_amount,
        $grand_total,
        $quotation_id
    ]);

    /* ===============================
       RESET ITEMS
    =============================== */
    $pdo->prepare("
        DELETE FROM quotation_items WHERE quotation_id = ?
    ")->execute([$quotation_id]);

    $itemStmt = $pdo->prepare("
        INSERT INTO quotation_items
        (quotation_id, product_id, price_per_day, total_days, amount)
        VALUES (?, ?, ?, ?, ?)
    ");

    foreach ($items as $it) {
        $itemStmt->execute([
            $quotation_id,
            $it['product_id'],
            $it['price_per_day'],
            $it['total_days'],
            $it['amount']
        ]);
    }

    $pdo->commit();

    echo json_encode([
        "success" => true,
        "message" => "Quotation updated successfully",
        "data" => [
            "quotation_id" => $quotation_id,
            "from_date"    => $from_date,
            "to_date"      => $to_date,
            "total_days"   => $total_days,
            "sub_total"    => $sub_total,
            "gst_amount"   => $gst_amount,
            "grand_total"  => $grand_total,
            "items"        => $items
        ]
    ]);

} catch (Exception $e) {
    $pdo->rollBack();
    http_response_code(500);
    echo json_encode([
        "success"=>false,
        "message"=>$e->getMessage()
    ]);
}
