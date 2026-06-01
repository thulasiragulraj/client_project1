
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

$product_id    = (int)($input['id'] ?? 0);
$category_id   = (int)($input['category_id'] ?? 0);
$name          = trim($input['name'] ?? '');
$description   = trim($input['description'] ?? '');
$pricing_type  = strtoupper(trim($input['pricing_type'] ?? ''));
$base_price    = (float)($input['base_price'] ?? 0);
$min_qty       = (int)($input['min_qty'] ?? 1);
$is_active     = (int)($input['is_active'] ?? 1);
$variants      = $input['variants'] ?? [];

/* =========================
   VALIDATIONS
========================= */
$allowed_pricing_types = ['PER_UNIT','PER_SQFT','CUSTOM'];
$allowed_color_types   = ['BLACK_WHITE','COLOR'];

if ($product_id <= 0) {
    response(false, "Valid product id required", null, 422);
}

if ($category_id <= 0) {
    response(false, "Valid category_id required", null, 422);
}

if ($name === '') {
    response(false, "Product name is required", null, 422);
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

if (!is_array($variants)) {
    response(false, "variants must be array", null, 422);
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
       PRODUCT DUPLICATE CHECK
    ========================= */
    $stmt = $pdo->prepare("
        SELECT id
        FROM print_products
        WHERE category_id = ?
          AND LOWER(name) = LOWER(?)
          AND id != ?
        LIMIT 1
    ");
    $stmt->execute([$category_id, $name, $product_id]);

    if ($stmt->fetch()) {
        throw new Exception("Another product with same name exists");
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

    /* =========================
       VARIANT PROCESSING
    ========================= */
    $payload_variant_names = [];
    $affected_variant_ids  = [];

    foreach ($variants as $index => $variant) {

        $variant_id     = (int)($variant['id'] ?? 0);
        $variant_name   = trim($variant['variant_name'] ?? '');
        $size_label     = trim($variant['size_label'] ?? '');
        $material       = trim($variant['material'] ?? '');
        $color_type     = strtoupper(trim($variant['color_type'] ?? ''));
        $extra_price    = (float)($variant['extra_price'] ?? 0);
        $variant_active = (int)($variant['is_active'] ?? 1);

        if ($variant_name === '') {
            throw new Exception("Variant name required at row ".($index+1));
        }

        if (in_array(strtolower($variant_name), $payload_variant_names, true)) {
            throw new Exception("Duplicate variant name in payload: {$variant_name}");
        }

        $payload_variant_names[] = strtolower($variant_name);

        if ($color_type !== '' && !in_array($color_type, $allowed_color_types, true)) {
            throw new Exception("Invalid color_type at row ".($index+1));
        }

        if ($extra_price < 0) {
            throw new Exception("extra_price cannot be negative at row ".($index+1));
        }

        if (!in_array($variant_active, [0,1], true)) {
            throw new Exception("Invalid variant is_active at row ".($index+1));
        }

        /* =========================
           UPDATE EXISTING VARIANT
        ========================= */
        if ($variant_id > 0) {

            $stmt = $pdo->prepare("
                SELECT id
                FROM print_product_variants
                WHERE id = ?
                  AND product_id = ?
                LIMIT 1
            ");
            $stmt->execute([$variant_id, $product_id]);

            if (!$stmt->fetch()) {
                throw new Exception("Variant ID {$variant_id} not found for this product");
            }

            /* DB DUPLICATE CHECK */
            $stmt = $pdo->prepare("
                SELECT id
                FROM print_product_variants
                WHERE product_id = ?
                  AND LOWER(variant_name) = LOWER(?)
                  AND id != ?
                LIMIT 1
            ");
            $stmt->execute([$product_id, $variant_name, $variant_id]);

            if ($stmt->fetch()) {
                throw new Exception("Duplicate variant name exists: {$variant_name}");
            }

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
                $variant_active,
                $variant_id
            ]);

            $affected_variant_ids[] = $variant_id;
        }

        /* =========================
           INSERT NEW VARIANT
        ========================= */
        else {

            /* DB DUPLICATE CHECK */
            $stmt = $pdo->prepare("
                SELECT id
                FROM print_product_variants
                WHERE product_id = ?
                  AND LOWER(variant_name) = LOWER(?)
                LIMIT 1
            ");
            $stmt->execute([$product_id, $variant_name]);

            if ($stmt->fetch()) {
                throw new Exception("Variant already exists: {$variant_name}");
            }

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
                $variant_active
            ]);

            $affected_variant_ids[] = (int)$pdo->lastInsertId();
        }
    }

    $pdo->commit();

    response(true, "Product updated successfully", [
        "product_id" => $product_id,
        "variant_ids" => $affected_variant_ids
    ]);

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    response(false, "Failed to update product", [
        "error" => $e->getMessage()
    ], 500);
}

