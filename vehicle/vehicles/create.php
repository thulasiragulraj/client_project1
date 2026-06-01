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
   ROLE CHECK (OWNER / ADMIN)
========================= */
if (!in_array($current_user_role, ['OWNER'])) {
    response(false, "Access denied. OWNER  only", null, 403);
}

/* =========================
   INPUT
========================= */
$input = json_decode(file_get_contents("php://input"), true);

if (!$input) {
    response(false, "Invalid JSON input", null, 400);
}

$vehicle_number = strtoupper(trim($input['vehicle_number'] ?? ''));
$vehicle_name   = trim($input['vehicle_name'] ?? '');
$status         = strtoupper(trim($input['status'] ?? 'ACTIVE'));

/* =========================
   VALIDATION
========================= */

/* vehicle_number */
if ($vehicle_number === '') {
    response(false, "Vehicle number is required", null, 422);
}

if (strlen($vehicle_number) < 5 || strlen($vehicle_number) > 50) {
    response(false, "Vehicle number must be between 5 and 50 characters", null, 422);
}

/* basic format check (optional but pro level) */
if (!preg_match('/^[A-Z0-9\- ]+$/', $vehicle_number)) {
    response(false, "Invalid vehicle number format", null, 422);
}

/* vehicle_name */
if ($vehicle_name !== '' && strlen($vehicle_name) > 100) {
    response(false, "Vehicle name max 100 characters", null, 422);
}

/* status */
$allowed_status = ['ACTIVE','INACTIVE'];

if (!in_array($status, $allowed_status)) {
    response(false, "Invalid status. Allowed: ACTIVE, INACTIVE", null, 422);
}

try {

    /* =========================
       DUPLICATE CHECK
    ========================== */
    $stmt = $pdo->prepare("
        SELECT id FROM vehicles 
        WHERE LOWER(vehicle_number) = LOWER(?)
    ");
    $stmt->execute([$vehicle_number]);

    if ($stmt->fetch()) {
        response(false, "Vehicle already exists", null, 409);
    }

    /* =========================
       INSERT
    ========================== */
    $stmt = $pdo->prepare("
        INSERT INTO vehicles
        (vehicle_number, vehicle_name, status, created_at)
        VALUES (?, ?, ?, NOW())
    ");

    $stmt->execute([
        $vehicle_number,
        $vehicle_name !== '' ? $vehicle_name : null,
        $status
    ]);

    /* =========================
       FETCH CREATED DATA
    ========================== */
    $vehicle_id = $pdo->lastInsertId();

    $stmt = $pdo->prepare("
        SELECT id, vehicle_number, vehicle_name, status, created_at
        FROM vehicles
        WHERE id = ?
    ");
    $stmt->execute([$vehicle_id]);

    $vehicle = $stmt->fetch(PDO::FETCH_ASSOC);

    /* =========================
       SUCCESS RESPONSE
    ========================== */
    response(true, "Vehicle created successfully", $vehicle, 201);

} catch (Exception $e) {
    response(false, "Server error", [
        "error" => $e->getMessage()
    ], 500);
}