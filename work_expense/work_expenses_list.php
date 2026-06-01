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
$page  = max((int)($_GET['page'] ?? 1), 1);
$limit = min(max((int)($_GET['limit'] ?? 10), 1), 100);
$offset = ($page - 1) * $limit;

$work_id        = $_GET['work_id'] ?? null;
$staff_id       = $_GET['staff_id'] ?? null;
$status         = isset($_GET['status']) ? strtoupper(trim($_GET['status'])) : null;
$payment_status = isset($_GET['payment_status']) ? strtoupper(trim($_GET['payment_status'])) : null;

$q         = trim($_GET['q'] ?? '');
$from_date = $_GET['from_date'] ?? null;
$to_date   = $_GET['to_date'] ?? null;

/* =========================
   VALIDATION
========================= */
if ($work_id !== null && !is_numeric($work_id)) {
    response(false, "Invalid work_id", null, 422);
}

if ($staff_id !== null && !is_numeric($staff_id)) {
    response(false, "Invalid staff_id", null, 422);
}

if ($from_date && !strtotime($from_date)) {
    response(false, "Invalid from_date", null, 422);
}

if ($to_date && !strtotime($to_date)) {
    response(false, "Invalid to_date", null, 422);
}

/* =========================
   BUILD WHERE
========================= */
$where  = [];
$params = [];

/* STAFF ACCESS */
if ($current_user_role === 'STAFF') {
    $where[]  = "w.assigned_staff_id = ?";
    $params[] = $current_user_id;
}

/* FILTERS */
if ($work_id) {
    $where[]  = "we.work_id = ?";
    $params[] = $work_id;
}

if ($staff_id && $current_user_role === 'OWNER') {
    $where[]  = "we.staff_id = ?";
    $params[] = $staff_id;
}

if ($status) {
    $allowedStatus = ['PENDING','ASSIGNED','IN_PROGRESS','ON_HOLD','COMPLETED','CANCELLED'];

    if (!in_array($status, $allowedStatus)) {
        response(false, "Invalid status", null, 422);
    }

    $where[]  = "w.status = ?";
    $params[] = $status;
}

if ($payment_status) {
    $allowedPaymentStatus = ['UNPAID','PARTIAL','PAID'];

    if (!in_array($payment_status, $allowedPaymentStatus)) {
        response(false, "Invalid payment_status", null, 422);
    }

    $where[]  = "we.payment_status = ?";
    $params[] = $payment_status;
}

/* SEARCH */
if ($q !== '') {
    $where[] = "(
        w.work_name LIKE ?
        OR u.name LIKE ?
        OR we.extra_expense_description LIKE ?
    )";

    $params[] = "%{$q}%";
    $params[] = "%{$q}%";
    $params[] = "%{$q}%";
}

/* DATE FILTER */
if ($from_date) {
    $where[]  = "we.created_at >= ?";
    $params[] = $from_date . " 00:00:00";
}

if ($to_date) {
    $where[]  = "we.created_at <= ?";
    $params[] = $to_date . " 23:59:59";
}

$whereSql = $where ? "WHERE " . implode(" AND ", $where) : "";

/* =========================
   COUNT QUERY
========================= */
$countSql = "
    SELECT COUNT(*)
    FROM work_expenses we
    JOIN works w ON w.id = we.work_id
    LEFT JOIN users u ON u.id = we.staff_id
    $whereSql
";

$stmt = $pdo->prepare($countSql);
$stmt->execute($params);
$total = (int)$stmt->fetchColumn();

/* =========================
   MAIN DATA QUERY
========================= */
$sql = "
    SELECT
        we.id,
        we.work_id,
        w.work_name,
        w.status,

        we.staff_id,
        u.name AS staff_name,

        we.salary_amount,
        we.extra_expense,
        we.total_expense,

        we.paid_amount,
        we.balance_amount,
        we.payment_status,

        we.extra_expense_description,

        we.created_at,
        we.updated_at

    FROM work_expenses we
    JOIN works w ON w.id = we.work_id
    LEFT JOIN users u ON u.id = we.staff_id

    $whereSql

    ORDER BY we.id DESC
    LIMIT $limit OFFSET $offset
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$data = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   RESPONSE
========================= */
response(true, "Work expense summary fetched", [
    "pagination" => [
        "page" => $page,
        "limit" => $limit,
        "total_records" => $total,
        "total_pages" => ceil($total / $limit)
    ],

    "filters_applied" => [
        "work_id"        => $work_id,
        "staff_id"       => $staff_id,
        "status"         => $status,
        "payment_status" => $payment_status,
        "q"              => $q,
        "from_date"      => $from_date,
        "to_date"        => $to_date
    ],

    "data" => $data
]);