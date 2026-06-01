<?php
ob_start();

/* =========================
   HEADERS
========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: PUT, POST, OPTIONS");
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
require_once("../config/database.php");
require_once("../helpers/auth.php");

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
   METHOD
========================= */
if (!in_array($_SERVER['REQUEST_METHOD'], ['PUT','POST'])) {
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

$id          = $input['id'] ?? null;
$name        = isset($input['name']) ? trim($input['name']) : null;
$description = isset($input['description']) ? trim($input['description']) : null;
$status      = isset($input['status']) ? strtoupper($input['status']) : null;

if (!$id || !is_numeric($id)) {
    response(false, "Valid unit id required", null, 422);
}

/* =========================
   CHECK EXISTS
========================= */
$stmt = $pdo->prepare("SELECT * FROM units WHERE id = ?");
$stmt->execute([$id]);
$unit = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$unit) {
    response(false, "Unit not found", null, 404);
}

/* =========================
   VALIDATION
========================= */
if ($name !== null) {
    if ($name === '') {
        response(false, "Name cannot be empty", null, 422);
    }

    // Duplicate check
    $stmt = $pdo->prepare("SELECT id FROM units WHERE name = ? AND id != ?");
    $stmt->execute([$name, $id]);
    if ($stmt->fetch()) {
        response(false, "Unit name already exists", null, 409);
    }
}

if ($status && !in_array($status, ['ACTIVE','INACTIVE'])) {
    response(false, "Invalid status", null, 422);
}

/* =========================
   BUILD UPDATE
========================= */
$fields = [];
$params = [];

if ($name !== null) {
    $fields[] = "name = ?";
    $params[] = $name;
}

if ($description !== null) {
    $fields[] = "description = ?";
    $params[] = $description;
}

if ($status !== null) {
    $fields[] = "status = ?";
    $params[] = $status;
}

if (empty($fields)) {
    response(false, "Nothing to update", null, 400);
}

$params[] = $id;

$sql = "UPDATE units SET " . implode(", ", $fields) . " WHERE id = ?";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);

/* =========================
   FETCH UPDATED
========================= */
$stmt = $pdo->prepare("SELECT * FROM units WHERE id = ?");
$stmt->execute([$id]);
$updated = $stmt->fetch(PDO::FETCH_ASSOC);

/* =========================
   SUCCESS
========================= */
response(true, "Unit updated successfully", $updated);