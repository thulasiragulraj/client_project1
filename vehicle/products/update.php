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
if (!in_array($_SERVER['REQUEST_METHOD'], ['PUT','PATCH','POST'])) {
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

$id          = intval($input['id'] ?? 0);
$name        = trim($input['name'] ?? '');
$category    = isset($input['category']) ? strtoupper(trim($input['category'])) : null;
$description = isset($input['description']) ? trim($input['description']) : null;
$status      = isset($input['status']) ? strtoupper(trim($input['status'])) : null;

/* =========================
   VALIDATION
========================= */
if ($id <= 0) {
    response(false, "Valid product ID is required", null, 422);
}

$allowed_categories = ['LED','MIC','FLEX','BRANDING','OTHER'];
$allowed_status     = ['ACTIVE','INACTIVE'];

/* =========================
   CHECK PRODUCT EXISTS
========================= */
$stmt = $pdo->prepare("SELECT * FROM vehicle_products WHERE id = ?");
$stmt->execute([$id]);
$product = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$product) {
    response(false, "Product not found", null, 404);
}

/* =========================
   BUILD UPDATE FIELDS
========================= */
$fields = [];
$params = [];

/* ---------- NAME ---------- */
if ($name !== '') {
    if (strlen($name) < 3 || strlen($name) > 150) {
        response(false, "Name must be 3-150 characters", null, 422);
    }

    // Duplicate check
    $stmt = $pdo->prepare("SELECT id FROM vehicle_products WHERE LOWER(name) = LOWER(?) AND id != ?");
    $stmt->execute([$name, $id]);
    if ($stmt->fetch()) {
        response(false, "Product name already exists", null, 409);
    }

    $fields[] = "name = :name";
    $params[':name'] = $name;
}

/* ---------- CATEGORY ---------- */
if ($category !== null) {
    if (!in_array($category, $allowed_categories)) {
        response(false, "Invalid category", null, 422);
    }

    $fields[] = "category = :category";
    $params[':category'] = $category;
}

/* ---------- DESCRIPTION ---------- */
if ($description !== null) {
    if ($description !== '' && strlen($description) > 1000) {
        response(false, "Description too long", null, 422);
    }

    $fields[] = "description = :description";
    $params[':description'] = $description !== '' ? $description : null;
}

/* ---------- STATUS ---------- */
if ($status !== null) {
    if (!in_array($status, $allowed_status)) {
        response(false, "Invalid status", null, 422);
    }

    $fields[] = "status = :status";
    $params[':status'] = $status;
}

/* =========================
   NO FIELDS CHECK
========================= */
if (empty($fields)) {
    response(false, "No fields provided to update", null, 422);
}

try {

    /* =========================
       UPDATE QUERY
    ========================== */
    $sql = "UPDATE vehicle_products SET " . implode(", ", $fields) . " WHERE id = :id";
    $params[':id'] = $id;

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    /* =========================
       FETCH UPDATED DATA
    ========================== */
    $stmt = $pdo->prepare("
        SELECT id, name, category, description, status, created_at
        FROM vehicle_products
        WHERE id = ?
    ");
    $stmt->execute([$id]);

    $updated = $stmt->fetch(PDO::FETCH_ASSOC);

    /* =========================
       RESPONSE
    ========================== */
    response(true, "Product updated successfully", $updated);

} catch (Exception $e) {
    response(false, "Server error", [
        "error" => $e->getMessage()
    ], 500);
}