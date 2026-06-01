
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
   RESPONSE HELPER
========================= */
function response($success, $message, $data = null, $code = 200){
    http_response_code($code);

    echo json_encode([
        "success" => $success,
        "message" => $message,
        "data"    => $data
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

$product_id   = (int)($input['product_id'] ?? 0);
$variant_name = trim($input['variant_name'] ?? '');
$size_label   = trim($input['size_label'] ?? '');
$material     = trim($input['material'] ?? '');
$color_type   = strtoupper(trim($input['color_type'] ?? ''));
$extra_price  = (float)($input['extra_price'] ?? 0);
$is_active    = (int)($input['is_active'] ?? 1);

/* =========================
   VALIDATIONS
========================= */
$allowed_color_types = ['BLACK_WHITE','COLOR'];

if ($product_id <= 0) {
    response(false, "Valid product_id required", null, 422);
}

if ($variant_name === '') {
    response(false, "Variant name is required", null, 422);
}

if (strlen($variant_name) > 255) {
    response(false, "Variant name too long", null, 422);
}

if ($color_type !== '' && !in_array($color_type, $allowed_color_types, true)) {
    response(false, "Invalid color_type", null, 422);
}

if ($extra_price < 0) {
    response(false, "extra_price cannot be negative", null, 422);
}

if (!in_array($is_active, [0,1], true)) {
    response(false, "is_active must be 0 or 1", null, 422);
}

try {

    $pdo->beginTransaction();

    /* =========================
       PRODUCT EXISTS
    ========================= */
    $stmt = $pdo->prepare("
        SELECT id, is_active
        FROM print_products
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([$product_id]);

    $product = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$product) {
        throw new Exception("Parent product not found");
    }

    if ((int)$product['is_active'] !== 1) {
        throw new Exception("Cannot create variant for inactive product");
    }

    /* =========================
       DUPLICATE CHECK
    ========================= */
    $stmt = $pdo->prepare("
        SELECT id
        FROM print_product_variants
        WHERE product_id = ?
          AND LOWER(variant_name) = LOWER(?)
        LIMIT 1
    ");

    $stmt->execute([
        $product_id,
        $variant_name
    ]);

    if ($stmt->fetch()) {
        throw new Exception("Variant already exists for this product");
    }

    /* =========================
       INSERT VARIANT
    ========================= */
    $stmt = $pdo->prepare("
        INSERT INTO print_product_variants (
            product_id,
            variant_name,
            size_label,
            material,
            color_type,
            extra_price,
            is_active
        ) VALUES (?, ?, ?, ?, ?, ?, ?)
    ");

    $stmt->execute([
        $product_id,
        $variant_name,
        $size_label ?: null,
        $material ?: null,
        $color_type ?: null,
        $extra_price,
        $is_active
    ]);

    $variant_id = (int)$pdo->lastInsertId();

    $pdo->commit();

    response(true, "Variant created successfully", [
        "variant_id" => $variant_id,
        "product_id" => $product_id
    ], 201);

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    response(false, "Failed to create variant", [
        "error" => $e->getMessage()
    ], 500);
}

