<?php
ob_start();

/* ===============================
   HEADERS + CORS
=============================== */
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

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
   METHOD / ROLE
=============================== */
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    response(false,"Invalid request method",null,405);
}

if ($current_user_role !== 'OWNER') {
    response(false,"Access denied. OWNER only",null,403);
}

/* ===============================
   INPUTS
=============================== */
$page           = max((int)($_GET['page'] ?? 1), 1);
$limit          = max((int)($_GET['limit'] ?? 10), 1);
$limit          = min($limit, 100);
$offset         = ($page - 1) * $limit;

$q              = trim($_GET['q'] ?? '');
$invoice_id     = (int)($_GET['invoice_id'] ?? 0);
$customer_id    = (int)($_GET['customer_id'] ?? 0);
$received_by    = (int)($_GET['received_by'] ?? 0);
$payment_method = strtoupper(trim($_GET['payment_method'] ?? ''));
$from_date      = trim($_GET['from_date'] ?? '');
$to_date        = trim($_GET['to_date'] ?? '');
$today          = (int)($_GET['today'] ?? 0);

/* ===============================
   VALIDATIONS
=============================== */
$allowed_methods = [
    'CASH',
    'UPI',
    'CARD',
    'BANK_TRANSFER',
    'CHEQUE'
];

if ($payment_method && !in_array($payment_method,$allowed_methods)) {
    response(false,"Invalid payment_method filter",null,422);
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
$where  = [];
$params = [];

if ($invoice_id > 0) {
    $where[] = "pip.invoice_id = ?";
    $params[] = $invoice_id;
}

if ($customer_id > 0) {
    $where[] = "pi.customer_id = ?";
    $params[] = $customer_id;
}

if ($received_by > 0) {
    $where[] = "pip.received_by = ?";
    $params[] = $received_by;
}

if ($payment_method) {
    $where[] = "pip.payment_method = ?";
    $params[] = $payment_method;
}

if ($today === 1) {
    $where[] = "DATE(pip.payment_date) = CURDATE()";
} else {

    if ($from_date) {
        $where[] = "DATE(pip.payment_date) >= ?";
        $params[] = $from_date;
    }

    if ($to_date) {
        $where[] = "DATE(pip.payment_date) <= ?";
        $params[] = $to_date;
    }
}

if ($q !== '') {
    $search = "%{$q}%";

    $where[] = "(
        pi.invoice_no LIKE ?
        OR c.name LIKE ?
        OR pip.reference_no LIKE ?
        OR pip.notes LIKE ?
        OR u.name LIKE ?
    )";

    array_push(
        $params,
        $search,
        $search,
        $search,
        $search,
        $search
    );
}

$where_sql = $where ? "WHERE ".implode(" AND ",$where) : "";

/* ===============================
   TOTAL COUNT
=============================== */
$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM print_invoice_payments pip
    JOIN print_invoices pi ON pi.id = pip.invoice_id
    JOIN customers c ON c.id = pi.customer_id
    LEFT JOIN users u ON u.id = pip.received_by
    $where_sql
");
$stmt->execute($params);

$total_records = (int)$stmt->fetchColumn();

/* ===============================
   FETCH PAYMENTS
=============================== */
$stmt = $pdo->prepare("
    SELECT
        pip.*,

        pi.invoice_no,
        pi.final_total,
        pi.status AS invoice_status,

        c.id   AS customer_id,
        c.name AS customer_name,

        u.id   AS received_by_id,
        u.name AS received_by_name

    FROM print_invoice_payments pip

    JOIN print_invoices pi
        ON pi.id = pip.invoice_id

    JOIN customers c
        ON c.id = pi.customer_id

    LEFT JOIN users u
        ON u.id = pip.received_by

    $where_sql

    ORDER BY pip.id DESC
    LIMIT $limit OFFSET $offset
");
$stmt->execute($params);

$payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* ===============================
   SUMMARY
=============================== */
$stmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total_payments,
        COALESCE(SUM(pip.amount),0) AS total_amount
    FROM print_invoice_payments pip
    JOIN print_invoices pi ON pi.id = pip.invoice_id
    JOIN customers c ON c.id = pi.customer_id
    LEFT JOIN users u ON u.id = pip.received_by
    $where_sql
");
$stmt->execute($params);

$summary = $stmt->fetch(PDO::FETCH_ASSOC);

/* ===============================
   RESPONSE
=============================== */
response(true,"Payments fetched successfully",[
    "pagination" => [
        "page"          => $page,
        "limit"         => $limit,
        "total_records" => $total_records,
        "total_pages"   => ceil($total_records / $limit)
    ],

    "filters" => [
        "q"              => $q,
        "invoice_id"     => $invoice_id ?: null,
        "customer_id"    => $customer_id ?: null,
        "received_by"    => $received_by ?: null,
        "payment_method" => $payment_method ?: null,
        "from_date"      => $from_date ?: null,
        "to_date"        => $to_date ?: null,
        "today"          => $today
    ],

    "summary" => [
        "total_payments" => (int)$summary['total_payments'],
        "total_amount"   => (float)$summary['total_amount']
    ],

    "payments" => $payments
]);