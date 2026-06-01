<?php
ob_start();

/* =========================
   HEADERS
========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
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
function response($success,$message,$data=null,$code=200){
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
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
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
$product_id = (int)($_GET['id'] ?? 0);

if ($product_id <= 0) {
    response(false,"Valid product id required",null,422);
}

try {

    /* =========================
       FETCH ACTIVE PRODUCT ONLY
    ========================= */
    $stmt = $pdo->prepare("
        SELECT
            pp.*,
            pc.name AS category_name,
            pc.sort_order AS category_sort_order,
            pc.is_active AS category_is_active
        FROM print_products pp
        INNER JOIN print_categories pc
            ON pc.id = pp.category_id
        WHERE pp.id = ?
        AND pp.is_active = 1
        LIMIT 1
    ");

    $stmt->execute([$product_id]);

    $product = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$product) {
        response(false,"Product not found",null,404);
    }

    /* =========================
       FETCH ACTIVE VARIANTS ONLY
    ========================= */
    $stmt = $pdo->prepare("
        SELECT
            id,
            product_id,
            variant_name,
            size_label,
            material,
            color_type,
            extra_price,
            is_active
        FROM print_product_variants
        WHERE product_id = ?
        AND is_active = 1
        ORDER BY id ASC
    ");

    $stmt->execute([$product_id]);

    $variants = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /* =========================
       SUMMARY
    ========================= */
    $variant_count = count($variants);

    response(true,"Product fetched successfully",[
        "product" => $product,
        "variants" => $variants,
        "summary" => [
            "variant_count" => $variant_count,
            "active_variant_count" => $variant_count,
            "inactive_variant_count" => 0
        ]
    ]);

} catch (Exception $e) {

    response(false,"Failed to fetch product",[
        "error" => $e->getMessage()
    ],500);
}