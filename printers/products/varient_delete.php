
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

$variant_id = (int)($input['variant_id'] ?? 0);
$product_id = (int)($input['product_id'] ?? 0); // optional but recommended

if ($variant_id <= 0) {
    response(false, "Valid variant_id required", null, 422);
}

try {

    $pdo->beginTransaction();

    /* =========================
       FETCH + LOCK VARIANT
    ========================= */
    if ($product_id > 0) {

        $stmt = $pdo->prepare("
            SELECT
                id,
                product_id,
                variant_name,
                is_active
            FROM print_product_variants
            WHERE id = ?
              AND product_id = ?
            FOR UPDATE
        ");

        $stmt->execute([$variant_id, $product_id]);

    } else {

        $stmt = $pdo->prepare("
            SELECT
                id,
                product_id,
                variant_name,
                is_active
            FROM print_product_variants
            WHERE id = ?
            FOR UPDATE
        ");

        $stmt->execute([$variant_id]);
    }

    $variant = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$variant) {
        throw new Exception("Variant not found");
    }

    if ((int)$variant['is_active'] === 0) {
        throw new Exception("Variant already inactive");
    }

    /* =========================
       DEACTIVATE VARIANT
    ========================= */
    $stmt = $pdo->prepare("
        UPDATE print_product_variants
        SET is_active = 0
        WHERE id = ?
    ");

    $stmt->execute([$variant_id]);

    $pdo->commit();

    response(true, "Variant deleted successfully", [
        "variant_id"   => $variant_id,
        "product_id"   => (int)$variant['product_id'],
        "variant_name" => $variant['variant_name'],
        "is_active"    => 0
    ]);

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    response(false, "Failed to delete variant", [
        "error" => $e->getMessage()
    ], 500);
}

