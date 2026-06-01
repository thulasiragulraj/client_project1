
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
   METHOD CHECK
========================= */
if (!in_array($_SERVER['REQUEST_METHOD'], ['PUT','PATCH','POST'])) {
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

$variant_id   = (int)($input['id'] ?? 0);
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

if ($variant_id <= 0) {
    response(false, "Valid variant id required", null, 422);
}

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
        SELECT id
        FROM print_products
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$product_id]);

    if (!$stmt->fetch()) {
        throw new Exception("Parent product not found");
    }

    /* =========================
       VARIANT EXISTS + BELONGS TO PRODUCT
    ========================= */
    $stmt = $pdo->prepare("
        SELECT id
        FROM print_product_variants
        WHERE id = ?
          AND product_id = ?
        LIMIT 1
    ");
    $stmt->execute([$variant_id, $product_id]);

    if (!$stmt->fetch()) {
        throw new Exception("Variant not found for this product");
    }

    /* =========================
       DUPLICATE CHECK
    ========================= */
    $stmt = $pdo->prepare("
        SELECT id
        FROM print_product_variants
        WHERE product_id = ?
          AND LOWER(variant_name) = LOWER(?)
          AND id != ?
        LIMIT 1
    ");

    $stmt->execute([
        $product_id,
        $variant_name,
        $variant_id
    ]);

    if ($stmt->fetch()) {
        throw new Exception("Another variant with same name already exists for this product");
    }

    /* =========================
       UPDATE VARIANT
    ========================= */
    $stmt = $pdo->prepare("
        UPDATE print_product_variants
        SET
            variant_name = ?,
            size_label = ?,
            material = ?,
            color_type = ?,
            extra_price = ?,
            is_active = ?
        WHERE id = ?
    ");

    $stmt->execute([
        $variant_name,
        $size_label ?: null,
        $material ?: null,
        $color_type ?: null,
        $extra_price,
        $is_active,
        $variant_id
    ]);

    $pdo->commit();

    response(true, "Variant updated successfully", [
        "variant_id" => $variant_id,
        "product_id" => $product_id
    ]);

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    response(false, "Failed to update variant", [
        "error" => $e->getMessage()
    ], 500);
}

