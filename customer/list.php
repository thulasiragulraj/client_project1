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
$status    = isset($_GET['status']) ? strtoupper(trim($_GET['status'])) : null;
$search    = isset($_GET['search']) ? strtolower(trim($_GET['search'])) : null;
$phone     = isset($_GET['phone']) ? trim($_GET['phone']) : null;
$email     = isset($_GET['email']) ? strtolower(trim($_GET['email'])) : null;
$from_date = isset($_GET['from_date']) && $_GET['from_date'] !== '' ? $_GET['from_date'] : null;
$to_date   = isset($_GET['to_date']) && $_GET['to_date'] !== '' ? $_GET['to_date'] : null;

$limit  = isset($_GET['limit']) && is_numeric($_GET['limit']) ? (int)$_GET['limit'] : 10;
$page   = isset($_GET['page']) && is_numeric($_GET['page']) && $_GET['page'] > 0 ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $limit;

/* ===============================
   STATUS VALIDATION
================================ */
if ($status && !in_array($status, ['ACTIVE', 'INACTIVE', 'ALL'])) {
    echo json_encode([
        "success" => false,
        "message" => "Invalid status. Allowed: ACTIVE, INACTIVE, ALL"
    ]);
    exit;
}

/* ===============================
   BASE QUERY
================================ */
$baseSql = "FROM customers WHERE 1=1";
$params = [];

/* ===============================
   APPLY STATUS FILTER
================================ */
if ($status && $status !== 'ALL') {
    $baseSql .= " AND status = ?";
    $params[] = $status;
}

/* ===============================
   SEARCH FILTER (NAME)
================================ */
if ($search) {
    $baseSql .= " AND LOWER(name) LIKE ?";
    $params[] = "%{$search}%";
}

/* ===============================
   PHONE FILTER
================================ */
if ($phone) {
    $baseSql .= " AND phone LIKE ?";
    $params[] = "%{$phone}%";
}

/* ===============================
   EMAIL FILTER
================================ */
if ($email) {
    $baseSql .= " AND LOWER(email) LIKE ?";
    $params[] = "%{$email}%";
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
   FIX OFFSET IF EXCEEDS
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
        name,
        phone,
        email,
        address,
        gstin,
        status,
        created_at
    " . $baseSql . "
    ORDER BY id DESC
    LIMIT {$limit} OFFSET {$offset}
";

try {
    $stmt = $pdo->prepare($dataSql);
    $stmt->execute($params);
    $customers = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $totalPages = $limit ? ceil($totalRecords / $limit) : 0;

    echo json_encode([
        "success" => true,
        "pagination" => [
            "page" => $page,
            "limit" => $limit,
            "total_records" => $totalRecords,
            "total_pages" => $totalPages
        ],
        "data" => $customers
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Customer fetch failed",
        "error" => $e->getMessage()
    ]);
}
