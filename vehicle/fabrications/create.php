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
   RESPONSE FUNCTION
========================= */
function response($success, $message, $data = null, $code = 200) {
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

if (!$input) {
    response(false, "Invalid JSON input", null, 400);
}

/* =========================
   GET INPUTS
========================= */
$work_id      = (int)($input['work_id'] ?? 0);
$type         = strtoupper(trim($input['type'] ?? ''));
$description  = trim($input['description'] ?? '');
$amount       = (float)($input['amount'] ?? 0);

/* =========================
   VALIDATIONS
========================= */
if ($work_id <= 0) {
    response(false, "Valid work_id required", null, 422);
}

$allowed_types = ['FLEX', 'FABRICATION', 'INSTALLATION'];

if (!in_array($type, $allowed_types)) {
    response(false, "Invalid type. Allowed: FLEX, FABRICATION, INSTALLATION", null, 422);
}

if ($amount <= 0) {
    response(false, "Amount must be greater than 0", null, 422);
}

if (strlen($description) > 255) {
    response(false, "Description must not exceed 255 characters", null, 422);
}

/* =========================
   CHECK WORK EXISTS
========================= */
$stmt = $pdo->prepare("
    SELECT id, status
    FROM vehicle_works
    WHERE id = ?
");
$stmt->execute([$work_id]);

$work = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$work) {
    response(false, "Work not found", null, 404);
}

/* =========================
   OPTIONAL STATUS VALIDATION
========================= */
if ($work['status'] === 'COMPLETED') {
    response(false, "Cannot add fabrication charges to completed work", null, 409);
}

/* =========================
   DUPLICATE CHECK (OPTIONAL)
   Prevent same type duplicate for same work+description
========================= */
$stmt = $pdo->prepare("
    SELECT id
    FROM work_fabrication_charges
    WHERE work_id = ?
      AND type = ?
      AND description = ?
");
$stmt->execute([$work_id, $type, $description]);

if ($stmt->fetch()) {
    response(false, "Same fabrication charge already exists for this work", null, 409);
}

/* =========================
   INSERT
========================= */
try {

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        INSERT INTO work_fabrication_charges
        (work_id, type, description, amount, created_at)
        VALUES (?, ?, ?, ?, NOW())
    ");

    $stmt->execute([
        $work_id,
        $type,
        $description ?: null,
        $amount
    ]);

    $fabrication_charge_id = $pdo->lastInsertId();

    $pdo->commit();

    response(true, "Fabrication charge created successfully", [
        "id"          => (int)$fabrication_charge_id,
        "work_id"     => $work_id,
        "type"        => $type,
        "description" => $description,
        "amount"      => number_format($amount, 2, '.', '')
    ], 201);

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    response(false, "Failed to create fabrication charge", [
        "error" => $e->getMessage()
    ], 500);
}