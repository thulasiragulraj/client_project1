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
   INPUT JSON
========================= */
$input = json_decode(file_get_contents("php://input"), true);

if (!$input) {
    response(false, "Invalid JSON input", null, 400);
}

/* =========================
   INPUT VALUES
========================= */
$quotation_id = (int)($input['quotation_id'] ?? 0);
$driver_id    = (int)($input['driver_id'] ?? 0);

/* =========================
   VALIDATIONS
========================= */
if ($quotation_id <= 0) {
    response(false, "Valid quotation_id required", null, 422);
}

if ($driver_id <= 0) {
    response(false, "Valid driver_id required", null, 422);
}

/* =========================
   CHECK QUOTATION
========================= */
$stmt = $pdo->prepare("
    SELECT 
        id,
        status,
        from_date,
        to_date
    FROM vehicle_quotations
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([$quotation_id]);

$quotation = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$quotation) {
    response(false, "Quotation not found", null, 404);
}

/* =========================
   QUOTATION STATUS CHECK
========================= */
if ($quotation['status'] !== 'APPROVED') {
    response(false, "Work can be created only for APPROVED quotations", null, 409);
}

/* =========================
   DATE VALIDATION
========================= */
if (
    empty($quotation['from_date']) ||
    empty($quotation['to_date'])
) {
    response(false, "Quotation dates missing", null, 422);
}

$start_date = $quotation['from_date'];
$end_date   = $quotation['to_date'];

/* =========================
   DRIVER VALIDATION
========================= */
$stmt = $pdo->prepare("
    SELECT id
    FROM users
    WHERE id = ?
    AND role = 'DRIVER'
    AND status = 'ACTIVE'
    LIMIT 1
");

$stmt->execute([$driver_id]);

$driver = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$driver) {
    response(false, "Invalid or inactive driver_id", null, 422);
}

/* =========================
   DUPLICATE WORK CHECK
========================= */
$stmt = $pdo->prepare("
    SELECT id
    FROM vehicle_works
    WHERE quotation_id = ?
    LIMIT 1
");

$stmt->execute([$quotation_id]);

$existing_work = $stmt->fetch(PDO::FETCH_ASSOC);

if ($existing_work) {
    response(false, "Work already exists for this quotation", null, 409);
}

/* =========================
   CREATE WORK
========================= */
try {

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        INSERT INTO vehicle_works
        (
            quotation_id,
            driver_id,
            start_date,
            end_date,
            actual_km,
            status,
            created_at,
            start_km,
            end_km
        )
        VALUES
        (
            ?, ?, ?, ?, 0, 'ASSIGNED', NOW(), 0, 0
        )
    ");

    $stmt->execute([
        $quotation_id,
        $driver_id,
        $start_date,
        $end_date
    ]);

    $work_id = $pdo->lastInsertId();

    $pdo->commit();

    response(true, "Work created successfully", [
        "work_id"      => (int)$work_id,
        "quotation_id" => $quotation_id,
        "driver_id"    => $driver_id,
        "start_date"   => $start_date,
        "end_date"     => $end_date,
        "actual_km"    => 0,
        "start_km"     => 0,
        "end_km"       => 0,
        "status"       => "ASSIGNED"
    ], 201);

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    response(false, "Failed to create work", [
        "error" => $e->getMessage()
    ], 500);
}
?>