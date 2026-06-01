<?php
ob_start();

/* ===============================
   HEADERS + CORS
=============================== */
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: PUT, PATCH, POST, OPTIONS");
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
if (!in_array($_SERVER['REQUEST_METHOD'], ['PUT','PATCH','POST'])) {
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
$input = json_decode(file_get_contents("php://input"), true);

$quotation_id     = (int)($input['id'] ?? 0);
$customer_id      = (int)($input['customer_id'] ?? 0);
$printer_id       = !empty($input['printer_id']) ? (int)$input['printer_id'] : null;
$tax_amount       = (float)($input['tax_amount'] ?? 0);
$discount_amount  = (float)($input['discount_amount'] ?? 0);
$valid_until      = trim($input['valid_until'] ?? '');
$notes            = trim($input['notes'] ?? '');
$status           = strtoupper(trim($input['status'] ?? 'DRAFT'));
$items            = $input['items'] ?? [];

/* ===============================
   VALIDATIONS
=============================== */
$allowed_status = ['DRAFT','SENT','APPROVED','REJECTED','CONVERTED','CANCELLED'];

if ($quotation_id <= 0) response(false,"Valid quotation id required",null,422);
if ($customer_id <= 0) response(false,"Valid customer_id required",null,422);
if ($tax_amount < 0) response(false,"tax_amount cannot be negative",null,422);
if ($discount_amount < 0) response(false,"discount_amount cannot be negative",null,422);
if (!in_array($status,$allowed_status)) response(false,"Invalid status",null,422);
if (!is_array($items) || empty($items)) response(false,"At least one item required",null,422);

try {

    $pdo->beginTransaction();

    /* ===============================
       QUOTATION EXISTS / ACCESS CHECK
    =============================== */
    $sql = "
        SELECT id, printer_id
        FROM print_quotations
        WHERE id = ?
    ";

    $params = [$quotation_id];

    if ($current_user_role === 'PRINTER') {
        $sql .= " AND printer_id = ?";
        $params[] = $current_user_id;
    }

    $sql .= " LIMIT 1";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    if (!$stmt->fetch()) {
        throw new Exception("Quotation not found / access denied");
    }

    /* CUSTOMER CHECK */
    $stmt = $pdo->prepare("SELECT id FROM customers WHERE id=? LIMIT 1");
    $stmt->execute([$customer_id]);

    if (!$stmt->fetch()) {
        throw new Exception("Customer not found");
    }

    /* PRINTER CHECK */
    if ($printer_id) {
        $stmt = $pdo->prepare("
            SELECT id
            FROM users
            WHERE id=?
            AND role='PRINTER'
            AND status='ACTIVE'
            LIMIT 1
        ");
        $stmt->execute([$printer_id]);

        if (!$stmt->fetch()) {
            throw new Exception("Invalid printer selected");
        }
    }

    if ($current_user_role === 'PRINTER') {
        $printer_id = $current_user_id;
    }

    /* ===============================
       PROCESS ITEMS
    =============================== */
    $subtotal = 0;
    $processed_items = [];

    foreach ($items as $index => $item) {

        $product_id    = (int)($item['product_id'] ?? 0);
        $variant_id    = !empty($item['variant_id']) ? (int)$item['variant_id'] : null;
        $description   = trim($item['description'] ?? '');
        $qty           = (float)($item['qty'] ?? 0);
        $unit_price    = (float)($item['unit_price'] ?? 0);

        $width         = isset($item['width']) ? (float)$item['width'] : null;
        $height        = isset($item['height']) ? (float)$item['height'] : null;
        $sqft          = isset($item['sqft']) ? (float)$item['sqft'] : null;
        $custom_specs  = trim($item['custom_specs'] ?? '');

        if ($product_id <= 0) {
            throw new Exception("Valid product_id required at item ".($index+1));
        }

        if ($qty <= 0) {
            throw new Exception("qty must be > 0 at item ".($index+1));
        }

        if ($unit_price < 0) {
            throw new Exception("unit_price invalid at item ".($index+1));
        }

        if ($width !== null && $width < 0) {
            throw new Exception("width invalid at item ".($index+1));
        }

        if ($height !== null && $height < 0) {
            throw new Exception("height invalid at item ".($index+1));
        }

        if ($sqft !== null && $sqft < 0) {
            throw new Exception("sqft invalid at item ".($index+1));
        }

        /* PRODUCT CHECK */
        $stmt = $pdo->prepare("
            SELECT id,name
            FROM print_products
            WHERE id=?
            AND is_active=1
            LIMIT 1
        ");
        $stmt->execute([$product_id]);

        $product = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$product) {
            throw new Exception("Invalid/inactive product at item ".($index+1));
        }

        /* VARIANT CHECK */
        if ($variant_id) {
            $stmt = $pdo->prepare("
                SELECT id
                FROM print_product_variants
                WHERE id=?
                AND product_id=?
                AND is_active=1
                LIMIT 1
            ");
            $stmt->execute([$variant_id,$product_id]);

            if (!$stmt->fetch()) {
                throw new Exception("Invalid/inactive variant at item ".($index+1));
            }
        }

        $line_total = $qty * $unit_price;
        $subtotal += $line_total;

        $processed_items[] = [
            'product_id'   => $product_id,
            'variant_id'   => $variant_id,
            'description'  => $description ?: $product['name'],
            'qty'          => $qty,
            'unit_price'   => $unit_price,
            'width'        => $width,
            'height'       => $height,
            'sqft'         => $sqft,
            'custom_specs' => $custom_specs ?: null,
            'line_total'   => $line_total
        ];
    }

    $final_total = $subtotal + $tax_amount - $discount_amount;

    if ($final_total < 0) {
        throw new Exception("Final total cannot be negative");
    }

    /* ===============================
       UPDATE HEADER
    =============================== */
    $stmt = $pdo->prepare("
        UPDATE print_quotations
        SET
            customer_id = ?,
            printer_id = ?,
            subtotal = ?,
            tax_amount = ?,
            discount_amount = ?,
            final_total = ?,
            valid_until = ?,
            notes = ?,
            status = ?
        WHERE id = ?
    ");

    $stmt->execute([
        $customer_id,
        $printer_id,
        $subtotal,
        $tax_amount,
        $discount_amount,
        $final_total,
        $valid_until ?: null,
        $notes ?: null,
        $status,
        $quotation_id
    ]);

    /* ===============================
       REPLACE ITEMS
    =============================== */
    $stmt = $pdo->prepare("
        DELETE FROM print_quotation_items
        WHERE quotation_id = ?
    ");
    $stmt->execute([$quotation_id]);

    $stmt = $pdo->prepare("
        INSERT INTO print_quotation_items (
            quotation_id,
            product_id,
            variant_id,
            description,
            qty,
            unit_price,
            width,
            height,
            sqft,
            custom_specs,
            line_total
        ) VALUES (?,?,?,?,?,?,?,?,?,?,?)
    ");

    foreach ($processed_items as $item) {
        $stmt->execute([
            $quotation_id,
            $item['product_id'],
            $item['variant_id'],
            $item['description'],
            $item['qty'],
            $item['unit_price'],
            $item['width'],
            $item['height'],
            $item['sqft'],
            $item['custom_specs'],
            $item['line_total']
        ]);
    }

    $pdo->commit();

    response(true,"Quotation updated successfully",[
        "quotation_id" => $quotation_id,
        "subtotal" => $subtotal,
        "tax_amount" => $tax_amount,
        "discount_amount" => $discount_amount,
        "final_total" => $final_total
    ]);

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    response(false,"Failed to update quotation",[
        "error"=>$e->getMessage()
    ],500);
}