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
   METHOD / ROLE
========================= */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    response(false, "Invalid request method", null, 405);
}

if ($current_user_role !== 'OWNER') {
    response(false, "Access denied. OWNER only", null, 403);
}

/* =========================
   INPUT
========================= */
$input = json_decode(file_get_contents("php://input"), true);

$work_id    = (int)($input['work_id'] ?? 0);
$from_date  = trim($input['from_date'] ?? '');
$to_date    = trim($input['to_date'] ?? '');
$tax_amount = (float)($input['tax_amount'] ?? 0);
$items      = $input['items'] ?? [];

/* =========================
   VALIDATION
========================= */
if ($work_id <= 0) {
    response(false, "Valid work_id required", null, 422);
}

if (!$from_date || !$to_date) {
    response(false, "from_date and to_date required", null, 422);
}

if (strtotime($to_date) < strtotime($from_date)) {
    response(false, "to_date must be after from_date", null, 422);
}

if (!is_array($items) || count($items) === 0) {
    response(false, "At least one item required", null, 422);
}

/* =========================
   DUPLICATE CHECK
========================= */
$stmt = $pdo->prepare("
    SELECT id FROM vehicle_invoices WHERE work_id = ?
");
$stmt->execute([$work_id]);

if ($stmt->fetch()) {
    response(false, "Invoice already exists for this work", null, 409);
}

try {

    $pdo->beginTransaction();

    /* =========================
       GET WORK DATA
    ========================= */
    $stmt = $pdo->prepare("
        SELECT vw.*, vq.customer_id
        FROM vehicle_works vw
        INNER JOIN vehicle_quotations vq 
            ON vq.id = vw.quotation_id
        WHERE vw.id = ?
    ");
    $stmt->execute([$work_id]);

    $work = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$work) {
        throw new Exception("Invalid work_id");
    }

    $customer_id = (int)$work['customer_id'];
    $actual_km   = (int)$work['actual_km'];

    /* =========================
       FABRICATION TOTAL
    ========================= */
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(amount),0) as fabrication_total
        FROM work_fabrication_charges
        WHERE work_id = ?
    ");
    $stmt->execute([$work_id]);

    $fabrication_amount = (float)$stmt->fetchColumn();

    /* =========================
       TOTAL DAYS
    ========================= */
    $total_days = (
        (strtotime($to_date) - strtotime($from_date)) / 86400
    ) + 1;

    $subtotal = 0;
    $processedItems = [];

    foreach ($items as $index => $item) {

        $type = strtoupper(trim($item['type'] ?? ''));
        $description = trim($item['description'] ?? '');
        $rent_per_day = (float)($item['rent_per_day'] ?? 0);

        if (!in_array($type, ['VEHICLE','PRODUCT'])) {
            throw new Exception("Invalid item type at row ".($index+1));
        }

        if ($rent_per_day <= 0) {
            throw new Exception("rent_per_day must be > 0 at row ".($index+1));
        }

        $vehicle_id = null;
        $product_id = null;
        $km_limit = 0;
        $extra_km_rate = 0;
        $extra_km = 0;
        $extra_km_amount = 0;

        $line_subtotal = $rent_per_day * $total_days;

        /* =========================
           VEHICLE LOGIC
        ========================= */
        if ($type === 'VEHICLE') {

            $vehicle_id = (int)($item['vehicle_id'] ?? 0);
            $km_limit = (int)($item['km_limit'] ?? 0);
            $extra_km_rate = (float)($item['extra_km_rate'] ?? 0);

            if ($vehicle_id <= 0) {
                throw new Exception("vehicle_id required for VEHICLE");
            }

            if ($actual_km > $km_limit) {
                $extra_km = $actual_km - $km_limit;
                $extra_km_amount = $extra_km * $extra_km_rate;
            }
        }

        /* =========================
           PRODUCT LOGIC
        ========================= */
        if ($type === 'PRODUCT') {

            $product_id = (int)($item['product_id'] ?? 0);

            if ($product_id <= 0) {
                throw new Exception("product_id required for PRODUCT");
            }
        }

        $total = $line_subtotal + $extra_km_amount;

        $subtotal += $total;

        $processedItems[] = [
            'type' => $type,
            'vehicle_id' => $vehicle_id,
            'product_id' => $product_id,
            'description' => $description,
            'rent_per_day' => $rent_per_day,
            'km_limit' => $km_limit,
            'actual_km' => $type === 'VEHICLE' ? $actual_km : 0,
            'extra_km' => $extra_km,
            'extra_km_rate' => $extra_km_rate,
            'extra_km_amount' => $extra_km_amount,
            'line_subtotal' => $line_subtotal,
            'total' => $total
        ];
    }

    /* =========================
       FINAL TOTAL
    ========================= */
    $final_total = $subtotal + $fabrication_amount + $tax_amount;

    /* =========================
       INSERT INVOICE
    ========================= */
    $stmt = $pdo->prepare("
        INSERT INTO vehicle_invoices (
            work_id,
            customer_id,
            from_date,
            to_date,
            total_days,
            subtotal,
            fabrication_amount,
            tax_amount,
            final_total,
            paid_amount,
            balance_amount,
            status,
            created_by
        ) VALUES (
            ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, 'UNPAID', ?
        )
    ");

    $stmt->execute([
        $work_id,
        $customer_id,
        $from_date,
        $to_date,
        $total_days,
        $subtotal,
        $fabrication_amount,
        $tax_amount,
        $final_total,
        $final_total,
        $current_user_id
    ]);

    $invoice_id = $pdo->lastInsertId();

    /* =========================
       INSERT ITEMS
    ========================= */
    foreach ($processedItems as $i => $item) {

        $stmt = $pdo->prepare("
            INSERT INTO vehicle_invoice_items (
                invoice_id,
                item_type,
                vehicle_id,
                product_id,
                description,
                rent_per_day,
                qty,
                km_limit,
                actual_km,
                extra_km,
                extra_km_rate,
                extra_km_amount,
                line_subtotal,
                total,
                sort_order
            ) VALUES (
                ?, ?, ?, ?, ?, ?, 1, ?, ?, ?, ?, ?, ?, ?, ?
            )
        ");

        $stmt->execute([
            $invoice_id,
            $item['type'],
            $item['vehicle_id'],
            $item['product_id'],
            $item['description'],
            $item['rent_per_day'],
            $item['km_limit'],
            $item['actual_km'],
            $item['extra_km'],
            $item['extra_km_rate'],
            $item['extra_km_amount'],
            $item['line_subtotal'],
            $item['total'],
            $i + 1
        ]);
    }

    $pdo->commit();

    response(true, "Invoice created successfully", [
        "invoice_id" => (int)$invoice_id,
        "subtotal" => $subtotal,
        "fabrication_amount" => $fabrication_amount,
        "tax_amount" => $tax_amount,
        "final_total" => $final_total
    ], 201);

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    response(false, "Failed to create invoice", [
        "error" => $e->getMessage()
    ], 500);
}