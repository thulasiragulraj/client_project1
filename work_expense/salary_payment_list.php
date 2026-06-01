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
function response($success, $message, $data = null, $code = 200){
    http_response_code($code);
    echo json_encode([
        "success" => $success,
        "message" => $message,
        "data"    => $data
    ]);
    exit;
}

/* =========================
   METHOD / ROLE CHECK
========================= */
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    response(false, "Invalid request method", null, 405);
}

if ($current_user_role !== 'OWNER') {
    response(false, "Access denied. OWNER only", null, 403);
}

/* =========================
   INPUTS
========================= */
$page  = max((int)($_GET['page'] ?? 1), 1);
$limit = min(max((int)($_GET['limit'] ?? 10), 1), 100);
$offset = ($page - 1) * $limit;

$work_expense_id = $_GET['work_expense_id'] ?? null;
$work_id         = $_GET['work_id'] ?? null;
$staff_id        = $_GET['staff_id'] ?? null;
$payment_method  = isset($_GET['payment_method']) ? strtoupper(trim($_GET['payment_method'])) : null;

$q = trim($_GET['q'] ?? '');

$from_date = $_GET['from_date'] ?? null;
$to_date   = $_GET['to_date'] ?? null;

/* =========================
   VALIDATIONS
========================= */
$allowed_methods = [
    'CASH',
    'UPI',
    'CARD',
    'BANK_TRANSFER',
    'CHEQUE',
    'OTHER'
];

if ($work_expense_id !== null && !is_numeric($work_expense_id)) {
    response(false, "Invalid work_expense_id", null, 422);
}

if ($work_id !== null && !is_numeric($work_id)) {
    response(false, "Invalid work_id", null, 422);
}

if ($staff_id !== null && !is_numeric($staff_id)) {
    response(false, "Invalid staff_id", null, 422);
}

if ($payment_method && !in_array($payment_method, $allowed_methods)) {
    response(false, "Invalid payment_method", null, 422);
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
$where = [];
$params = [];

if ($work_expense_id) {
    $where[] = "wep.work_expense_id = ?";
    $params[] = $work_expense_id;
}

if ($work_id) {
    $where[] = "wep.work_id = ?";
    $params[] = $work_id;
}

if ($staff_id) {
    $where[] = "wep.staff_id = ?";
    $params[] = $staff_id;
}

if ($payment_method) {
    $where[] = "wep.payment_method = ?";
    $params[] = $payment_method;
}

if ($q !== '') {
    $where[] = "(
        w.work_name LIKE ?
        OR su.name LIKE ?
        OR ru.name LIKE ?
        OR wep.reference_no LIKE ?
        OR wep.notes LIKE ?
    )";

    $params[] = "%{$q}%";
    $params[] = "%{$q}%";
    $params[] = "%{$q}%";
    $params[] = "%{$q}%";
    $params[] = "%{$q}%";
}

if ($from_date) {
    $where[] = "wep.payment_date >= ?";
    $params[] = $from_date . " 00:00:00";
}

if ($to_date) {
    $where[] = "wep.payment_date <= ?";
    $params[] = $to_date . " 23:59:59";
}

$whereSql = $where ? "WHERE " . implode(" AND ", $where) : "";

/* =========================
   COUNT QUERY
========================= */
$countSql = "
    SELECT COUNT(*)
    FROM work_expense_payments wep
    LEFT JOIN works w ON w.id = wep.work_id
    LEFT JOIN users su ON su.id = wep.staff_id
    LEFT JOIN users ru ON ru.id = wep.received_by
    $whereSql
";

$stmt = $pdo->prepare($countSql);
$stmt->execute($params);
$total = (int)$stmt->fetchColumn();

/* =========================
   DATA QUERY
========================= */
$sql = "
    SELECT
        wep.id,
        wep.work_expense_id,

        wep.work_id,
        w.work_name,

        wep.staff_id,
        su.name AS staff_name,

        wep.amount_paid,
        wep.payment_method,
        wep.reference_no,
        wep.notes,
        wep.payment_date,

        wep.received_by,
        ru.name AS received_by_name,

        wep.created_at

    FROM work_expense_payments wep

    LEFT JOIN works w ON w.id = wep.work_id
    LEFT JOIN users su ON su.id = wep.staff_id
    LEFT JOIN users ru ON ru.id = wep.received_by

    $whereSql

    ORDER BY wep.id DESC
    LIMIT $limit OFFSET $offset
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$data = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   RESPONSE
========================= */
response(true, "Salary payment list fetched successfully", [
    "pagination" => [
        "page"          => $page,
        "limit"         => $limit,
        "total_records" => $total,
        "total_pages"   => ceil($total / $limit)
    ],

    "filters_applied" => [
        "work_expense_id" => $work_expense_id,
        "work_id"         => $work_id,
        "staff_id"        => $staff_id,
        "payment_method"  => $payment_method,
        "q"               => $q,
        "from_date"       => $from_date,
        "to_date"         => $to_date
    ],

    "data" => $data
]);