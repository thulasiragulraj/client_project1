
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
$variant_id = (int)($_GET['id'] ?? 0);

if ($variant_id <= 0) {
    response(false, "Valid variant id required", null, 422);
}

try {

    $stmt = $pdo->prepare("
        SELECT
            pv.id,
            pv.product_id,
            pv.variant_name,
            pv.size_label,
            pv.material,
            pv.color_type,
            pv.extra_price,
            pv.is_active,

            pp.name AS product_name,
            pp.description AS product_description,
            pp.pricing_type,
            pp.base_price,
            pp.min_qty,
            pp.is_active AS product_is_active,

            pc.id AS category_id,
            pc.name AS category_name

        FROM print_product_variants pv

        INNER JOIN print_products pp
            ON pp.id = pv.product_id

        INNER JOIN print_categories pc
            ON pc.id = pp.category_id

        WHERE pv.id = ?

        LIMIT 1
    ");

    $stmt->execute([$variant_id]);

    $variant = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$variant) {
        response(false, "Variant not found", null, 404);
    }

    response(true, "Variant fetched successfully", $variant);

} catch (Exception $e) {

    response(false, "Failed to fetch variant", [
        "error" => $e->getMessage()
    ], 500);
}

