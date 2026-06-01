<?php
ob_start();

header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once("../../config/database.php");
require_once("../../helpers/auth.php");

function response($success,$message,$data=null,$code=200){
    http_response_code($code);
    echo json_encode([
        "success"=>$success,
        "message"=>$message,
        "data"=>$data
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    response(false,"Invalid request method",null,405);
}

if ($current_user_role !== 'OWNER') {
    response(false,"Access denied. OWNER only",null,403);
}

/* INPUTS */
$page           = max((int)($_GET['page'] ?? 1),1);
$limit          = min(max((int)($_GET['limit'] ?? 10),1),100);
$offset         = ($page - 1) * $limit;

$q              = trim($_GET['q'] ?? '');
$salary_id      = (int)($_GET['salary_id'] ?? 0);
$printer_id     = (int)($_GET['printer_id'] ?? 0);
$paid_by        = (int)($_GET['paid_by'] ?? 0);
$payment_method = strtoupper(trim($_GET['payment_method'] ?? ''));
$from_date      = trim($_GET['from_date'] ?? '');
$to_date        = trim($_GET['to_date'] ?? '');
$today          = (int)($_GET['today'] ?? 0);

/* VALIDATION */
$allowed_methods = ['CASH','UPI','CARD','BANK_TRANSFER','CHEQUE'];

if ($payment_method && !in_array($payment_method,$allowed_methods)) {
    response(false,"Invalid payment_method filter",null,422);
}

foreach ([
    'from_date'=>$from_date,
    'to_date'=>$to_date
] as $field=>$value){
    if ($value && !strtotime($value)) {
        response(false,"Invalid {$field}",null,422);
    }
}

/* WHERE */
$where = [];
$params = [];

if ($salary_id > 0) {
    $where[] = "psp.salary_id = ?";
    $params[] = $salary_id;
}

if ($printer_id > 0) {
    $where[] = "ps.printer_id = ?";
    $params[] = $printer_id;
}

if ($paid_by > 0) {
    $where[] = "psp.paid_by = ?";
    $params[] = $paid_by;
}

if ($payment_method) {
    $where[] = "psp.payment_method = ?";
    $params[] = $payment_method;
}

if ($today === 1) {
    $where[] = "DATE(psp.payment_date)=CURDATE()";
} else {
    if ($from_date) {
        $where[] = "DATE(psp.payment_date)>=?";
        $params[] = $from_date;
    }
    if ($to_date) {
        $where[] = "DATE(psp.payment_date)<=?";
        $params[] = $to_date;
    }
}

if ($q !== '') {
    $search = "%{$q}%";

    $where[] = "(
        ps.salary_no LIKE ?
        OR u.name LIKE ?
        OR psp.reference_no LIKE ?
        OR psp.notes LIKE ?
        OR pb.name LIKE ?
    )";

    array_push($params,$search,$search,$search,$search,$search);
}

$where_sql = $where ? "WHERE ".implode(" AND ",$where) : "";

/* COUNT */
$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM printer_salary_payments psp
    JOIN printer_salaries ps ON ps.id=psp.salary_id
    JOIN users u ON u.id=ps.printer_id
    LEFT JOIN users pb ON pb.id=psp.paid_by
    $where_sql
");
$stmt->execute($params);

$total_records = (int)$stmt->fetchColumn();

/* DATA */
$stmt = $pdo->prepare("
    SELECT
        psp.*,

        ps.salary_no,
        ps.final_salary,
        ps.status AS salary_status,

        u.id AS printer_id,
        u.name AS printer_name,

        pb.name AS paid_by_name

    FROM printer_salary_payments psp

    JOIN printer_salaries ps
        ON ps.id = psp.salary_id

    JOIN users u
        ON u.id = ps.printer_id

    LEFT JOIN users pb
        ON pb.id = psp.paid_by

    $where_sql

    ORDER BY psp.id DESC
    LIMIT $limit OFFSET $offset
");
$stmt->execute($params);

$payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* SUMMARY */
$stmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total_payments,
        COALESCE(SUM(psp.amount),0) AS total_amount
    FROM printer_salary_payments psp
    JOIN printer_salaries ps ON ps.id=psp.salary_id
    JOIN users u ON u.id=ps.printer_id
    LEFT JOIN users pb ON pb.id=psp.paid_by
    $where_sql
");
$stmt->execute($params);

$summary = $stmt->fetch(PDO::FETCH_ASSOC);

response(true,"Salary payments fetched successfully",[
    "pagination"=>[
        "page"=>$page,
        "limit"=>$limit,
        "total_records"=>$total_records,
        "total_pages"=>ceil($total_records/$limit)
    ],
    "filters"=>[
        "q"=>$q,
        "salary_id"=>$salary_id ?: null,
        "printer_id"=>$printer_id ?: null,
        "paid_by"=>$paid_by ?: null,
        "payment_method"=>$payment_method ?: null,
        "from_date"=>$from_date ?: null,
        "to_date"=>$to_date ?: null,
        "today"=>$today
    ],
    "summary"=>[
        "total_payments"=>(int)$summary['total_payments'],
        "total_amount"=>(float)$summary['total_amount']
    ],
    "payments"=>$payments
]);