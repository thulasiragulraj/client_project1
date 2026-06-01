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
   RESPONSE
========================= */
function response($success, $message, $data = null, $code = 200){
    http_response_code($code);
    echo json_encode([
        "success"=>$success,
        "message"=>$message,
        "data"=>$data
    ]);
    exit;
}

/* =========================
   METHOD CHECK
========================= */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    response(false,"Invalid request method",null,405);
}

/* =========================
   ROLE CHECK
========================= */
if ($current_user_role !== 'OWNER') {
    response(false,"Access denied. OWNER only",null,403);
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
$variants     = $input['variants'] ?? [];

/* =========================
   VALIDATIONS
========================= */
$allowed_pricing_types = ['PER_UNIT','PER_SQFT','CUSTOM'];
$allowed_color_types   = ['BLACK_WHITE','COLOR'];

if ($category_id <= 0) {
    response(false,"Valid category_id required",null,422);
}

if ($name === '') {
    response(false,"Product name is required",null,422);
}

if (!in_array($pricing_type,$allowed_pricing_types)) {
    response(false,"Invalid pricing_type",null,422);
}

if ($base_price < 0) {
    response(false,"base_price cannot be negative",null,422);
}

if ($min_qty <= 0) {
    response(false,"min_qty must be greater than 0",null,422);
}

if (!in_array($is_active,[0,1],true)) {
    response(false,"is_active must be 0 or 1",null,422);
}

if (!is_array($variants)) {
    response(false,"variants must be array",null,422);
}

try {

    $pdo->beginTransaction();

    /* =========================
       CATEGORY CHECK
    ========================= */
    $stmt = $pdo->prepare("
        SELECT id
        FROM print_categories
        WHERE id = ?
        AND is_active = 1
    ");
    $stmt->execute([$category_id]);

    if (!$stmt->fetch()) {
        throw new Exception("Category not found / inactive");
    }

    /* =========================
       DUPLICATE PRODUCT CHECK
    ========================= */
    $stmt = $pdo->prepare("
        SELECT id
        FROM print_products
        WHERE category_id = ?
        AND LOWER(name)=LOWER(?)
        LIMIT 1
    ");
    $stmt->execute([$category_id,$name]);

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
        ) VALUES (?,?,?,?,?,?,?)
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

    $product_id = $pdo->lastInsertId();

    /* =========================
       INSERT VARIANTS
    ========================= */
    $variant_ids = [];

    foreach ($variants as $index => $variant) {

        $variant_name = trim($variant['variant_name'] ?? '');
        $size_label   = trim($variant['size_label'] ?? '');
        $material     = trim($variant['material'] ?? '');
        $color_type   = strtoupper(trim($variant['color_type'] ?? ''));
        $extra_price  = (float)($variant['extra_price'] ?? 0);
        $variant_active = (int)($variant['is_active'] ?? 1);

        if ($variant_name === '') {
            throw new Exception("Variant name required at row ".($index+1));
        }

        if ($color_type && !in_array($color_type,$allowed_color_types)) {
            throw new Exception("Invalid color_type at row ".($index+1));
        }

        if ($extra_price < 0) {
            throw new Exception("extra_price cannot be negative at row ".($index+1));
        }

        if (!in_array($variant_active,[0,1],true)) {
            throw new Exception("Invalid variant is_active at row ".($index+1));
        }

        /* DUPLICATE VARIANT CHECK */
        $stmt = $pdo->prepare("
            SELECT id
            FROM print_product_variants
            WHERE product_id = ?
            AND LOWER(variant_name)=LOWER(?)
            LIMIT 1
        ");
        $stmt->execute([$product_id,$variant_name]);

        if ($stmt->fetch()) {
            throw new Exception("Duplicate variant name: {$variant_name}");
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
            ) VALUES (?,?,?,?,?,?,?)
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

        $variant_ids[] = (int)$pdo->lastInsertId();
    }

    $pdo->commit();

    response(true,"Product created successfully",[
        "product_id" => (int)$product_id,
        "variant_ids" => $variant_ids
    ],201);

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    response(false,"Failed to create product",[
        "error"=>$e->getMessage()
    ],500);
}