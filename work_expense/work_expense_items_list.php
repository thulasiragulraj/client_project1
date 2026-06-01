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
    echo json_encode(compact("success","message","data"));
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
$page  = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 10;

$work_id      = $_GET['work_id'] ?? null;
$staff_id     = $_GET['staff_id'] ?? null;
$expense_type = isset($_GET['expense_type']) ? strtoupper($_GET['expense_type']) : null;

$q            = $_GET['q'] ?? null;

$from_date    = $_GET['from_date'] ?? null;
$to_date      = $_GET['to_date'] ?? null;

/* =========================
   PAGINATION VALIDATION
========================= */
$page  = max($page, 1);
$limit = min(max($limit, 1), 100);
$offset = ($page - 1) * $limit;

/* =========================
   FILTER VALIDATION
========================= */
if ($work_id && !is_numeric($work_id)) {
    response(false, "Invalid work_id", null, 422);
}

if ($staff_id && !is_numeric($staff_id)) {
    response(false, "Invalid staff_id", null, 422);
}

if ($from_date && !strtotime($from_date)) {
    response(false, "Invalid from_date", null, 422);
}

if ($to_date && !strtotime($to_date)) {
    response(false, "Invalid to_date", null, 422);
}

/* =========================
   BUILD QUERY
========================= */
$where  = [];
$params = [];

/* ROLE FILTER */
if ($current_user_role === 'STAFF') {
    $where[]  = "w.assigned_staff_id = ?";
    $params[] = $current_user_id;
}

/* FILTERS */
if ($work_id) {
    $where[]  = "wei.work_id = ?";
    $params[] = $work_id;
}

if ($staff_id && $current_user_role === 'OWNER') {
    $where[]  = "we.staff_id = ?";
    $params[] = $staff_id;
}

if ($expense_type) {
    $where[]  = "wei.expense_type = ?";
    $params[] = $expense_type;
}

/* SEARCH */
if ($q) {
    $where[] = "(w.work_name LIKE ? OR wei.description LIKE ?)";
    $params[] = "%$q%";
    $params[] = "%$q%";
}

/* DATE FILTER */
if ($from_date) {
    $where[]  = "wei.created_at >= ?";
    $params[] = $from_date . " 00:00:00";
}

if ($to_date) {
    $where[]  = "wei.created_at <= ?";
    $params[] = $to_date . " 23:59:59";
}

$whereSql = $where ? "WHERE " . implode(" AND ", $where) : "";

/* =========================
   COUNT
========================= */
$countSql = "
    SELECT COUNT(*)
    FROM work_expense_items wei
    JOIN works w ON w.id = wei.work_id
    JOIN work_expenses we ON we.work_id = wei.work_id
    $whereSql
";

$stmt = $pdo->prepare($countSql);
$stmt->execute($params);
$total = $stmt->fetchColumn();

/* =========================
   DATA FETCH
========================= */
$sql = "
    SELECT 
        wei.id,
        wei.work_id,
        w.work_name,
        wei.expense_type,
        wei.amount,
        wei.description,
        wei.created_at,

        we.salary_amount,
        we.extra_expense,
        we.total_expense,

        u.name AS staff_name

    FROM work_expense_items wei
    JOIN works w ON w.id = wei.work_id
    JOIN work_expenses we ON we.work_id = wei.work_id
    LEFT JOIN users u ON u.id = we.staff_id

    $whereSql

    ORDER BY wei.id DESC
    LIMIT $limit OFFSET $offset
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$data = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   RESPONSE
========================= */
response(true, "Work expenses fetched", [
    "pagination" => [
        "page" => $page,
        "limit" => $limit,
        "total_records" => (int)$total,
        "total_pages" => ceil($total / $limit)
    ],
    "filters_applied" => [
        "work_id" => $work_id,
        "staff_id" => $staff_id,
        "expense_type" => $expense_type,
        "q" => $q,
        "from_date" => $from_date,
        "to_date" => $to_date
    ],
    "data" => $data
]);