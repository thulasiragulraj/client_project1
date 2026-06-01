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
   RESPONSE HELPER
========================= */
function response($success, $message, $data = null, $code = 200)
{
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
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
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

if (!is_array($input)) {
    response(false, "Invalid JSON payload", null, 400);
}

$id         = (int)($input['id'] ?? 0);
$name       = trim($input['name'] ?? '');
$sort_order = (int)($input['sort_order'] ?? 0);
$is_active  = (int)($input['is_active'] ?? 1);

/* =========================
   VALIDATIONS
========================= */
if ($id <= 0) {
    response(false, "Valid category id is required", null, 422);
}

if ($name === '') {
    response(false, "Category name is required", null, 422);
}

if (mb_strlen($name) > 150) {
    response(false, "Category name max 150 characters", null, 422);
}

if ($sort_order < 0) {
    response(false, "sort_order cannot be negative", null, 422);
}

if (!in_array($is_active, [0, 1], true)) {
    response(false, "is_active must be 0 or 1", null, 422);
}

try {

    $pdo->beginTransaction();

    /* =========================
       CHECK CATEGORY EXISTS
    ========================= */
    $stmt = $pdo->prepare("
        SELECT id
        FROM print_categories
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$id]);

    if (!$stmt->fetch()) {
        throw new Exception("Category not found");
    }

    /* =========================
       DUPLICATE NAME CHECK
    ========================= */
    $stmt = $pdo->prepare("
        SELECT id
        FROM print_categories
        WHERE LOWER(name) = LOWER(?)
          AND id != ?
        LIMIT 1
    ");
    $stmt->execute([$name, $id]);

    if ($stmt->fetch()) {
        throw new Exception("Category name already exists");
    }

    /* =========================
       UPDATE CATEGORY
    ========================= */
    $stmt = $pdo->prepare("
        UPDATE print_categories
        SET
            name = ?,
            sort_order = ?,
            is_active = ?,
            updated_at = NOW()
        WHERE id = ?
    ");

    $stmt->execute([
        $name,
        $sort_order,
        $is_active,
        $id
    ]);

    $pdo->commit();

    response(true, "Print category updated successfully", [
        "id"         => $id,
        "name"       => $name,
        "sort_order" => $sort_order,
        "is_active"  => $is_active
    ]);

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    response(false, "Failed to update category", [
        "error" => $e->getMessage()
    ], 500);
}