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

/* ========================= RESPONSE FUNCTION ========================= */
function response($success, $message, $data = null, $code = 200) {
    http_response_code($code);
    echo json_encode([
        "success" => $success,
        "message" => $message,
        "data" => $data
    ]);
    exit;
}

/* ========================= METHOD CHECK ========================= */
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    response(false, "Invalid request method", null, 405);
}

/* ========================= INPUT ========================= */
$page  = isset($_GET['page'])  ? max(1, (int)$_GET['page']) : 1;
$limit = isset($_GET['limit']) ? max(1, (int)$_GET['limit']) : 10;
$q     = trim($_GET['q'] ?? '');

$payment_status = $_GET['payment_status'] ?? '';
$from_date      = $_GET['from_date'] ?? '';
$to_date        = $_GET['to_date'] ?? '';

$offset = ($page - 1) * $limit;

/* ========================= BASE QUERY ========================= */
$where = [];
$params = [];

/* ========================= ROLE BASED FILTER ========================= */
if ($current_user_role === 'DRIVER') {
    $where[] = "dws.driver_id = ?";
    $params[] = $current_user_id;
}

/* ========================= SEARCH ========================= */
if (!empty($q)) {
    $where[] = "(
        dws.id LIKE ? OR
        dws.work_id LIKE ? OR
        dws.base_salary LIKE ? OR
        dws.total_salary LIKE ?
    )";

    $searchTerm = "%$q%";
    array_push($params, $searchTerm, $searchTerm, $searchTerm, $searchTerm);
}

/* ========================= FILTERS ========================= */
if (!empty($payment_status)) {
    $where[] = "dws.payment_status = ?";
    $params[] = $payment_status;
}

if (!empty($from_date)) {
    $where[] = "DATE(dws.created_at) >= ?";
    $params[] = $from_date;
}

if (!empty($to_date)) {
    $where[] = "DATE(dws.created_at) <= ?";
    $params[] = $to_date;
}

/* ========================= FINAL WHERE ========================= */
$whereSQL = "";
if (!empty($where)) {
    $whereSQL = "WHERE " . implode(" AND ", $where);
}

/* ========================= COUNT QUERY ========================= */
$countStmt = $pdo->prepare("
    SELECT COUNT(DISTINCT dws.id)
    FROM driver_work_salaries dws
    LEFT JOIN driver_salary_payments dsp 
        ON dsp.salary_id = dws.id
    $whereSQL
");
$countStmt->execute($params);
$total_records = (int)$countStmt->fetchColumn();

/* ========================= DATA QUERY ========================= */
$sql = "
    SELECT 
        dws.id,
        dws.work_id,
        dws.driver_id,
        dws.base_salary,
        dws.total_expenses,
        dws.total_salary,
        dws.payment_status,
        dws.created_at,

        /* ✅ TOTAL PAID */
        IFNULL(SUM(dsp.amount_paid), 0) AS paid_amount,

        /* ✅ REMAINING */
        (dws.total_salary - IFNULL(SUM(dsp.amount_paid), 0)) AS remaining_amount

    FROM driver_work_salaries dws

    LEFT JOIN driver_salary_payments dsp 
        ON dsp.salary_id = dws.id

    $whereSQL

    GROUP BY dws.id

    ORDER BY dws.id DESC
    LIMIT $limit OFFSET $offset
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$data = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* ========================= RESPONSE ========================= */
response(true, "Salary list fetched successfully", [
    "pagination" => [
        "current_page" => $page,
        "limit" => $limit,
        "total_records" => $total_records,
        "total_pages" => ceil($total_records / $limit)
    ],
    "filters" => [
        "q" => $q,
        "payment_status" => $payment_status,
        "from_date" => $from_date,
        "to_date" => $to_date
    ],
    "data" => $data
]);