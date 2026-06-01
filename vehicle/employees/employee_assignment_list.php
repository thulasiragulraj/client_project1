<?php
ob_start();

/* ========================= HEADERS ========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

/* ========================= PREFLIGHT ========================= */
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

/* ========================= DB + AUTH ========================= */
require_once("../../config/database.php");
require_once("../../helpers/auth.php");

/* ========================= RESPONSE ========================= */
function response($success, $message, $data = null, $code = 200) {
    http_response_code($code);
    echo json_encode([
        "success" => $success,
        "message" => $message,
        "data"    => $data
    ]);
    exit;
}

/* ========================= METHOD ========================= */
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    response(false, "Invalid request method", null, 405);
}

/* ========================= QUERY PARAMS ========================= */
$page   = max((int)($_GET['page'] ?? 1), 1);
$limit  = max((int)($_GET['limit'] ?? 10), 1);
$offset = ($page - 1) * $limit;

$work_id = (int)($_GET['work_id'] ?? 0);
$status  = strtoupper(trim($_GET['status'] ?? ''));
$role    = strtoupper(trim($_GET['role'] ?? ''));
$search  = trim($_GET['search'] ?? '');

$from_date = $_GET['from_date'] ?? '';
$to_date   = $_GET['to_date'] ?? '';

/* ========================= WHERE ========================= */
$where  = [];
$params = [];

/* EMPLOYEE restriction */
if ($current_user_role === 'EMPLOYEE') {
    $where[] = "wea.employee_id = ?";
    $params[] = $current_user_id;
}

/* filters */
if ($work_id > 0) {
    $where[] = "wea.work_id = ?";
    $params[] = $work_id;
}

if (!empty($status)) {
    $where[] = "wea.status = ?";
    $params[] = $status;
}

if (!empty($role)) {
    $where[] = "wea.role = ?";
    $params[] = $role;
}

/* date filter */
if (!empty($from_date)) {
    $where[] = "DATE(wea.created_at) >= ?";
    $params[] = $from_date;
}

if (!empty($to_date)) {
    $where[] = "DATE(wea.created_at) <= ?";
    $params[] = $to_date;
}

/* search (employee name / mobile மட்டும்) */
if (!empty($search)) {
    $where[] = "(
        u.name LIKE ? OR
        u.mobile LIKE ?
    )";
    $searchTerm = "%$search%";
    array_push($params, $searchTerm, $searchTerm);
}

/* build where */
$where_sql = "";
if (!empty($where)) {
    $where_sql = "WHERE " . implode(" AND ", $where);
}

/* ========================= MAIN QUERY ========================= */
$sql = "
    SELECT
        wea.id,
        wea.work_id,
        wea.employee_id,
        wea.role,
        wea.status,
        wea.created_at,

        u.name AS employee_name,
        u.mobile AS employee_mobile

    FROM work_employee_assignments wea
    LEFT JOIN users u ON u.id = wea.employee_id

    $where_sql

    ORDER BY wea.id DESC
    LIMIT $limit OFFSET $offset
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$data = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* ========================= COUNT ========================= */
$count_sql = "
    SELECT COUNT(*) as total
    FROM work_employee_assignments wea
    LEFT JOIN users u ON u.id = wea.employee_id
    $where_sql
";

$stmt = $pdo->prepare($count_sql);
$stmt->execute($params);
$total = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

/* ========================= RESPONSE ========================= */
response(true, "Employee assignment list", [
    "pagination" => [
        "current_page" => $page,
        "per_page"     => $limit,
        "total"        => (int)$total,
        "total_pages"  => ceil($total / $limit)
    ],
    "filters" => [
        "work_id"   => $work_id,
        "status"    => $status,
        "role"      => $role,
        "search"    => $search,
        "from_date" => $from_date,
        "to_date"   => $to_date
    ],
    "data" => $data
]);