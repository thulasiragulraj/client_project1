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
require_once("../../config/database.php");
require_once("../../helpers/auth.php");

/* =========================
   RESPONSE
========================= */
function response($success,$message,$data=null,$code=200){
    http_response_code($code);
    echo json_encode([
        "success"=>$success,
        "message"=>$message,
        "data"=>$data
    ]);
    exit;
}

/* =========================
   METHOD CHECK
========================= */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    response(false,"Invalid request method",null,405);
}

/* =========================
   ROLE CHECK
========================= */
if (!in_array($current_user_role, ['OWNER','PRINTER'])) {
    response(false,"Access denied. OWNER / PRINTER only",null,403);
}

/* =========================
   INPUT
========================= */
$input = json_decode(file_get_contents("php://input"), true);

$customer_id      = (int)($input['customer_id'] ?? 0);
$printer_id       = !empty($input['printer_id']) ? (int)$input['printer_id'] : null;
$tax_amount       = (float)($input['tax_amount'] ?? 0);
$discount_amount  = (float)($input['discount_amount'] ?? 0);
$valid_until      = trim($input['valid_until'] ?? '');
$notes            = trim($input['notes'] ?? '');
$items            = $input['items'] ?? [];

/* =========================
   VALIDATIONS
========================= */
if ($customer_id <= 0) {
    response(false,"Valid customer_id required",null,422);
}

if ($tax_amount < 0) {
    response(false,"tax_amount cannot be negative",null,422);
}

if ($discount_amount < 0) {
    response(false,"discount_amount cannot be negative",null,422);
}

if (!is_array($items) || empty($items)) {
    response(false,"At least one item required",null,422);
}

try {

    $pdo->beginTransaction();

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

    if ($current_user_role === 'PRINTER' && !$printer_id) {
        $printer_id = $current_user_id;
    }

    /* QUOTATION NUMBER */
    $quotation_no = 'PQ-' . date('YmdHis') . rand(100,999);

    $subtotal = 0;
    $processed_items = [];

    /* =========================
       ITEM VALIDATION
    ========================= */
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
            throw new Exception("qty must be greater than 0 at item ".($index+1));
        }

        if ($unit_price < 0) {
            throw new Exception("unit_price invalid at item ".($index+1));
        }

        if ($width !== null && $width < 0) {
            throw new Exception("width cannot be negative at item ".($index+1));
        }

        if ($height !== null && $height < 0) {
            throw new Exception("height cannot be negative at item ".($index+1));
        }

        if ($sqft !== null && $sqft < 0) {
            throw new Exception("sqft cannot be negative at item ".($index+1));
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
            'product_id'    => $product_id,
            'variant_id'    => $variant_id,
            'description'   => $description ?: $product['name'],
            'qty'           => $qty,
            'unit_price'    => $unit_price,
            'width'         => $width,
            'height'        => $height,
            'sqft'          => $sqft,
            'custom_specs'  => $custom_specs ?: null,
            'line_total'    => $line_total
        ];
    }

    $final_total = $subtotal + $tax_amount - $discount_amount;

    if ($final_total < 0) {
        throw new Exception("Final total cannot be negative");
    }

    /* INSERT QUOTATION */
    $stmt = $pdo->prepare("
        INSERT INTO print_quotations (
            quotation_no,
            customer_id,
            printer_id,
            subtotal,
            tax_amount,
            discount_amount,
            final_total,
            valid_until,
            notes,
            created_by
        ) VALUES (?,?,?,?,?,?,?,?,?,?)
    ");

    $stmt->execute([
        $quotation_no,
        $customer_id,
        $printer_id,
        $subtotal,
        $tax_amount,
        $discount_amount,
        $final_total,
        $valid_until ?: null,
        $notes ?: null,
        $current_user_id
    ]);

    $quotation_id = $pdo->lastInsertId();

    /* INSERT ITEMS */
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

    response(true,"Quotation created successfully",[
        "quotation_id" => (int)$quotation_id,
        "quotation_no" => $quotation_no,
        "subtotal" => $subtotal,
        "tax_amount" => $tax_amount,
        "discount_amount" => $discount_amount,
        "final_total" => $final_total
    ],201);

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    response(false,"Failed to create quotation",[
        "error" => $e->getMessage()
    ],500);
}