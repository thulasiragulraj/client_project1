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

if (!$input) {
    response(false, "Invalid JSON input", null, 400);
}

$customer_id = (int)($input['customer_id'] ?? 0);
$from_date   = $input['from_date'] ?? '';
$to_date     = $input['to_date'] ?? '';
$items       = $input['items'] ?? [];

/* =========================
   VALIDATIONS
========================= */
if ($customer_id <= 0) {
    response(false, "Valid customer_id required", null, 422);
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
   DUPLICATE CHECK (customer + date)
========================= */
$stmt = $pdo->prepare("
    SELECT id FROM vehicle_quotations
    WHERE customer_id = ? AND from_date = ? AND to_date = ?
");
$stmt->execute([$customer_id, $from_date, $to_date]);

if ($stmt->fetch()) {
    response(false, "Quotation already exists for this customer and date range", null, 409);
}

/* =========================
   TOTAL DAYS
========================= */
$total_days = (strtotime($to_date) - strtotime($from_date)) / (60 * 60 * 24) + 1;

/* =========================
   TRANSACTION
========================= */
try {

    $pdo->beginTransaction();

    /* INSERT QUOTATION */
    $stmt = $pdo->prepare("
        INSERT INTO vehicle_quotations
        (customer_id, from_date, to_date, total_days, total_amount, status, created_at)
        VALUES (?, ?, ?, ?, 0, 'DRAFT', NOW())
    ");
    $stmt->execute([$customer_id, $from_date, $to_date, $total_days]);

    $quotation_id = $pdo->lastInsertId();
    $grand_total = 0;

    $vehicle_ids_used = [];

    foreach ($items as $item) {

        $type = strtoupper(trim($item['type'] ?? ''));
        $product_id = $item['product_id'] ?? null;
        $vehicle_id = $item['vehicle_id'] ?? null;
        $description = trim($item['description'] ?? '');
        $price = (float)($item['price_per_day'] ?? 0);

        if (!in_array($type, ['PRODUCT','VEHICLE'])) {
            throw new Exception("Invalid item type");
        }

        if ($price <= 0) {
            throw new Exception("Invalid price_per_day");
        }

        /* =========================
           PRODUCT VALIDATION
        ========================== */
        if ($type === 'PRODUCT') {

            if (!$product_id) {
                throw new Exception("product_id required");
            }

            $stmt = $pdo->prepare("
                SELECT id FROM vehicle_products
                WHERE id = ? AND status = 'ACTIVE'
            ");
            $stmt->execute([$product_id]);

            if (!$stmt->fetch()) {
                throw new Exception("Invalid or inactive product_id: $product_id");
            }
        }

        /* =========================
           VEHICLE VALIDATION
        ========================== */
        if ($type === 'VEHICLE') {

            if (!$vehicle_id) {
                throw new Exception("vehicle_id required");
            }

            /* ACTIVE CHECK */
            $stmt = $pdo->prepare("
                SELECT id FROM vehicles
                WHERE id = ? AND status = 'ACTIVE'
            ");
            $stmt->execute([$vehicle_id]);

            if (!$stmt->fetch()) {
                throw new Exception("Invalid or inactive vehicle_id: $vehicle_id");
            }

            /* DUPLICATE VEHICLE IN SAME REQUEST */
            if (in_array($vehicle_id, $vehicle_ids_used)) {
                throw new Exception("Duplicate vehicle_id in same quotation");
            }

            $vehicle_ids_used[] = $vehicle_id;

            /* VEHICLE ALREADY BOOKED SAME DATE */
            $stmt = $pdo->prepare("
                SELECT vqi.id
                FROM vehicle_quotation_items vqi
                JOIN vehicle_quotations vq ON vqi.quotation_id = vq.id
                WHERE vqi.vehicle_id = ?
                AND vq.from_date = ?
                AND vq.to_date = ?
            ");
            $stmt->execute([$vehicle_id, $from_date, $to_date]);

            if ($stmt->fetch()) {
                throw new Exception("Vehicle already used for this date range");
            }
        }

        /* =========================
           CALCULATIONS
        ========================== */
        $km_limit = 50;
        $extra_km = 0;
        $extra_km_charge = 0;

        $item_total = $price * $total_days;

        if ($type === 'VEHICLE') {

            $used_km = (int)($item['used_km'] ?? 0);

            if ($used_km > $km_limit) {
                $extra_km = $used_km - $km_limit;
                $extra_km_charge = $extra_km * 100;
                $item_total += $extra_km_charge;
            }
        }

        /* =========================
           INSERT ITEM
        ========================== */
        $stmt = $pdo->prepare("
            INSERT INTO vehicle_quotation_items
            (quotation_id, type, product_id, vehicle_id, description, price_per_day, no_of_days, km_limit, extra_km, extra_km_charge, total)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $stmt->execute([
            $quotation_id,
            $type,
            $product_id,
            $vehicle_id,
            $description ?: null,
            $price,
            $total_days,
            $km_limit,
            $extra_km,
            $extra_km_charge,
            $item_total
        ]);

        $grand_total += $item_total;
    }

    /* UPDATE TOTAL */
    $stmt = $pdo->prepare("
        UPDATE vehicle_quotations
        SET total_amount = ?
        WHERE id = ?
    ");
    $stmt->execute([$grand_total, $quotation_id]);

    $pdo->commit();

    response(true, "Quotation created successfully", [
        "quotation_id" => $quotation_id,
        "total_days" => $total_days,
        "total_amount" => $grand_total
    ], 201);

} catch (Exception $e) {

    $pdo->rollBack();

    response(false, "Failed to create quotation", [
        "error" => $e->getMessage()
    ], 500);
}