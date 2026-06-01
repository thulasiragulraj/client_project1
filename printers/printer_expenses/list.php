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
if (!in_array($current_user_role,['OWNER','PRINTER'])) {
    response(false,"Access denied. OWNER / PRINTER only",null,403);
}

/* ===============================
   INPUTS
=============================== */
$page         = max((int)($_GET['page'] ?? 1), 1);
$limit        = min(max((int)($_GET['limit'] ?? 10), 1), 100);
$offset       = ($page - 1) * $limit;

$q            = trim($_GET['q'] ?? '');
$expense_name = strtoupper(trim($_GET['expense_name'] ?? ''));
$printer_id   = (int)($_GET['printer_id'] ?? 0);
$created_by   = (int)($_GET['created_by'] ?? 0);
$from_date    = trim($_GET['from_date'] ?? '');
$to_date      = trim($_GET['to_date'] ?? '');
$today        = (int)($_GET['today'] ?? 0);

/* ===============================
   VALIDATIONS
=============================== */
$allowed_expenses = [
    'PAPER',
    'INK',
    'TONER',
    'LAMINATION_SHEET',
    'VINYL',
    'FLEX',
    'FOAM_BOARD',
    'CUTOUT_MATERIAL',
    'BINDING_MATERIAL',
    'PACKING_MATERIAL',
    'MACHINE_SERVICE',
    'MACHINE_PARTS',
    'ELECTRICITY',
    'RENT',
    'TRANSPORT',
    'HELPER_WAGES',
    'DESIGN_CHARGES',
    'OUTSOURCE_PRINTING',
    'MISCELLANEOUS'
];

if ($expense_name && !in_array($expense_name,$allowed_expenses)) {
    response(false,"Invalid expense_name filter",null,422);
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

/* PRINTER CAN SEE ONLY OWN */
if ($current_user_role === 'PRINTER') {
    $where[] = "pe.printer_id = ?";
    $params[] = $current_user_id;
}

/* FILTERS */
if ($expense_name) {
    $where[] = "pe.expense_name = ?";
    $params[] = $expense_name;
}

if ($printer_id > 0 && $current_user_role === 'OWNER') {
    $where[] = "pe.printer_id = ?";
    $params[] = $printer_id;
}

if ($created_by > 0) {
    $where[] = "pe.created_by = ?";
    $params[] = $created_by;
}

if ($today === 1) {
    $where[] = "pe.expense_date = CURDATE()";
} else {
    if ($from_date) {
        $where[] = "pe.expense_date >= ?";
        $params[] = $from_date;
    }

    if ($to_date) {
        $where[] = "pe.expense_date <= ?";
        $params[] = $to_date;
    }
}

if ($q !== '') {
    $search = "%{$q}%";

    $where[] = "(
        pe.expense_no LIKE ?
        OR pe.expense_name LIKE ?
        OR pe.description LIKE ?
        OR pe.reference_no LIKE ?
        OR printer.name LIKE ?
        OR creator.name LIKE ?
    )";

    array_push(
        $params,
        $search,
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
    FROM printer_expenses pe
    LEFT JOIN users printer ON printer.id = pe.printer_id
    LEFT JOIN users creator ON creator.id = pe.created_by
    $where_sql
");
$stmt->execute($params);

$total_records = (int)$stmt->fetchColumn();

/* ===============================
   FETCH DATA
=============================== */
$stmt = $pdo->prepare("
    SELECT
        pe.*,

        printer.name AS printer_name,

        creator.name AS created_by_name

    FROM printer_expenses pe

    LEFT JOIN users printer
        ON printer.id = pe.printer_id

    LEFT JOIN users creator
        ON creator.id = pe.created_by

    $where_sql

    ORDER BY pe.id DESC
    LIMIT $limit OFFSET $offset
");
$stmt->execute($params);

$expenses = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* ===============================
   SUMMARY
=============================== */
$stmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total_expenses,
        COALESCE(SUM(pe.total_amount),0) AS total_amount
    FROM printer_expenses pe
    LEFT JOIN users printer ON printer.id = pe.printer_id
    LEFT JOIN users creator ON creator.id = pe.created_by
    $where_sql
");
$stmt->execute($params);

$summary = $stmt->fetch(PDO::FETCH_ASSOC);

/* ===============================
   RESPONSE
=============================== */
response(true,"Printer expenses fetched successfully",[
    "pagination" => [
        "page"          => $page,
        "limit"         => $limit,
        "total_records" => $total_records,
        "total_pages"   => ceil($total_records / $limit)
    ],

    "filters" => [
        "q"            => $q,
        "expense_name" => $expense_name ?: null,
        "printer_id"   => $printer_id ?: null,
        "created_by"   => $created_by ?: null,
        "from_date"    => $from_date ?: null,
        "to_date"      => $to_date ?: null,
        "today"        => $today
    ],

    "summary" => [
        "total_expenses" => (int)$summary['total_expenses'],
        "total_amount"   => (float)$summary['total_amount']
    ],

    "expenses" => $expenses
]);