<?php
ob_start();

/* =========================
   HEADERS
========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: DELETE, POST, PATCH, OPTIONS");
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
if (!in_array($_SERVER['REQUEST_METHOD'], ['DELETE','POST','PATCH'])) {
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

$product_id = (int)($input['product_id'] ?? 0);
$variant_id = (int)($input['variant_id'] ?? 0);

if ($product_id <= 0) {
    response(false,"Valid product_id required",null,422);
}

try {

    $pdo->beginTransaction();

    /* =========================
       PRODUCT EXISTS
    ========================= */
    $stmt = $pdo->prepare("
        SELECT id,name,is_active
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
       DELETE SINGLE VARIANT
    ========================= */
    if ($variant_id > 0) {

        $stmt = $pdo->prepare("
            SELECT id,variant_name,is_active
            FROM print_product_variants
            WHERE id = ?
            AND product_id = ?
            FOR UPDATE
        ");
        $stmt->execute([
            $variant_id,
            $product_id
        ]);

        $variant = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$variant) {
            throw new Exception("Variant not found for this product");
        }

        if ((int)$variant['is_active'] === 0) {
            throw new Exception("Variant already inactive");
        }

        $stmt = $pdo->prepare("
            UPDATE print_product_variants
            SET is_active = 0
            WHERE id = ?
        ");
        $stmt->execute([$variant_id]);

        $pdo->commit();

        response(true,"Variant deleted successfully",[
            "product_id" => $product_id,
            "variant_id" => $variant_id,
            "variant_name" => $variant['variant_name'],
            "is_active" => 0
        ]);
    }

    /* =========================
       DELETE FULL PRODUCT
    ========================= */
    $stmt = $pdo->prepare("
        UPDATE print_products
        SET is_active = 0
        WHERE id = ?
    ");
    $stmt->execute([$product_id]);

    $stmt = $pdo->prepare("
        UPDATE print_product_variants
        SET is_active = 0
        WHERE product_id = ?
    ");
    $stmt->execute([$product_id]);

    $pdo->commit();

    response(true,"Product deleted successfully",[
        "product_id" => $product_id,
        "product_name" => $product['name'],
        "variants_deactivated" => true,
        "is_active" => 0
    ]);

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    response(false,"Failed to delete",[
        "error"=>$e->getMessage()
    ],500);
}