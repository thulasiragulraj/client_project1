<?php
ob_start();

/* =========================
   HEADERS
========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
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
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    response(false, "Invalid request method", null, 405);
}

/* =========================
   INPUT
========================= */
$work_id = (int)($_GET['work_id'] ?? 0);

if ($work_id <= 0) {
    response(false, "Valid work_id required", null, 422);
}

/* =========================
   FETCH WORK + DRIVER + QUOTATION
========================= */
$stmt = $pdo->prepare("
    SELECT 
        vw.*,
        u.name AS driver_name,
        u.mobile AS driver_mobile,
        vq.customer_id,
        vq.from_date,
        vq.to_date,
        vq.total_days,
        vq.total_amount
    FROM vehicle_works vw
    JOIN users u ON vw.driver_id = u.id
    JOIN vehicle_quotations vq ON vw.quotation_id = vq.id
    WHERE vw.id = ?
");
$stmt->execute([$work_id]);

$work = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$work) {
    response(false, "Work not found", null, 404);
}

/* =========================
   ROLE CHECK
========================= */
if ($current_user_role === 'DRIVER' && $work['driver_id'] != $current_user_id) {
    response(false, "Access denied. Not your work", null, 403);
}

/* =========================
   FETCH QUOTATION ITEMS
========================= */
$stmt = $pdo->prepare("
    SELECT 
        id,
        type,
        product_id,
        vehicle_id,
        description,
        price_per_day,
        no_of_days,
        km_limit,
        extra_km,
        extra_km_charge,
        total
    FROM vehicle_quotation_items
    WHERE quotation_id = ?
");
$stmt->execute([$work['quotation_id']]);

$items = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   STRUCTURE RESPONSE
========================= */
$data = [
    "work" => [
        "id" => (int)$work['id'],
        "quotation_id" => (int)$work['quotation_id'],
        "driver_id" => (int)$work['driver_id'],
        "driver_name" => $work['driver_name'],
        "driver_mobile" => $work['driver_mobile'],
        "start_date" => $work['start_date'],
        "end_date" => $work['end_date'],
        "start_km" => (int)$work['start_km'],
        "end_km" => (int)$work['end_km'],
        "actual_km" => (int)$work['actual_km'],
        "status" => $work['status'],
        "created_at" => $work['created_at']
    ],
    "quotation" => [
        "customer_id" => (int)$work['customer_id'],
        "from_date" => $work['from_date'],
        "to_date" => $work['to_date'],
        "total_days" => (int)$work['total_days'],
        "total_amount" => (float)$work['total_amount']
    ],
    "items" => $items
];

/* =========================
   RESPONSE
========================= */
response(true, "Work details fetched successfully", $data);