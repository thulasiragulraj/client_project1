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
================================ */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        "success" => false,
        "message" => "Invalid request method"
    ]);
    exit;
}

/* ===============================
   ROLE VALIDATION (OWNER ONLY)
================================ */
if ($current_user_role !== 'OWNER') {
    http_response_code(403);
    echo json_encode([
        "success" => false,
        "message" => "Only admin can update products"
    ]);
    exit;
}

/* ===============================
   INPUT
================================ */
$product_id = $_POST['product_id'] ?? null;

if (!$product_id || !is_numeric($product_id)) {
    echo json_encode([
        "success"=>false,
        "message"=>"product_id missing or invalid"
    ]);
    exit;
}

/* ===============================
   FETCH EXISTING
================================ */
$stmt = $pdo->prepare("SELECT * FROM products WHERE id = ? LIMIT 1");
$stmt->execute([$product_id]);
$existing = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$existing) {
    http_response_code(404);
    echo json_encode([
        "success"=>false,
        "message"=>"Product not found"
    ]);
    exit;
}

/* ===============================
   UPDATE VALUES (ONLY REQUIRED FIELDS)
================================ */
$product_name = isset($_POST['product_name'])
    ? strtolower(trim($_POST['product_name']))
    : $existing['product_name'];

$product_type = isset($_POST['product_type'])
    ? strtoupper(trim($_POST['product_type']))
    : $existing['product_type'];

$location = array_key_exists('location', $_POST)
    ? strtolower(trim($_POST['location']))
    : $existing['location'];

$size = array_key_exists('size', $_POST)
    ? strtolower(trim($_POST['size']))
    : $existing['size'];

$status = isset($_POST['status'])
    ? strtoupper(trim($_POST['status']))
    : $existing['status'];

/* ===============================
   VALIDATIONS
================================ */
$allowed_types = ['LED','PLACE_RENT'];
$allowed_status = ['ACTIVE','INACTIVE'];

if (!in_array($product_type, $allowed_types)) {
    echo json_encode(["success"=>false,"message"=>"Invalid product_type"]);
    exit;
}

if (!in_array($status, $allowed_status)) {
    echo json_encode(["success"=>false,"message"=>"Invalid status"]);
    exit;
}

/* ===============================
   PLACE_RENT VALIDATION
================================ */
if ($product_type === 'PLACE_RENT' && !$location) {
    echo json_encode([
        "success"=>false,
        "message"=>"location required for PLACE_RENT"
    ]);
    exit;
}

/* ===============================
   DUPLICATE CHECK
================================ */
if ($product_type === 'LED') {

    $dup = $pdo->prepare("
        SELECT id FROM products
        WHERE product_name = ?
          AND product_type = 'LED'
          AND status = 'ACTIVE'
          AND id != ?
        LIMIT 1
    ");
    $dup->execute([$product_name, $product_id]);

} else {

    $dup = $pdo->prepare("
        SELECT id FROM products
        WHERE product_name = ?
          AND location = ?
          AND product_type = 'PLACE_RENT'
          AND status = 'ACTIVE'
          AND id != ?
        LIMIT 1
    ");
    $dup->execute([$product_name, $location, $product_id]);
}

if ($dup->fetch()) {
    http_response_code(409);
    echo json_encode([
        "success"=>false,
        "message"=>"Product already exists"
    ]);
    exit;
}

/* ===============================
   UPDATE QUERY
================================ */
try {

    $update = $pdo->prepare("
        UPDATE products SET
            product_name = ?,
            product_type = ?,
            location     = ?,
            size         = ?,
            status       = ?
        WHERE id = ?
    ");

    $update->execute([
        $product_name,
        $product_type,
        $location ?: null,
        $size ?: null,
        $status,
        $product_id
    ]);

    echo json_encode([
        "success" => true,
        "message" => "Product updated successfully"
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "success"=>false,
        "message"=>"Update failed",
        "error"=>$e->getMessage()
    ]);
}