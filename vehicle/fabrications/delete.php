<?php
ob_start();

/* ========================= HEADERS ========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: DELETE, POST, OPTIONS");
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
if (!in_array($_SERVER['REQUEST_METHOD'], ['DELETE', 'POST'])) {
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

$id = (int)($input['id'] ?? 0);

if ($id <= 0) {
    response(false, "Valid id required", null, 422);
}

/* ========================= CHECK EXIST ========================= */
$stmt = $pdo->prepare("
    SELECT work_id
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
    response(false, "Cannot delete charge from completed work", null, 409);
}

/* ========================= DELETE ========================= */
try {

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        DELETE FROM work_fabrication_charges
        WHERE id = ?
    ");
    $stmt->execute([$id]);

    $pdo->commit();

    response(true, "Fabrication charge deleted successfully");

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    response(false, "Failed to delete fabrication charge", [
        "error" => $e->getMessage()
    ], 500);
}