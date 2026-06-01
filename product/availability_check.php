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
    echo json_encode([
        "success" => false,
        "message" => "Invalid request method"
    ]);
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
   INPUT COLLECTION
=============================== */
$product_id = $_POST['product_id'] ?? null;
$from_date  = $_POST['from_date'] ?? null;
$to_date    = $_POST['to_date'] ?? null;

/* ===============================
   REQUIRED FIELD VALIDATION
=============================== */
if (!$product_id || !is_numeric($product_id)) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "product_id field missing or invalid"
    ]);
    exit;
}

if (!$from_date || !$to_date) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "from_date and to_date are required"
    ]);
    exit;
}

/* ===============================
   DATE VALIDATION
=============================== */
if (!strtotime($from_date) || !strtotime($to_date)) {
    echo json_encode([
        "success" => false,
        "message" => "Invalid date format"
    ]);
    exit;
}

if ($from_date > $to_date) {
    echo json_encode([
        "success" => false,
        "message" => "from_date cannot be greater than to_date"
    ]);
    exit;
}

/* ===============================
   CHECK PRODUCT EXISTS & ACTIVE
=============================== */
$checkProduct = $pdo->prepare("
    SELECT id, product_name, status
    FROM products
    WHERE id = ?
    LIMIT 1
");
$checkProduct->execute([$product_id]);
$product = $checkProduct->fetch(PDO::FETCH_ASSOC);

if (!$product) {
    http_response_code(404);
    echo json_encode([
        "success" => false,
        "message" => "Product not found"
    ]);
    exit;
}

if ($product['status'] !== 'ACTIVE') {
    echo json_encode([
        "success" => true,
        "available" => false,
        "reason" => "Product inactive"
    ]);
    exit;
}

/* ===============================
   AVAILABILITY CHECK (CORRECT LOGIC)
=============================== */
try {

    $stmt = $pdo->prepare("
        SELECT COUNT(*) AS cnt
        FROM product_bookings
        WHERE product_id = ?
          AND status = 'BOOKED'
          AND from_date <= ?
          AND to_date   >= ?
    ");

    $stmt->execute([
        $product_id,
        $to_date,
        $from_date
    ]);

    $count = (int)$stmt->fetchColumn();

    echo json_encode([
        "success"   => true,
        "available" => $count === 0,
        "data" => [
            "product_id"   => (int)$product_id,
            "product_name" => $product['product_name'],
            "from_date"    => $from_date,
            "to_date"      => $to_date,
            "conflicts"    => $count
        ]
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Availability check failed"
    ]);
}
