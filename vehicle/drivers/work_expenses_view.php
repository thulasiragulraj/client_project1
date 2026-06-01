<?php
ob_start();

/* =========================
   HEADERS
========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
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
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    response(false, "Invalid request method", null, 405);
}

/* =========================
   INPUT
========================= */
$expense_id = (int)($_GET['expense_id'] ?? 0);

if ($expense_id <= 0) {
    response(false, "Valid expense_id required", null, 422);
}

/* =========================
   FETCH DATA
========================= */
$stmt = $pdo->prepare("
    SELECT 
        dwe.*,
        u.name AS driver_name,
        u.mobile AS driver_mobile,
        vw.start_date,
        vw.end_date,
        vw.status AS work_status
    FROM driver_work_expenses dwe
    JOIN users u ON dwe.driver_id = u.id
    JOIN vehicle_works vw ON dwe.work_id = vw.id
    WHERE dwe.id = ?
");
$stmt->execute([$expense_id]);

$data = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$data) {
    response(false, "Expense not found", null, 404);
}

/* =========================
   ROLE CHECK
========================= */
if ($current_user_role === 'DRIVER' && $data['driver_id'] != $current_user_id) {
    response(false, "Access denied. Not your expense", null, 403);
}

/* =========================
   RESPONSE STRUCTURE
========================= */
$response_data = [
    "expense" => [
        "id" => (int)$data['id'],
        "work_id" => (int)$data['work_id'],
        "driver_id" => (int)$data['driver_id'],
        "expense_type" => $data['expense_type'],
        "amount" => (float)$data['amount'],
        "notes" => $data['notes'],
        "created_at" => $data['created_at']
    ],
    "driver" => [
        "id" => (int)$data['driver_id'],
        "name" => $data['driver_name'],
        "mobile" => $data['driver_mobile']
    ],
    "work" => [
        "id" => (int)$data['work_id'],
        "start_date" => $data['start_date'],
        "end_date" => $data['end_date'],
        "status" => $data['work_status']
    ]
];

/* =========================
   RESPONSE
========================= */
response(true, "Expense details fetched successfully", $response_data);