
<?php
/* ===============================
   HEADERS + CORS
================================ */
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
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
$quotation_id = $_GET['quotation_id'] ?? null;

if (!$quotation_id || !is_numeric($quotation_id)) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "Valid quotation_id required"
    ]);
    exit;
}

try {

    /* ===============================
       FETCH QUOTATION + CUSTOMER
    =============================== */
    $q = $pdo->prepare("
        SELECT
            q.id,
            q.quotation_no,
            q.customer_id,
            c.name AS customer_name,
            q.from_date,
            q.to_date,
            q.total_days,
            q.sub_total,
            q.gst_amount,
            q.grand_total,
            q.status,
            q.created_at
        FROM quotations q
        JOIN customers c ON c.id = q.customer_id
        WHERE q.id = ?
        LIMIT 1
    ");
    $q->execute([$quotation_id]);
    $quotation = $q->fetch(PDO::FETCH_ASSOC);

    if (!$quotation) {
        http_response_code(404);
        echo json_encode([
            "success" => false,
            "message" => "Quotation not found"
        ]);
        exit;
    }

    /* ===============================
       FETCH QUOTATION ITEMS
    =============================== */
    $itemsStmt = $pdo->prepare("
        SELECT
            qi.id,
            qi.product_id,
            p.product_name,
            qi.price_per_day,
            qi.gst_percentage,
            qi.total_days,
            qi.amount
        FROM quotation_items qi
        JOIN products p ON p.id = qi.product_id
        WHERE qi.quotation_id = ?
    ");
    $itemsStmt->execute([$quotation_id]);
    $items = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);

    /* ===============================
       RESPONSE
    =============================== */
    echo json_encode([
        "success" => true,
        "data" => [
            "quotation" => $quotation,
            "items"     => $items
        ]
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Failed to fetch quotation",
        "error"   => $e->getMessage()
    ]);
}