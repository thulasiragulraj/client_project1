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

/* ===============================
   ROLE VALIDATION (OWNER ONLY)
=============================== */
if ($current_user_role !== 'OWNER') {
    http_response_code(403);
    echo json_encode([
        "success" => false,
        "message" => "Only admin can delete products"
    ]);
    exit;
}

/* ===============================
   INPUT VALIDATION
=============================== */
$product_id = $_POST['product_id'] ?? null;

if (!$product_id || !is_numeric($product_id)) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "product_id field missing or invalid"
    ]);
    exit;
}

/* ===============================
   CHECK PRODUCT EXISTS
=============================== */
$check = $pdo->prepare("
    SELECT id, status
    FROM products
    WHERE id = ?
    LIMIT 1
");
$check->execute([$product_id]);
$product = $check->fetch(PDO::FETCH_ASSOC);

if (!$product) {
    http_response_code(404);
    echo json_encode([
        "success" => false,
        "message" => "Product not found"
    ]);
    exit;
}

/* ===============================
   ALREADY INACTIVE CHECK
=============================== */
if ($product['status'] === 'INACTIVE') {
    echo json_encode([
        "success" => false,
        "message" => "Product already inactive"
    ]);
    exit;
}

/* ===============================
   SOFT DELETE (DEACTIVATE)
=============================== */
try {

    $stmt = $pdo->prepare("
        UPDATE products
        SET status = 'INACTIVE'
        WHERE id = ?
    ");
    $stmt->execute([$product_id]);

    echo json_encode([
        "success" => true,
        "message" => "Product deactivated successfully",
        "data" => [
            "product_id" => (int)$product_id,
            "status" => "INACTIVE"
        ]
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Product delete failed"
    ]);
}
