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
        "message" => "Only admin can add products"
    ]);
    exit;
}

/* ===============================
   INPUT COLLECTION (FORM DATA)
================================ */
$product_name = isset($_POST['product_name'])
    ? strtolower(trim($_POST['product_name']))
    : '';

$product_type = isset($_POST['product_type'])
    ? strtoupper(trim($_POST['product_type']))
    : '';

$location = isset($_POST['location'])
    ? strtolower(trim($_POST['location']))
    : null;

$size = isset($_POST['size'])
    ? strtolower(trim($_POST['size']))
    : null;
/*
$price_per_day = $_POST['price_per_day'] ?? null;
$gst_percentage = $_POST['gst_percentage'] ?? 18;*/

/* ===============================
   REQUIRED FIELD VALIDATION
================================ */
if ($product_name === '') {
    echo json_encode(["success"=>false,"message"=>"product_name field missing"]);
    exit;
}

if ($product_type === '') {
    echo json_encode(["success"=>false,"message"=>"product_type field missing"]);
    exit;
}
/*
if ($price_per_day === null || !is_numeric($price_per_day) || $price_per_day < 0) {
    echo json_encode([
        "success"=>false,
        "message"=>"price_per_day must be a valid positive number"
    ]);
    exit;
}
*/
/* ===============================
   PRODUCT TYPE VALIDATION
================================ */
$allowed_types = ['LED','PLACE_RENT'];

if (!in_array($product_type, $allowed_types)) {
    echo json_encode([
        "success"=>false,
        "message"=>"Invalid product_type"
    ]);
    exit;
}

/* ===============================
   GST VALIDATION (0% to 30% ONLY)
================================ */
/*
if (!is_numeric($gst_percentage)) {
    echo json_encode([
        "success"=>false,
        "message"=>"gst_percentage must be a valid number"
    ]);
    exit;
}

$gst_percentage = (float)$gst_percentage;

if ($gst_percentage < 0 || $gst_percentage > 30) {
    echo json_encode([
        "success"=>false,
        "message"=>"gst_percentage cannot be greater than 30%"
    ]);
    exit;
}
*/
/* ===============================
   DUPLICATE CHECK
================================ */
if ($product_type === 'LED') {

    $dup = $pdo->prepare("
        SELECT id FROM products
        WHERE product_name = ?
          AND product_type = 'LED'
          AND status = 'ACTIVE'
        LIMIT 1
    ");
    $dup->execute([$product_name]);

} else { // PLACE_RENT

    if (!$location) {
        echo json_encode([
            "success"=>false,
            "message"=>"location field missing for PLACE_RENT"
        ]);
        exit;
    }

    $dup = $pdo->prepare("
        SELECT id FROM products
        WHERE product_name = ?
          AND location = ?
          AND product_type = 'PLACE_RENT'
          AND status = 'ACTIVE'
        LIMIT 1
    ");
    $dup->execute([$product_name, $location]);
}

if ($dup->fetch()) {
    http_response_code(409);
    echo json_encode([
        "success" => false,
        "message" => "Product already exists"
    ]);
    exit;
}

/* ===============================
   INSERT PRODUCT
================================ */
try {

    $insert = $pdo->prepare("
        INSERT INTO products
        (product_name, product_type, location, size)
        VALUES (?, ?, ?, ?)
    ");

    $insert->execute([
        $product_name,
        $product_type,
        $location,
        $size
    ]);

    $product_id = (int)$pdo->lastInsertId();

    /* ===============================
       FETCH INSERTED PRODUCT
    =============================== */
    $fetch = $pdo->prepare("
        SELECT
            id,
            product_name,
            product_type,
            location,
            size,
            status,
            created_at
        FROM products
        WHERE id = ?
        LIMIT 1
    ");
    $fetch->execute([$product_id]);
    $product = $fetch->fetch(PDO::FETCH_ASSOC);

    echo json_encode([
        "success" => true,
        "message" => "Product added successfully",
        "data" => $product
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Product add failed",
        "error" => $e->getMessage()
    ]);
}
