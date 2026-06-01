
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
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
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
$product_id = (int)($_GET['id'] ?? 0);

if ($product_id <= 0) {
    response(false, "Valid product id required", null, 422);
}

try {

    $stmt = $pdo->prepare("
        SELECT
            pp.id,
            pp.category_id,
            pp.name,
            pp.description,
            pp.pricing_type,
            pp.base_price,
            pp.min_qty,
            pp.is_active,
            pp.created_at,

            pc.name AS category_name,

            (
                SELECT COUNT(*)
                FROM print_product_variants pv
                WHERE pv.product_id = pp.id
            ) AS variant_count,

            (
                SELECT COUNT(*)
                FROM print_product_variants pv
                WHERE pv.product_id = pp.id
                  AND pv.is_active = 1
            ) AS active_variant_count

        FROM print_products pp

        INNER JOIN print_categories pc
            ON pc.id = pp.category_id

        WHERE pp.id = ?

        LIMIT 1
    ");

    $stmt->execute([$product_id]);

    $product = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$product) {
        response(false, "Product not found", null, 404);
    }

    response(true, "Product fetched successfully", $product);

} catch (Exception $e) {

    response(false, "Failed to fetch product", [
        "error" => $e->getMessage()
    ], 500);
}

