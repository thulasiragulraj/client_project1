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
require_once("../config/database.php");
require_once("../helpers/auth.php");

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
   METHOD
========================= */
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    response(false, "Invalid request method", null, 405);
}

/* =========================
   ROLE CHECK
========================= */
if (!in_array($current_user_role, ['OWNER','STAFF'])) {
    response(false, "Access denied", null, 403);
}

/* =========================
   INPUT
========================= */
$page  = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 10;

$search = $_GET['search'] ?? null;
$status = isset($_GET['status']) ? strtoupper($_GET['status']) : null;

$from_date = $_GET['from_date'] ?? null;
$to_date   = $_GET['to_date'] ?? null;

/* =========================
   PAGINATION
========================= */
$page = max($page, 1);
$limit = min(max($limit, 1), 100);
$offset = ($page - 1) * $limit;

/* =========================
   FILTERS
========================= */
$where = [];
$params = [];

if ($search) {
    $where[] = "name LIKE ?";
    $params[] = "%$search%";
}

if ($status) {
    if (!in_array($status, ['ACTIVE','INACTIVE'])) {
        response(false, "Invalid status filter", null, 422);
    }
    $where[] = "status = ?";
    $params[] = $status;
}

if ($from_date) {
    $where[] = "created_at >= ?";
    $params[] = $from_date . " 00:00:00";
}

if ($to_date) {
    $where[] = "created_at <= ?";
    $params[] = $to_date . " 23:59:59";
}

$whereSql = $where ? "WHERE " . implode(" AND ", $where) : "";

/* =========================
   COUNT
========================= */
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM units $whereSql");
$countStmt->execute($params);
$total = $countStmt->fetchColumn();

/* =========================
   DATA
========================= */
$sql = "
    SELECT id, name, description, status, created_at, updated_at
    FROM units
    $whereSql
    ORDER BY id DESC
    LIMIT $limit OFFSET $offset
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$data = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   RESPONSE
========================= */
response(true, "Units fetched successfully", [
    "pagination" => [
        "page" => $page,
        "limit" => $limit,
        "total_records" => (int)$total,
        "total_pages" => ceil($total / $limit)
    ],
    "data" => $data
]);