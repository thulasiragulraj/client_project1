<?php
ob_start();

/* ========================= HEADERS ========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: PUT, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

/* ========================= PREFLIGHT ========================= */
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

/* ========================= DB + AUTH ========================= */
require_once("../../config/database.php");
require_once("../../helpers/auth.php");

/* ========================= RESPONSE ========================= */
function response($success, $message, $data = null, $code = 200) {
    http_response_code($code);
    echo json_encode([
        "success" => $success,
        "message" => $message,
        "data" => $data
    ]);
    exit;
}

/* ========================= METHOD ========================= */
if (!in_array($_SERVER['REQUEST_METHOD'], ['PUT', 'POST'])) {
    response(false, "Invalid request method", null, 405);
}

/* ========================= ROLE ========================= */
if ($current_user_role !== 'OWNER') {
    response(false, "Access denied. OWNER only", null, 403);
}

/* ========================= INPUT ========================= */
$input = json_decode(file_get_contents("php://input"), true);

if (!$input) {
    response(false, "Invalid JSON input", null, 400);
}

$id          = (int)($input['id'] ?? 0);
$type        = strtoupper(trim($input['type'] ?? ''));
$description = trim($input['description'] ?? '');
$amount      = (float)($input['amount'] ?? 0);

/* ========================= VALIDATION ========================= */
if ($id <= 0) {
    response(false, "Valid id required", null, 422);
}

$allowed_types = ['FLEX', 'FABRICATION', 'INSTALLATION'];

if (!in_array($type, $allowed_types)) {
    response(false, "Invalid type", null, 422);
}

if ($amount <= 0) {
    response(false, "Amount must be greater than 0", null, 422);
}

if (strlen($description) > 255) {
    response(false, "Description max 255 chars", null, 422);
}

/* ========================= CHECK EXISTING ========================= */
$stmt = $pdo->prepare("
    SELECT *
    FROM work_fabrication_charges
    WHERE id = ?
");
$stmt->execute([$id]);

$existing = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$existing) {
    response(false, "Fabrication charge not found", null, 404);
}

/* ========================= CHECK WORK STATUS ========================= */
$stmt = $pdo->prepare("
    SELECT status
    FROM vehicle_works
    WHERE id = ?
");
$stmt->execute([$existing['work_id']]);

$work = $stmt->fetch(PDO::FETCH_ASSOC);

if ($work && $work['status'] === 'COMPLETED') {
    response(false, "Cannot update charge for completed work", null, 409);
}

/* ========================= DUPLICATE CHECK ========================= */
$stmt = $pdo->prepare("
    SELECT id
    FROM work_fabrication_charges
    WHERE work_id = ?
      AND type = ?
      AND description = ?
      AND id != ?
");
$stmt->execute([
    $existing['work_id'],
    $type,
    $description,
    $id
]);

if ($stmt->fetch()) {
    response(false, "Duplicate fabrication charge exists", null, 409);
}

/* ========================= UPDATE ========================= */
try {

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        UPDATE work_fabrication_charges
        SET
            type = ?,
            description = ?,
            amount = ?
        WHERE id = ?
    ");

    $stmt->execute([
        $type,
        $description ?: null,
        $amount,
        $id
    ]);

    $pdo->commit();

    response(true, "Fabrication charge updated successfully", [
        "id" => $id
    ]);

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    response(false, "Failed to update fabrication charge", [
        "error" => $e->getMessage()
    ], 500);
}