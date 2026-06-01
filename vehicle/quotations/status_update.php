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

$quotation_id = (int)($input['quotation_id'] ?? 0);
$status = strtoupper(trim($input['status'] ?? ''));

/* =========================
   VALIDATIONS
========================= */
if ($quotation_id <= 0) {
    response(false, "Valid quotation_id required", null, 422);
}

$allowed_status = ['DRAFT', 'APPROVED', 'REJECTED'];

if (!in_array($status, $allowed_status)) {
    response(false, "Invalid status value", null, 422);
}

/* =========================
   CHECK EXISTING QUOTATION
========================= */
$stmt = $pdo->prepare("
    SELECT id, status 
    FROM vehicle_quotations
    WHERE id = ?
");
$stmt->execute([$quotation_id]);

$quotation = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$quotation) {
    response(false, "Quotation not found", null, 404);
}

$current_status = $quotation['status'];

/* =========================
   STATUS TRANSITION RULES
========================= */
if ($current_status === 'APPROVED') {
    response(false, "Approved quotation cannot be modified", null, 409);
}

if ($current_status === 'REJECTED') {
    response(false, "Rejected quotation cannot be modified", null, 409);
}

if ($current_status === $status) {
    response(false, "Quotation already in this status", null, 409);
}

/* =========================
   UPDATE STATUS
========================= */
try {

    $stmt = $pdo->prepare("
        UPDATE vehicle_quotations
        SET status = ?
        WHERE id = ?
    ");

    $stmt->execute([$status, $quotation_id]);

    response(true, "Quotation status updated successfully", [
        "quotation_id" => $quotation_id,
        "old_status" => $current_status,
        "new_status" => $status
    ]);

} catch (Exception $e) {

    response(false, "Failed to update status", [
        "error" => $e->getMessage()
    ], 500);
}