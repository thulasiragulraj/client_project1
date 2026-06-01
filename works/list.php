<?php
ob_start();

/* HEADERS */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

/* PREFLIGHT */
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once("../config/database.php");
require_once("../helpers/auth.php");

/* RESPONSE */
function response($success, $message, $data = null, $code = 200) {
    http_response_code($code);
    echo json_encode(compact("success","message","data"));
    exit;
}

/* METHOD */
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    response(false, "Invalid request method", null, 405);
}

/* INPUT */
$page  = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 10;

$status = isset($_GET['status']) ? strtoupper($_GET['status']) : null;
$search = $_GET['search'] ?? null;

$page = max($page, 1);
$limit = min(max($limit, 1), 100);
$offset = ($page - 1) * $limit;

/* FILTER */
$where = [];
$params = [];

if ($status) {
    $where[] = "w.status = ?";
    $params[] = $status;
}

if ($search) {
    $where[] = "(w.work_name LIKE ? OR w.work_location LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

/* ROLE FILTER */
if ($current_user_role === 'STAFF') {
    $where[] = "w.assigned_staff_id = ?";
    $params[] = $current_user_id;
}

$whereSql = $where ? "WHERE " . implode(" AND ", $where) : "";

/* COUNT */
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM works w $whereSql");
$countStmt->execute($params);
$total = $countStmt->fetchColumn();

/* DATA */
$sql = "
    SELECT 
        w.*,
        q.quotation_no,
        u.name AS staff_name
    FROM works w
    LEFT JOIN quotations q ON q.id = w.quotation_id
    LEFT JOIN users u ON u.id = w.assigned_staff_id
    $whereSql
    ORDER BY w.id DESC
    LIMIT $limit OFFSET $offset
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$data = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* RESPONSE */
response(true, "Work list fetched", [
    "pagination" => [
        "page" => $page,
        "limit" => $limit,
        "total_records" => (int)$total,
        "total_pages" => ceil($total / $limit)
    ],
    "data" => $data
]);