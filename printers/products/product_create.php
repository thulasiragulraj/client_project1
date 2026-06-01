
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

$category_id  = (int)($input['category_id'] ?? 0);
$name         = trim($input['name'] ?? '');
$description  = trim($input['description'] ?? '');
$pricing_type = strtoupper(trim($input['pricing_type'] ?? 'PER_UNIT'));
$base_price   = (float)($input['base_price'] ?? 0);
$min_qty      = (int)($input['min_qty'] ?? 1);
$is_active    = (int)($input['is_active'] ?? 1);

/* =========================
   VALIDATIONS
========================= */
$allowed_pricing_types = ['PER_UNIT','PER_SQFT','CUSTOM'];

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
        LIMIT 1
    ");

    $stmt->execute([
        $category_id,
        $name
    ]);

    if ($stmt->fetch()) {
        throw new Exception("Product already exists in this category");
    }

    /* =========================
       INSERT PRODUCT
    ========================= */
    $stmt = $pdo->prepare("
        INSERT INTO print_products (
            category_id,
            name,
            description,
            pricing_type,
            base_price,
            min_qty,
            is_active
        ) VALUES (?, ?, ?, ?, ?, ?, ?)
    ");

    $stmt->execute([
        $category_id,
        $name,
        $description ?: null,
        $pricing_type,
        $base_price,
        $min_qty,
        $is_active
    ]);

    $product_id = (int)$pdo->lastInsertId();

    $pdo->commit();

    response(true, "Product created successfully", [
        "product_id" => $product_id
    ], 201);

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    response(false, "Failed to create product", [
        "error" => $e->getMessage()
    ], 500);
}

