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
        "data" => $data
    ]);
    exit;
}

/* ========================= METHOD ========================= */
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    response(false, "Invalid request method", null, 405);
}

/* ========================= INPUT ========================= */
$page  = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$limit = isset($_GET['limit']) ? max(1, (int)$_GET['limit']) : 10;
$q     = trim($_GET['q'] ?? '');

$salary_id     = (int)($_GET['salary_id'] ?? 0);
$payment_method = trim($_GET['payment_method'] ?? '');
$from_date     = $_GET['from_date'] ?? '';
$to_date       = $_GET['to_date'] ?? '';

$offset = ($page - 1) * $limit;

/* ========================= WHERE ========================= */
$where = [];
$params = [];

/* ROLE FILTER */
if ($current_user_role === 'DRIVER') {
    $where[] = "dsp.driver_id = ?";
    $params[] = $current_user_id;
}

/* SEARCH */
if (!empty($q)) {
    $where[] = "(
        dsp.id LIKE ? OR
        dsp.salary_id LIKE ? OR
        dsp.amount_paid LIKE ? OR
        dsp.payment_method LIKE ? OR
        dsp.notes LIKE ?
    )";

    $search = "%$q%";
    array_push($params, $search, $search, $search, $search, $search);
}

/* FILTERS */
if ($salary_id > 0) {
    $where[] = "dsp.salary_id = ?";
    $params[] = $salary_id;
}

if (!empty($payment_method)) {
    $where[] = "dsp.payment_method = ?";
    $params[] = $payment_method;
}

if (!empty($from_date)) {
    $where[] = "DATE(dsp.payment_date) >= ?";
    $params[] = $from_date;
}

if (!empty($to_date)) {
    $where[] = "DATE(dsp.payment_date) <= ?";
    $params[] = $to_date;
}

/* FINAL WHERE */
$whereSQL = !empty($where) ? "WHERE " . implode(" AND ", $where) : "";

/* ========================= COUNT ========================= */
$countStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM driver_salary_payments dsp
    $whereSQL
");
$countStmt->execute($params);
$total_records = (int)$countStmt->fetchColumn();

/* ========================= DATA QUERY ========================= */
$sql = "
SELECT 
    dsp.id,
    dsp.salary_id,
    dsp.work_id,
    dsp.driver_id,
    dsp.amount_paid,
    dsp.payment_method,
    dsp.notes,
    dsp.payment_date,

    dws.total_salary,
    dws.paid_amount,
    (dws.total_salary - dws.paid_amount) AS remaining_amount,
    dws.payment_status

FROM driver_salary_payments dsp
JOIN driver_work_salaries dws ON dws.id = dsp.salary_id

$whereSQL

ORDER BY dsp.id DESC
LIMIT $limit OFFSET $offset
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$data = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* ========================= RESPONSE ========================= */
response(true, "Payment list fetched successfully", [
    "pagination" => [
        "current_page" => $page,
        "limit" => $limit,
        "total_records" => $total_records,
        "total_pages" => ceil($total_records / $limit)
    ],
    "filters" => [
        "q" => $q,
        "salary_id" => $salary_id,
        "payment_method" => $payment_method,
        "from_date" => $from_date,
        "to_date" => $to_date
    ],
    "data" => $data
]);