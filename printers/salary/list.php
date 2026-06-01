<?php
ob_start();

/* ===============================
   HEADERS + CORS
=============================== */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

/* ===============================
   DB + AUTH
=============================== */
require_once("../../config/database.php");
require_once("../../helpers/auth.php");

/* ===============================
   RESPONSE
=============================== */
function response($success,$message,$data=null,$code=200){
    http_response_code($code);

    echo json_encode([
        "success"=>$success,
        "message"=>$message,
        "data"=>$data
    ]);

    exit;
}

/* ===============================
   METHOD CHECK
=============================== */
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    response(false,"Invalid request method",null,405);
}

/* ===============================
   ROLE CHECK
=============================== */
if ($current_user_role !== 'OWNER') {
    response(false,"Access denied. OWNER only",null,403);
}

/* ===============================
   INPUTS
=============================== */
$page       = max((int)($_GET['page'] ?? 1),1);
$limit      = min(max((int)($_GET['limit'] ?? 10),1),100);
$offset     = ($page - 1) * $limit;

$q          = trim($_GET['q'] ?? '');
$printer_id = (int)($_GET['printer_id'] ?? 0);
$status     = strtoupper(trim($_GET['status'] ?? ''));
$from_date  = trim($_GET['from_date'] ?? '');
$to_date    = trim($_GET['to_date'] ?? '');
$today      = (int)($_GET['today'] ?? 0);

/* ===============================
   VALIDATIONS
=============================== */
$allowed_status = ['UNPAID','PARTIAL','PAID'];

if ($status && !in_array($status,$allowed_status)) {
    response(false,"Invalid status filter",null,422);
}

foreach ([
    'from_date' => $from_date,
    'to_date'   => $to_date
] as $field => $value) {
    if ($value && !strtotime($value)) {
        response(false,"Invalid {$field}",null,422);
    }
}

/* ===============================
   BUILD WHERE
=============================== */
$where = [];
$params = [];

if ($printer_id > 0) {
    $where[] = "ps.printer_id = ?";
    $params[] = $printer_id;
}

if ($status) {
    $where[] = "ps.status = ?";
    $params[] = $status;
}

if ($today === 1) {
    $where[] = "DATE(ps.created_at) = CURDATE()";
} else {
    if ($from_date) {
        $where[] = "DATE(ps.created_at) >= ?";
        $params[] = $from_date;
    }

    if ($to_date) {
        $where[] = "DATE(ps.created_at) <= ?";
        $params[] = $to_date;
    }
}

if ($q !== '') {
    $search = "%{$q}%";

    $where[] = "(
        ps.salary_no LIKE ?
        OR u.name LIKE ?
        OR ps.notes LIKE ?
    )";

    array_push($params,$search,$search,$search);
}

$where_sql = $where ? "WHERE ".implode(" AND ",$where) : "";

/* ===============================
   TOTAL RECORDS
=============================== */
$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM printer_salaries ps
    JOIN users u ON u.id = ps.printer_id
    $where_sql
");
$stmt->execute($params);

$total_records = (int)$stmt->fetchColumn();

/* ===============================
   FETCH SALARIES
=============================== */
$stmt = $pdo->prepare("
    SELECT
        ps.*,

        u.name AS printer_name,
        u.mobile AS printer_mobile,

        cb.name AS created_by_name

    FROM printer_salaries ps

    JOIN users u
        ON u.id = ps.printer_id

    LEFT JOIN users cb
        ON cb.id = ps.created_by

    $where_sql

    ORDER BY ps.id DESC
    LIMIT $limit OFFSET $offset
");
$stmt->execute($params);

$salaries = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* ===============================
   SUMMARY
=============================== */
$stmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total_salary_records,
        COALESCE(SUM(ps.final_salary),0) AS total_final_salary,
        COALESCE(SUM(ps.paid_amount),0) AS total_paid_amount,
        COALESCE(SUM(ps.balance_amount),0) AS total_balance_amount
    FROM printer_salaries ps
    JOIN users u ON u.id = ps.printer_id
    $where_sql
");
$stmt->execute($params);

$summary = $stmt->fetch(PDO::FETCH_ASSOC);

/* ===============================
   RESPONSE
=============================== */
response(true,"Printer salaries fetched successfully",[
    "pagination" => [
        "page"          => $page,
        "limit"         => $limit,
        "total_records" => $total_records,
        "total_pages"   => ceil($total_records / $limit)
    ],

    "filters" => [
        "q"          => $q,
        "printer_id" => $printer_id ?: null,
        "status"     => $status ?: null,
        "from_date"  => $from_date ?: null,
        "to_date"    => $to_date ?: null,
        "today"      => $today
    ],

    "summary" => [
        "total_salary_records" => (int)$summary['total_salary_records'],
        "total_final_salary"   => (float)$summary['total_final_salary'],
        "total_paid_amount"    => (float)$summary['total_paid_amount'],
        "total_balance_amount" => (float)$summary['total_balance_amount']
    ],

    "salaries" => $salaries
]);