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
require_once("../../config/database.php");
require_once("../../helpers/auth.php");

/* =========================
   RESPONSE FUNCTION
========================= */
function response($success, $message, $data = null, $code = 200)
{
    http_response_code($code);

    echo json_encode([
        "success" => $success,
        "message" => $message,
        "data" => $data
    ]);

    exit;
}

/* =========================
   METHOD CHECK
========================= */
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    response(false, "Invalid request method", null, 405);
}

/* =========================
   PAGINATION
========================= */
$page = (int)($_GET['page'] ?? 1);
$limit = (int)($_GET['limit'] ?? 10);

if ($page <= 0) {
    $page = 1;
}

if ($limit <= 0 || $limit > 100) {
    $limit = 10;
}

$offset = ($page - 1) * $limit;

/* =========================
   FILTERS
========================= */
$q = trim($_GET['q'] ?? '');

$work_id = (int)($_GET['work_id'] ?? 0);
$employee_id = (int)($_GET['employee_id'] ?? 0);

$payment_status = strtoupper(trim($_GET['payment_status'] ?? ''));

$from_date = trim($_GET['from_date'] ?? '');
$to_date = trim($_GET['to_date'] ?? '');

/* =========================
   VALIDATIONS
========================= */
$allowed_payment_status = ['PENDING', 'PAID'];

if ($payment_status !== '' && !in_array($payment_status, $allowed_payment_status)) {
    response(false, "Invalid payment_status", null, 422);
}

if (!empty($from_date) && !strtotime($from_date)) {
    response(false, "Invalid from_date", null, 422);
}

if (!empty($to_date) && !strtotime($to_date)) {
    response(false, "Invalid to_date", null, 422);
}

if (!empty($from_date) && !empty($to_date)) {
    if (strtotime($from_date) > strtotime($to_date)) {
        response(false, "from_date cannot be greater than to_date", null, 422);
    }
}

/* =========================
   BASE QUERY
========================= */
$where = [];
$params = [];

/* =========================
   ROLE ACCESS
========================= */

/*
OWNER  -> ALL DATA
EMPLOYEE -> ONLY OWN DATA
*/

if ($current_user_role === 'EMPLOYEE') {

    $where[] = "wea.employee_id = ?";
    $params[] = $current_user_id;

} elseif ($current_user_role !== 'OWNER') {

    response(false, "Access denied", null, 403);
}

/* =========================
   FILTERS
========================= */

if ($work_id > 0) {
    $where[] = "wea.work_id = ?";
    $params[] = $work_id;
}

if ($employee_id > 0) {

    // employee cannot access others
    if (
        $current_user_role === 'EMPLOYEE'
        && $employee_id != $current_user_id
    ) {
        response(false, "Access denied for employee filter", null, 403);
    }

    $where[] = "wea.employee_id = ?";
    $params[] = $employee_id;
}

if ($payment_status !== '') {
    $where[] = "wes.payment_status = ?";
    $params[] = $payment_status;
}

if (!empty($from_date)) {
    $where[] = "DATE(wea.created_at) >= ?";
    $params[] = $from_date;
}

if (!empty($to_date)) {
    $where[] = "DATE(wea.created_at) <= ?";
    $params[] = $to_date;
}

/* =========================
   SEARCH
========================= */

if ($q !== '') {

    $where[] = "(
        u.name LIKE ?
        OR u.mobile LIKE ?
        OR wea.role LIKE ?
        OR wes.payment_status LIKE ?
        OR vw.status LIKE ?
        OR wea.id LIKE ?
        OR wea.work_id LIKE ?
    )";

    $search = "%{$q}%";

    $params[] = $search;
    $params[] = $search;
    $params[] = $search;
    $params[] = $search;
    $params[] = $search;
    $params[] = $search;
    $params[] = $search;
}

/* =========================
   WHERE BUILD
========================= */
$where_sql = '';

if (!empty($where)) {
    $where_sql = 'WHERE ' . implode(' AND ', $where);
}

/* =========================
   TOTAL COUNT
========================= */
$count_sql = "
    SELECT COUNT(*) AS total

    FROM work_employee_assignments wea

    JOIN users u
        ON wea.employee_id = u.id

    JOIN vehicle_works vw
        ON wea.work_id = vw.id

    LEFT JOIN work_employee_salaries wes
        ON wea.work_id = wes.work_id
        AND wea.employee_id = wes.employee_id

    $where_sql
";

$count_stmt = $pdo->prepare($count_sql);
$count_stmt->execute($params);

$total_records = (int)$count_stmt->fetchColumn();

/* =========================
   MAIN QUERY
========================= */
$sql = "
    SELECT

        wea.id,
        wea.work_id,
        wea.employee_id,
        wea.role,
        wea.created_at,

        u.name AS employee_name,
        u.mobile AS employee_mobile,

        vw.status AS work_status,
        vw.start_date,
        vw.end_date,
        vw.actual_km,

        wes.salary_amount,
        wes.paid_amount,
        wes.payment_status

    FROM work_employee_assignments wea

    JOIN users u
        ON wea.employee_id = u.id

    JOIN vehicle_works vw
        ON wea.work_id = vw.id

    LEFT JOIN work_employee_salaries wes
        ON wea.work_id = wes.work_id
        AND wea.employee_id = wes.employee_id

    $where_sql

    ORDER BY wea.id DESC

    LIMIT $limit OFFSET $offset
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   FORMAT DATA
========================= */
$list = [];

foreach ($rows as $row) {

    $list[] = [

        "assignment" => [
            "id" => (int)$row['id'],
            "work_id" => (int)$row['work_id'],
            "employee_id" => (int)$row['employee_id'],
            "employee_name" => $row['employee_name'],
            "employee_mobile" => $row['employee_mobile'],
            "role" => $row['role'],
            "created_at" => $row['created_at']
        ],

        "work" => [
            "status" => $row['work_status'],
            "start_date" => $row['start_date'],
            "end_date" => $row['end_date'],
            "actual_km" => (int)$row['actual_km']
        ],

        "salary" => [
            "salary_amount" => (float)($row['salary_amount'] ?? 0),
            "paid_amount" => (float)($row['paid_amount'] ?? 0),
            "balance_amount" => (float)(
                ($row['salary_amount'] ?? 0)
                - ($row['paid_amount'] ?? 0)
            ),
            "payment_status" => $row['payment_status'] ?? 'PENDING'
        ]
    ];
}

/* =========================
   FINAL RESPONSE
========================= */
response(true, "Employee salary list fetched successfully", [

    "pagination" => [
        "current_page" => $page,
        "limit" => $limit,
        "total_records" => $total_records,
        "total_pages" => ceil($total_records / $limit)
    ],

    "filters" => [
        "q" => $q,
        "work_id" => $work_id,
        "employee_id" => $employee_id,
        "payment_status" => $payment_status,
        "from_date" => $from_date,
        "to_date" => $to_date
    ],

    "list" => $list

]);