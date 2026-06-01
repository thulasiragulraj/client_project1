<?php

header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once "../config/database.php";
require_once "../helpers/auth.php";

/* ===============================
   METHOD CHECK
=============================== */
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode([
        "success" => false,
        "message" => "Invalid request method"
    ]);
    exit;
}

/* ===============================
   INPUTS
=============================== */
$page  = max(1, (int)($_GET['page'] ?? 1));
$limit = max(1, (int)($_GET['limit'] ?? 20));
$offset = ($page - 1) * $limit;

$q = $_GET['q'] ?? null;

$quotation_id = $_GET['quotation_id'] ?? null;
$product_id   = $_GET['product_id'] ?? null;
$status       = $_GET['status'] ?? null;

$from_date = $_GET['from_date'] ?? null;
$to_date   = $_GET['to_date'] ?? null;

/* ===============================
   BASE QUERY
=============================== */
$where = [];
$params = [];

/* ===============================
   FILTERS
=============================== */

// quotation filter
if ($quotation_id) {
    $where[] = "pb.quotation_id = ?";
    $params[] = $quotation_id;
}

// product filter
if ($product_id) {
    $where[] = "pb.product_id = ?";
    $params[] = $product_id;
}

// status filter
if ($status) {
    $where[] = "pb.status = ?";
    $params[] = $status;
}

// date filter (overlap logic)
if ($from_date && $to_date) {
    $where[] = "(pb.from_date <= ? AND pb.to_date >= ?)";
    $params[] = $to_date;
    $params[] = $from_date;
}

// search
if ($q) {
    $where[] = "p.product_name LIKE ?";
    $params[] = "%$q%";
}

/* ===============================
   ROLE BASED FILTER
=============================== */
if ($current_user_role !== 'OWNER') {
    $where[] = "pb.created_by = ?";
    $params[] = $current_user_id;
}

/* ===============================
   FINAL QUERY BUILD
=============================== */
$whereSQL = count($where) ? "WHERE " . implode(" AND ", $where) : "";

$sql = "
SELECT 
    pb.id,
    pb.product_id,
    pb.quotation_id,
    pb.invoice_id,
    pb.from_date,
    pb.to_date,
    pb.status,
    pb.created_at,

    p.product_name,

    q.status AS quotation_status

FROM product_bookings pb
LEFT JOIN products p ON p.id = pb.product_id
LEFT JOIN quotations q ON q.id = pb.quotation_id

$whereSQL

ORDER BY pb.id DESC
LIMIT $limit OFFSET $offset
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$data = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* ===============================
   TOTAL COUNT
=============================== */
$countSql = "
SELECT COUNT(*) 
FROM product_bookings pb
LEFT JOIN products p ON p.id = pb.product_id
$whereSQL
";

$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);
$total = $countStmt->fetchColumn();

/* ===============================
   RESPONSE
=============================== */
echo json_encode([
    "success" => true,
    "page" => $page,
    "limit" => $limit,
    "total" => (int)$total,
    "data" => $data
]);