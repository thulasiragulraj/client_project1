<?php
ob_start();

/* =========================
   HEADERS
========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: DELETE, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

/* =========================
   PREFLIGHT
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

/* =========================
   DB
========================= */
require_once(__DIR__ . "/../../config/database.php");

/* =========================
   AUTH
========================= */
require_once(__DIR__ . "/../../helpers/auth.php");

/* =========================
   RESPONSE
========================= */
function response($success, $message, $data = null, $code = 200) {
    http_response_code($code);
    echo json_encode([
        "success" => $success,
        "message" => $message,
        "data" => $data
    ]);
    exit;
}

/* =========================
   METHOD CHECK
========================= */
if (!in_array($_SERVER['REQUEST_METHOD'], ['DELETE','POST'])) {
    response(false, "Invalid request method", null, 405);
}

/* =========================
   ROLE CHECK (OWNER ONLY)
========================= */
if ($current_user_role !== 'OWNER') {
    response(false, "Access denied. OWNER only", null, 403);
}

/* =========================
   INPUT
========================= */
$input = json_decode(file_get_contents("php://input"), true);

if (!$input) {
    response(false, "Invalid JSON input", null, 400);
}

$id = intval($input['id'] ?? 0);

if ($id <= 0) {
    response(false, "Valid product ID is required", null, 422);
}

try {

    /* =========================
       CHECK EXISTS
    ========================== */
    $stmt = $pdo->prepare("SELECT id, status FROM vehicle_products WHERE id = ?");
    $stmt->execute([$id]);
    $product = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$product) {
        response(false, "Product not found", null, 404);
    }

    if ($product['status'] === 'INACTIVE') {
        response(false, "Product already deleted", null, 409);
    }

    /* =========================
       SOFT DELETE
    ========================== */
    $stmt = $pdo->prepare("
        UPDATE vehicle_products 
        SET status = 'INACTIVE' 
        WHERE id = ?
    ");
    $stmt->execute([$id]);

    /* =========================
       RESPONSE
    ========================== */
    response(true, "Product deleted successfully");

} catch (Exception $e) {
    response(false, "Server error", [
        "error" => $e->getMessage()
    ], 500);
}