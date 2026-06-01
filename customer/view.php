<?php
header("Content-Type: application/json");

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
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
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
   INPUT VALIDATION
=============================== */
$customer_id = $_GET['customer_id'] ?? null;

if (!$customer_id || !is_numeric($customer_id)) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "customer_id query param missing or invalid"
    ]);
    exit;
}

/* ===============================
   FETCH CUSTOMER
=============================== */
try {

    $stmt = $pdo->prepare("
        SELECT
            id,
            name,
            phone,
            email,
            address,
            gstin,
            status,
            created_at
        FROM customers
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$customer_id]);
    $customer = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$customer) {
        http_response_code(404);
        echo json_encode([
            "success" => false,
            "message" => "Customer not found"
        ]);
        exit;
    }

    echo json_encode([
        "success" => true,
        "data" => $customer
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Customer fetch failed"
    ]);
}
