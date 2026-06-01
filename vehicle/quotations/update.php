<?php
ob_start();

/* =========================
   HEADERS
========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: PUT, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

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
   METHOD
========================= */
if (!in_array($_SERVER['REQUEST_METHOD'], ['PUT','POST'])) {
    response(false,"Invalid request method",null,405);
}

/* =========================
   ROLE
========================= */
if ($current_user_role !== 'OWNER') {
    response(false,"Access denied. OWNER only",null,403);
}

/* =========================
   INPUT
========================= */
$input = json_decode(file_get_contents("php://input"), true);

if (!$input) {
    response(false,"Invalid JSON input",null,400);
}

$quotation_id = (int)($input['quotation_id'] ?? 0);
$customer_id  = (int)($input['customer_id'] ?? 0);
$from_date    = $input['from_date'] ?? '';
$to_date      = $input['to_date'] ?? '';
$items        = $input['items'] ?? [];

/* =========================
   VALIDATIONS
========================= */
if ($quotation_id <= 0) {
    response(false,"Valid quotation_id required",null,422);
}

if ($customer_id <= 0) {
    response(false,"Valid customer_id required",null,422);
}

if (!$from_date || !$to_date) {
    response(false,"from_date and to_date required",null,422);
}

if (strtotime($to_date) < strtotime($from_date)) {
    response(false,"Invalid date range",null,422);
}

if (!is_array($items) || count($items) === 0) {
    response(false,"At least one item required",null,422);
}

/* =========================
   CHECK EXIST
========================= */
$stmt = $pdo->prepare("SELECT id FROM vehicle_quotations WHERE id=?");
$stmt->execute([$quotation_id]);

if (!$stmt->fetch()) {
    response(false,"Quotation not found",null,404);
}

/* =========================
   TOTAL DAYS
========================= */
$total_days = (strtotime($to_date)-strtotime($from_date))/(60*60*24)+1;

try {

    $pdo->beginTransaction();

    /* =========================
       UPDATE HEADER
    ========================== */
    $stmt = $pdo->prepare("
        UPDATE vehicle_quotations
        SET customer_id=?, from_date=?, to_date=?, total_days=?
        WHERE id=?
    ");
    $stmt->execute([$customer_id,$from_date,$to_date,$total_days,$quotation_id]);

    /* =========================
       DELETE OLD ITEMS
    ========================== */
    $pdo->prepare("
        DELETE FROM vehicle_quotation_items WHERE quotation_id=?
    ")->execute([$quotation_id]);

    $grand_total = 0;
    $vehicle_ids_used = [];

    /* =========================
       LOOP ITEMS
    ========================== */
    foreach ($items as $item) {

        $type = strtoupper(trim($item['type'] ?? ''));
        $product_id = $item['product_id'] ?? null;
        $vehicle_id = $item['vehicle_id'] ?? null;
        $description = trim($item['description'] ?? '');
        $price = (float)($item['price_per_day'] ?? 0);

        if (!in_array($type,['PRODUCT','VEHICLE'])) {
            throw new Exception("Invalid item type");
        }

        if ($price <= 0) {
            throw new Exception("Invalid price");
        }

        /* PRODUCT VALIDATION */
        if ($type === 'PRODUCT') {

            if (!$product_id) throw new Exception("product_id required");

            $stmt = $pdo->prepare("
                SELECT id FROM vehicle_products 
                WHERE id=? AND status='ACTIVE'
            ");
            $stmt->execute([$product_id]);

            if (!$stmt->fetch()) {
                throw new Exception("Invalid product_id");
            }
        }

        /* VEHICLE VALIDATION */
        if ($type === 'VEHICLE') {

            if (!$vehicle_id) throw new Exception("vehicle_id required");

            $stmt = $pdo->prepare("
                SELECT id FROM vehicles 
                WHERE id=? AND status='ACTIVE'
            ");
            $stmt->execute([$vehicle_id]);

            if (!$stmt->fetch()) {
                throw new Exception("Invalid vehicle_id");
            }

            if (in_array($vehicle_id,$vehicle_ids_used)) {
                throw new Exception("Duplicate vehicle in request");
            }

            $vehicle_ids_used[] = $vehicle_id;
        }

        /* CALCULATION */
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

        /* INSERT ITEM */
        $stmt = $pdo->prepare("
            INSERT INTO vehicle_quotation_items
            (quotation_id,type,product_id,vehicle_id,description,
             price_per_day,no_of_days,km_limit,extra_km,extra_km_charge,total)
            VALUES (?,?,?,?,?,?,?,?,?,?,?)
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

    /* =========================
       UPDATE TOTAL
    ========================== */
    $pdo->prepare("
        UPDATE vehicle_quotations
        SET total_amount=?
        WHERE id=?
    ")->execute([$grand_total,$quotation_id]);

    $pdo->commit();

    response(true,"Quotation updated successfully",[
        "quotation_id"=>$quotation_id,
        "total_amount"=>$grand_total
    ]);

} catch (Exception $e) {

    $pdo->rollBack();

    response(false,"Update failed",[
        "error"=>$e->getMessage()
    ],500);
}