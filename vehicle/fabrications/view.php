<?php
ob_start();

/* ========================= HEADERS ========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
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
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    response(false, "Invalid request method", null, 405);
}

/* ========================= ROLE ========================= */
if ($current_user_role !== 'OWNER') {
    response(false, "Access denied. OWNER only", null, 403);
}

/* ========================= INPUT ========================= */
$id = (int)($_GET['id'] ?? 0);

if ($id <= 0) {
    response(false, "Valid fabrication charge id required", null, 422);
}

/* ========================= FETCH ========================= */
$stmt = $pdo->prepare("
    SELECT
        wfc.*,
        vw.quotation_id,
        vw.driver_id,
        vw.start_date,
        vw.end_date,
        vw.status AS work_status
    FROM work_fabrication_charges wfc
    LEFT JOIN vehicle_works vw ON vw.id = wfc.work_id
    WHERE wfc.id = ?
");
$stmt->execute([$id]);

$data = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$data) {
    response(false, "Fabrication charge not found", null, 404);
}

response(true, "Fabrication charge fetched successfully", $data);