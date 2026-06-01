<?php
ob_start();

/* =========================
   HEADERS
========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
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
   METHOD CHECK
========================= */
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    response(false,"Invalid request method",null,405);
}

/* =========================
   ROLE CHECK
========================= */
if ($current_user_role !== 'OWNER') {
    response(false,"Access denied. OWNER only",null,403);
}

/* =========================
   INPUT
========================= */
$quotation_id = (int)($_GET['quotation_id'] ?? 0);

if ($quotation_id <= 0) {
    response(false,"Valid quotation_id required",null,422);
}

try {

    /* =========================
       FETCH QUOTATION HEADER
    ========================== */
    $stmt = $pdo->prepare("
        SELECT 
            q.id,
            q.customer_id,
            c.name AS customer_name,
            c.phone,
            c.email,
            c.address,
            q.from_date,
            q.to_date,
            q.total_days,
            q.total_amount,
            q.status,
            q.created_at
        FROM vehicle_quotations q
        JOIN customers c ON c.id = q.customer_id
        WHERE q.id = ?
    ");
    $stmt->execute([$quotation_id]);
    $quotation = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$quotation) {
        response(false,"Quotation not found",null,404);
    }

    /* =========================
       FETCH ITEMS
    ========================== */
    $stmt = $pdo->prepare("
        SELECT 
            qi.id,
            qi.type,
            qi.product_id,
            qi.vehicle_id,
            qi.description,
            qi.price_per_day,
            qi.no_of_days,
            qi.km_limit,
            qi.extra_km,
            qi.extra_km_charge,
            qi.total,

            vp.name AS product_name,
            v.vehicle_name,
            v.vehicle_number

        FROM vehicle_quotation_items qi
        LEFT JOIN vehicle_products vp ON vp.id = qi.product_id
        LEFT JOIN vehicles v ON v.id = qi.vehicle_id
        WHERE qi.quotation_id = ?
        ORDER BY qi.id ASC
    ");
    $stmt->execute([$quotation_id]);
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /* =========================
       FORMAT ITEMS
    ========================== */
    $formatted_items = [];

    foreach ($items as $row) {

        $display_name = $row['type'] === 'VEHICLE'
            ? ($row['vehicle_name']." (".$row['vehicle_number'].")")
            : $row['product_name'];

        $formatted_items[] = [
            "id" => (int)$row['id'],
            "type" => $row['type'],
            "product_id" => $row['product_id'] ? (int)$row['product_id'] : null,
            "vehicle_id" => $row['vehicle_id'] ? (int)$row['vehicle_id'] : null,
            "name" => $display_name,
            "description" => $row['description'],
            "price_per_day" => (float)$row['price_per_day'],
            "no_of_days" => (int)$row['no_of_days'],
            "km_limit" => (int)$row['km_limit'],
            "extra_km" => (int)$row['extra_km'],
            "extra_km_charge" => (float)$row['extra_km_charge'],
            "total" => (float)$row['total']
        ];
    }

    /* =========================
       FINAL RESPONSE
    ========================== */
    response(true,"Quotation details fetched",[
        "quotation" => [
            "id" => (int)$quotation['id'],
            "customer_id" => (int)$quotation['customer_id'],
            "customer_name" => $quotation['customer_name'],
            "phone" => $quotation['phone'],
            "email" => $quotation['email'],
            "address" => $quotation['address'],
            "from_date" => $quotation['from_date'],
            "to_date" => $quotation['to_date'],
            "total_days" => (int)$quotation['total_days'],
            "total_amount" => (float)$quotation['total_amount'],
            "status" => $quotation['status'],
            "created_at" => $quotation['created_at']
        ],
        "items" => $formatted_items
    ]);

} catch (Exception $e) {
    response(false,"Server error",["error"=>$e->getMessage()],500);
}