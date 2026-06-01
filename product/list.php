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
================================ */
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
   FILTER INPUTS
================================ */

$product_type = isset($_GET['product_type'])
    ? strtoupper(trim($_GET['product_type']))
    : null;

$status = isset($_GET['status'])
    ? strtoupper(trim($_GET['status']))
    : null;   // ✅ NO DEFAULT ACTIVE

$location = isset($_GET['location'])
    ? strtolower(trim($_GET['location']))
    : null;

$search = isset($_GET['search'])
    ? strtolower(trim($_GET['search']))
    : null;

$from_date = isset($_GET['from_date']) && $_GET['from_date'] !== '' ? $_GET['from_date'] : null;
$to_date   = isset($_GET['to_date']) && $_GET['to_date'] !== '' ? $_GET['to_date'] : null;

$limit  = isset($_GET['limit']) && is_numeric($_GET['limit'])
    ? (int)$_GET['limit']
    : 10;

$page = isset($_GET['page']) && is_numeric($_GET['page']) && $_GET['page'] > 0
    ? (int)$_GET['page']
    : 1;

$offset = ($page - 1) * $limit;

/* ===============================
   BASE QUERY
================================ */
$baseSql = "FROM products WHERE 1=1";
$params = [];

/* ===============================
   STATUS FILTER
================================ */
if ($status && $status !== 'ALL') {
    $baseSql .= " AND status = ?";
    $params[] = $status;
}

/* ===============================
   OTHER FILTERS
================================ */
if ($product_type) {
    $baseSql .= " AND product_type = ?";
    $params[] = $product_type;
}

if ($location) {
    $baseSql .= " AND COALESCE(location,'') LIKE ?";
    $params[] = "%{$location}%";
}

/* ===============================
   SEARCH FILTER
================================ */
if ($search) {
    $baseSql .= " AND (
        LOWER(product_name) LIKE ?
        OR LOWER(product_type) LIKE ?
        OR LOWER(COALESCE(location,'')) LIKE ?
        OR LOWER(size) LIKE ?
    )";

    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
}

/* ===============================
   DATE FILTER
================================ */
if ($from_date && $to_date) {
    $baseSql .= " AND DATE(created_at) BETWEEN ? AND ?";
    $params[] = $from_date;
    $params[] = $to_date;
} elseif ($from_date) {
    $baseSql .= " AND DATE(created_at) >= ?";
    $params[] = $from_date;
} elseif ($to_date) {
    $baseSql .= " AND DATE(created_at) <= ?";
    $params[] = $to_date;
}

/* ===============================
   TOTAL COUNT
================================ */
$countStmt = $pdo->prepare("SELECT COUNT(*) " . $baseSql);
$countStmt->execute($params);
$totalRecords = (int)$countStmt->fetchColumn();

/* ===============================
   ADJUST OFFSET FOR LAST PAGE
================================ */
if ($offset >= $totalRecords && $totalRecords > 0) {
    $offset = floor(($totalRecords - 1) / $limit) * $limit;
    if ($offset < 0) $offset = 0;
}

/* ===============================
   FETCH DATA
================================ */
$dataSql = "
   SELECT
    id,
    product_name,
    product_type,
    location,
    size,
    status,
    created_at
    " . $baseSql . "
    ORDER BY id DESC
    LIMIT {$limit} OFFSET {$offset}
";

try {
    $stmt = $pdo->prepare($dataSql);
    $stmt->execute($params);
    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $totalPages = $limit ? ceil($totalRecords / $limit) : 0;

    echo json_encode([
        "success" => true,
        "pagination" => [
            "page" => $page,
            "limit" => $limit,
            "total_records" => $totalRecords,
            "total_pages" => $totalPages
        ],
        "data" => $products
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Product fetch failed",
        "error" => $e->getMessage()
    ]);
}
