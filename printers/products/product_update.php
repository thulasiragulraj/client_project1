
<?php
ob_start();

/* =========================
   HEADERS
========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: PUT, PATCH, POST, OPTIONS");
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
   METHOD VALIDATION
========================= */
if (!in_array($_SERVER['REQUEST_METHOD'], ['PUT','PATCH','POST'])) {
    response(false, "Invalid request method", null, 405);
}

/* =========================
   ROLE VALIDATION
========================= */
if ($current_user_role !== 'OWNER') {
    response(false, "Access denied. OWNER only", null, 403);
}

/* =========================
   INPUT
========================= */
$input = json_decode(file_get_contents("php://input"), true);

$product_id   = (int)($input['id'] ?? 0);
$category_id  = (int)($input['category_id'] ?? 0);
$name         = trim($input['name'] ?? '');
$description  = trim($input['description'] ?? '');
$pricing_type = strtoupper(trim($input['pricing_type'] ?? ''));
$base_price   = (float)($input['base_price'] ?? 0);
$min_qty      = (int)($input['min_qty'] ?? 1);
$is_active    = (int)($input['is_active'] ?? 1);

/* =========================
   VALIDATIONS
========================= */
$allowed_pricing_types = ['PER_UNIT','PER_SQFT','CUSTOM'];

if ($product_id <= 0) {
    response(false, "Valid product id required", null, 422);
}

if ($category_id <= 0) {
    response(false, "Valid category_id required", null, 422);
}

if ($name === '') {
    response(false, "Product name is required", null, 422);
}

if (strlen($name) > 255) {
    response(false, "Product name too long", null, 422);
}

if (!in_array($pricing_type, $allowed_pricing_types, true)) {
    response(false, "Invalid pricing_type", null, 422);
}

if ($base_price < 0) {
    response(false, "base_price cannot be negative", null, 422);
}

if ($min_qty <= 0) {
    response(false, "min_qty must be greater than 0", null, 422);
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
        SELECT id
        FROM print_products
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$product_id]);

    if (!$stmt->fetch()) {
        throw new Exception("Product not found");
    }

    /* =========================
       CATEGORY EXISTS
    ========================= */
    $stmt = $pdo->prepare("
        SELECT id
        FROM print_categories
        WHERE id = ?
          AND is_active = 1
        LIMIT 1
    ");
    $stmt->execute([$category_id]);

    if (!$stmt->fetch()) {
        throw new Exception("Category not found / inactive");
    }

    /* =========================
       DUPLICATE CHECK
    ========================= */
    $stmt = $pdo->prepare("
        SELECT id
        FROM print_products
        WHERE category_id = ?
          AND LOWER(name) = LOWER(?)
          AND id != ?
        LIMIT 1
    ");

    $stmt->execute([
        $category_id,
        $name,
        $product_id
    ]);

    if ($stmt->fetch()) {
        throw new Exception("Another product with same name already exists in this category");
    }

    /* =========================
       UPDATE PRODUCT
    ========================= */
    $stmt = $pdo->prepare("
        UPDATE print_products
        SET
            category_id = ?,
            name = ?,
            description = ?,
            pricing_type = ?,
            base_price = ?,
            min_qty = ?,
            is_active = ?
        WHERE id = ?
    ");

    $stmt->execute([
        $category_id,
        $name,
        $description ?: null,
        $pricing_type,
        $base_price,
        $min_qty,
        $is_active,
        $product_id
    ]);

    $pdo->commit();

    response(true, "Product updated successfully", [
        "product_id" => $product_id
    ]);

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    response(false, "Failed to update product", [
        "error" => $e->getMessage()
    ], 500);
}

