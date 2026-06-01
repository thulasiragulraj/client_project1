
<?php
ob_start();

/* =========================
   HEADERS
========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: DELETE, PATCH, POST, OPTIONS");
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
if (!in_array($_SERVER['REQUEST_METHOD'], ['DELETE','PATCH','POST'])) {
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

$product_id = (int)($input['product_id'] ?? 0);

if ($product_id <= 0) {
    response(false, "Valid product_id required", null, 422);
}

try {

    $pdo->beginTransaction();

    /* =========================
       LOCK + FETCH PRODUCT
    ========================= */
    $stmt = $pdo->prepare("
        SELECT
            id,
            name,
            is_active
        FROM print_products
        WHERE id = ?
        FOR UPDATE
    ");

    $stmt->execute([$product_id]);

    $product = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$product) {
        throw new Exception("Product not found");
    }

    if ((int)$product['is_active'] === 0) {
        throw new Exception("Product already inactive");
    }

    /* =========================
       DEACTIVATE PRODUCT
    ========================= */
    $stmt = $pdo->prepare("
        UPDATE print_products
        SET is_active = 0
        WHERE id = ?
    ");

    $stmt->execute([$product_id]);

    /* =========================
       DEACTIVATE CHILD VARIANTS
    ========================= */
    $stmt = $pdo->prepare("
        UPDATE print_product_variants
        SET is_active = 0
        WHERE product_id = ?
    ");

    $stmt->execute([$product_id]);

    $affected_variants = $stmt->rowCount();

    $pdo->commit();

    response(true, "Product deleted successfully", [
        "product_id" => $product_id,
        "product_name" => $product['name'],
        "product_is_active" => 0,
        "variants_deactivated" => $affected_variants
    ]);

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    response(false, "Failed to delete product", [
        "error" => $e->getMessage()
    ], 500);
}

