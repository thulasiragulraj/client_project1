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
   READ RAW JSON
=============================== */
$data = json_decode(file_get_contents("php://input"), true);
if (!is_array($data)) {
    echo json_encode([
        "success" => false,
        "message" => "Invalid JSON body"
    ]);
    exit;
}

/* ===============================
   INPUT
=============================== */
$quotation_id = $data['quotation_id'] ?? null;
$action       = $data['action'] ?? null; // cancel | reject

if (!$quotation_id || !is_numeric($quotation_id)) {
    echo json_encode([
        "success" => false,
        "message" => "Valid quotation_id required"
    ]);
    exit;
}

if (!in_array($action, ['cancel', 'reject'])) {
    echo json_encode([
        "success" => false,
        "message" => "Invalid action. Use cancel or reject"
    ]);
    exit;
}

/* ===============================
   FETCH QUOTATION
=============================== */
$stmt = $pdo->prepare("
    SELECT id, status
    FROM quotations
    WHERE id = ?
    LIMIT 1
");
$stmt->execute([$quotation_id]);
$quotation = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$quotation) {
    echo json_encode([
        "success" => false,
        "message" => "Quotation not found"
    ]);
    exit;
}

/* ===============================
   STATUS RULES
=============================== */
if ($quotation['status'] === 'CANCELLED') {
    echo json_encode([
        "success" => false,
        "message" => "Quotation already cancelled"
    ]);
    exit;
}

if ($quotation['status'] === 'REJECTED') {
    echo json_encode([
        "success" => false,
        "message" => "Quotation already rejected"
    ]);
    exit;
}

/* ===============================
   STATUS UPDATE
=============================== */
$newStatus = ($action === 'cancel') ? 'CANCELLED' : 'REJECTED';

$update = $pdo->prepare("
    UPDATE quotations
    SET status = ?
    WHERE id = ?
");
$update->execute([$newStatus, $quotation_id]);

/* ===============================
   RESPONSE
=============================== */
echo json_encode([
    "success" => true,
    "message" => "Quotation {$newStatus} successfully",
    "quotation_id" => $quotation_id,
    "status" => $newStatus
]);
