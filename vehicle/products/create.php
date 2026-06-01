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
   DB
========================= */
require_once("../../config/database.php");
require_once("../../helpers/auth.php");

/* =========================
   RESPONSE FUNCTION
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
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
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

$name        = trim($input['name'] ?? '');
$category    = strtoupper(trim($input['category'] ?? 'OTHER'));
$description = trim($input['description'] ?? '');

/* =========================
   VALIDATION
========================= */
if ($name === '') {
    response(false, "Product name is required", null, 422);
}

if (strlen($name) < 3 || strlen($name) > 150) {
    response(false, "Product name must be between 3 and 150 characters", null, 422);
}

/* =========================
   CATEGORY VALIDATION
========================= */
$allowed_categories = ['LED','MIC','FLEX','BRANDING','OTHER'];

if (!in_array($category, $allowed_categories)) {
    response(false, "Invalid category. Allowed: LED, MIC, FLEX, BRANDING, OTHER", null, 422);
}

/* =========================
   DESCRIPTION LIMIT
========================= */
if ($description !== '' && strlen($description) > 1000) {
    response(false, "Description too long (max 1000 characters)", null, 422);
}

try {

    /* =========================
       DUPLICATE CHECK
    ========================== */
    $stmt = $pdo->prepare("SELECT id FROM vehicle_products WHERE LOWER(name) = LOWER(?)");
    $stmt->execute([$name]);

    if ($stmt->fetch()) {
        response(false, "Product already exists", null, 409);
    }

    /* =========================
       INSERT
    ========================== */
    $stmt = $pdo->prepare("
        INSERT INTO vehicle_products 
        (name, category, description, status, created_at)
        VALUES (?, ?, ?, 'ACTIVE', NOW())
    ");

    $stmt->execute([
        $name,
        $category,
        $description !== '' ? $description : null
    ]);

    /* =========================
       FETCH CREATED DATA
    ========================== */
    $product_id = $pdo->lastInsertId();

    $stmt = $pdo->prepare("
        SELECT id, name, category, description, status, created_at
        FROM vehicle_products
        WHERE id = ?
    ");
    $stmt->execute([$product_id]);

    $product = $stmt->fetch(PDO::FETCH_ASSOC);

    /* =========================
       SUCCESS RESPONSE
    ========================== */
    response(true, "Product created successfully", $product, 201);

} catch (Exception $e) {
    response(false, "Server error", [
        "error" => $e->getMessage()
    ], 500);
}