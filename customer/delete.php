<?php
/* ===============================
   HEADERS + CORS
================================ */
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

/* ===============================
   PREFLIGHT
================================ */
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once "../config/database.php";
require_once "../helpers/auth.php";

/* ===============================
   HEADERS + CORS
================================ */
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

/* ===============================
   PREFLIGHT
================================ */
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

/* ===============================
   METHOD VALIDATION
=============================== */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        "success" => false,
        "message" => "Invalid request method"
    ]);
    exit;
}
/* ✅ ADD HERE */
if ($current_user_role !== 'OWNER') {
    http_response_code(403);
    echo json_encode([
        "success" => false,
        "message" => "Access denied. OWNER only"
    ]);
    exit;
}
/* ===============================
   READ RAW JSON INPUT
=============================== */
$raw = file_get_contents("php://input");
$data = json_decode($raw, true);

if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "Invalid JSON body"
    ]);
    exit;
}

/* ===============================
   INPUT VALIDATION
=============================== */
$customer_id = $data['customer_id'] ?? null;

if (!$customer_id || !is_numeric($customer_id)) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "customer_id field missing or invalid"
    ]);
    exit;
}

/* ===============================
   CHECK CUSTOMER EXISTS
=============================== */
$check = $pdo->prepare("
    SELECT id, status
    FROM customers
    WHERE id = ?
    LIMIT 1
");
$check->execute([$customer_id]);
$customer = $check->fetch(PDO::FETCH_ASSOC);

if (!$customer) {
    http_response_code(404);
    echo json_encode([
        "success" => false,
        "message" => "Customer not found"
    ]);
    exit;
}

/* ===============================
   ALREADY INACTIVE CHECK
=============================== */
if ($customer['status'] === 'INACTIVE') {
    echo json_encode([
        "success" => false,
        "message" => "Customer already inactive"
    ]);
    exit;
}

/* ===============================
   SOFT DELETE
=============================== */
try {

    $stmt = $pdo->prepare("
        UPDATE customers
        SET status = 'INACTIVE'
        WHERE id = ?
    ");
    $stmt->execute([$customer_id]);

    echo json_encode([
        "success" => true,
        "message" => "Customer deactivated successfully",
        "data" => [
            "customer_id" => (int)$customer_id,
            "status" => "INACTIVE"
        ]
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Customer delete failed"
    ]);
}
