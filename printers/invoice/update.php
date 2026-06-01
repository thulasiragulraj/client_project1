<?php
ob_start();

/* ===============================
   HEADERS + CORS
=============================== */
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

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
   METHOD / ROLE
=============================== */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    response(false,"Invalid request method",null,405);
}

if (!in_array($current_user_role,['OWNER','PRINTER'])) {
    response(false,"Access denied. OWNER / PRINTER only",null,403);
}


/* ===============================
   INPUT
=============================== */
$input = json_decode(file_get_contents("php://input"), true);

$invoice_id       = (int)($input['invoice_id'] ?? 0);
$quotation_id     = !empty($input['quotation_id']) ? (int)$input['quotation_id'] : null;
$customer_id      = (int)($input['customer_id'] ?? 0);
$printer_id       = !empty($input['printer_id']) ? (int)$input['printer_id'] : null;
$tax_amount       = (float)($input['tax_amount'] ?? 0);
$discount_amount  = (float)($input['discount_amount'] ?? 0);
$due_date         = trim($input['due_date'] ?? '');
$notes            = trim($input['notes'] ?? '');
$print_status     = strtoupper(trim($input['print_status'] ?? 'PENDING'));
$items            = $input['items'] ?? [];

/* ===============================
   VALIDATIONS
=============================== */
$allowed_print_status = ['PENDING','IN_PROGRESS','PRINTED','DELIVERED'];

if ($invoice_id <= 0) response(false,"Valid invoice_id required",null,422);
if ($customer_id <= 0) response(false,"Valid customer_id required",null,422);
if ($tax_amount < 0) response(false,"tax_amount cannot be negative",null,422);
if ($discount_amount < 0) response(false,"discount_amount cannot be negative",null,422);

if (!in_array($print_status,$allowed_print_status)) {
    response(false,"Invalid print_status",null,422);
}

if (!is_array($items) || empty($items)) {
    response(false,"At least one item required",null,422);
}

try {

    $pdo->beginTransaction();

    /* ===============================
       CHECK INVOICE EXISTS
    =============================== */
    $stmt = $pdo->prepare("
        SELECT id
        FROM print_invoices
        WHERE id=?
        LIMIT 1
    ");
    $stmt->execute([$invoice_id]);

    if (!$stmt->fetch()) {
        throw new Exception("Invoice not found");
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

    /* ===============================
       PROCESS ITEMS
    =============================== */
    $subtotal = 0;
    $processed_items = [];

    foreach ($items as $index => $item) {

        $product_id   = (int)($item['product_id'] ?? 0);
        $variant_id   = !empty($item['variant_id']) ? (int)$item['variant_id'] : null;
        $description  = trim($item['description'] ?? '');
        $qty          = (float)($item['qty'] ?? 0);
        $unit_price   = (float)($item['unit_price'] ?? 0);

        $width        = isset($item['width']) ? (float)$item['width'] : null;
        $height       = isset($item['height']) ? (float)$item['height'] : null;
        $sqft         = isset($item['sqft']) ? (float)$item['sqft'] : null;
        $custom_specs = trim($item['custom_specs'] ?? '');

        if ($product_id <= 0) {
            throw new Exception("Valid product_id required at item ".($index+1));
        }

        if ($qty <= 0) {
            throw new Exception("qty must be greater than 0 at item ".($index+1));
        }

        if ($unit_price < 0) {
            throw new Exception("unit_price invalid at item ".($index+1));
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
            throw new Exception("Invalid product at item ".($index+1));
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
                throw new Exception("Invalid variant at item ".($index+1));
            }
        }

        $line_total = $qty * $unit_price;
        $subtotal += $line_total;

        $processed_items[] = [
            'product_id'=>$product_id,
            'variant_id'=>$variant_id,
            'description'=>$description ?: $product['name'],
            'qty'=>$qty,
            'unit_price'=>$unit_price,
            'width'=>$width,
            'height'=>$height,
            'sqft'=>$sqft,
            'custom_specs'=>$custom_specs ?: null,
            'line_total'=>$line_total
        ];
    }

    /* ===============================
       TOTAL RECALC
    =============================== */
    $final_total = $subtotal + $tax_amount - $discount_amount;

    if ($final_total < 0) {
        throw new Exception("Final total cannot be negative");
    }

    /* ===============================
       EXISTING PAID AMOUNT
    =============================== */
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(amount),0)
        FROM print_invoice_payments
        WHERE invoice_id=?
    ");
    $stmt->execute([$invoice_id]);

    $paid_amount = (float)$stmt->fetchColumn();

    $balance_amount = $final_total - $paid_amount;

    if ($balance_amount <= 0) {
        $balance_amount = 0;
        $status = 'PAID';
    } elseif ($paid_amount > 0) {
        $status = 'PARTIAL';
    } else {
        $status = 'UNPAID';
    }

    /* ===============================
       UPDATE INVOICE
    =============================== */
    $stmt = $pdo->prepare("
        UPDATE print_invoices SET
            quotation_id=?,
            customer_id=?,
            printer_id=?,
            subtotal=?,
            tax_amount=?,
            discount_amount=?,
            final_total=?,
            paid_amount=?,
            balance_amount=?,
            status=?,
            print_status=?,
            due_date=?,
            notes=?
        WHERE id=?
    ");

    $stmt->execute([
        $quotation_id,
        $customer_id,
        $printer_id,
        $subtotal,
        $tax_amount,
        $discount_amount,
        $final_total,
        $paid_amount,
        $balance_amount,
        $status,
        $print_status,
        $due_date ?: null,
        $notes ?: null,
        $invoice_id
    ]);

    /* ===============================
       REPLACE ITEMS
    =============================== */
    $pdo->prepare("
        DELETE FROM print_invoice_items
        WHERE invoice_id=?
    ")->execute([$invoice_id]);

    $stmt = $pdo->prepare("
        INSERT INTO print_invoice_items (
            invoice_id,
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

    foreach ($processed_items as $row) {
        $stmt->execute([
            $invoice_id,
            $row['product_id'],
            $row['variant_id'],
            $row['description'],
            $row['qty'],
            $row['unit_price'],
            $row['width'],
            $row['height'],
            $row['sqft'],
            $row['custom_specs'],
            $row['line_total']
        ]);
    }

    $pdo->commit();

    response(true,"Invoice updated successfully",[
        "invoice_id"=>$invoice_id,
        "subtotal"=>$subtotal,
        "tax_amount"=>$tax_amount,
        "discount_amount"=>$discount_amount,
        "final_total"=>$final_total,
        "paid_amount"=>$paid_amount,
        "balance_amount"=>$balance_amount,
        "status"=>$status
    ]);

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    response(false,"Failed to update invoice",[
        "error"=>$e->getMessage()
    ],500);
}