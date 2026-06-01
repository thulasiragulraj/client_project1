<?php
ob_start();

/* ===============================
   HEADERS + CORS
=============================== */
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

/* ===============================
   PREFLIGHT
=============================== */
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
   METHOD CHECK
=============================== */
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    response(false,"Invalid request method",null,405);
}

/* =========================
   ROLE CHECK
========================= */
if (!in_array($current_user_role, ['OWNER','PRINTER'])) {
    response(false,"Access denied. OWNER / PRINTER only",null,403);
}

/* ===============================
   INPUTS
=============================== */
$page         = max((int)($_GET['page'] ?? 1), 1);
$limit        = max((int)($_GET['limit'] ?? 10), 1);
$limit        = min($limit, 100);
$offset       = ($page - 1) * $limit;

$q            = trim($_GET['q'] ?? '');
$status       = strtoupper(trim($_GET['status'] ?? ''));
$print_status = strtoupper(trim($_GET['print_status'] ?? ''));
$customer_id  = (int)($_GET['customer_id'] ?? 0);
$printer_id   = (int)($_GET['printer_id'] ?? 0);
$from_date    = trim($_GET['from_date'] ?? '');
$to_date      = trim($_GET['to_date'] ?? '');
$due_from     = trim($_GET['due_from'] ?? '');
$due_to       = trim($_GET['due_to'] ?? '');
$today        = (int)($_GET['today'] ?? 0);

/* ===============================
   VALIDATIONS
=============================== */
$allowed_status = ['UNPAID','PARTIAL','PAID'];
$allowed_print_status = ['PENDING','IN_PROGRESS','PRINTED','DELIVERED'];

if ($status && !in_array($status,$allowed_status)) {
    response(false,"Invalid status filter",null,422);
}

if ($print_status && !in_array($print_status,$allowed_print_status)) {
    response(false,"Invalid print_status filter",null,422);
}

$dateFields = [
    'from_date' => $from_date,
    'to_date'   => $to_date,
    'due_from'  => $due_from,
    'due_to'    => $due_to
];

foreach ($dateFields as $field => $value) {
    if ($value && !strtotime($value)) {
        response(false,"Invalid {$field}",null,422);
    }
}

/* ===============================
   BUILD WHERE
=============================== */
$where = [];
$params = [];

/* ==========================================
   ROLE BASED FILTER
   OWNER  -> FULL DATA
   PRINTER -> ONLY OWN INVOICES
========================================== */
if ($current_user_role === 'PRINTER') {

    $where[] = "(
        pi.printer_id = ?
        OR pi.created_by = ?
    )";

    $params[] = $current_user_id;
    $params[] = $current_user_id;
}

if ($status) {
    $where[] = "pi.status = ?";
    $params[] = $status;
}

if ($print_status) {
    $where[] = "pi.print_status = ?";
    $params[] = $print_status;
}

if ($customer_id > 0) {
    $where[] = "pi.customer_id = ?";
    $params[] = $customer_id;
}

/* ==========================================
   OWNER ONLY CAN FILTER ANY PRINTER
========================================== */
if ($printer_id > 0) {

    if ($current_user_role === 'OWNER') {

        $where[] = "pi.printer_id = ?";
        $params[] = $printer_id;

    } else {

        /* PRINTER CAN ONLY ACCESS OWN DATA */
        if ($printer_id !== (int)$current_user_id) {
            response(false,"Access denied for selected printer",null,403);
        }

        $where[] = "pi.printer_id = ?";
        $params[] = $printer_id;
    }
}

if ($today === 1) {

    $where[] = "DATE(pi.created_at) = CURDATE()";

} else {

    if ($from_date) {
        $where[] = "DATE(pi.created_at) >= ?";
        $params[] = $from_date;
    }

    if ($to_date) {
        $where[] = "DATE(pi.created_at) <= ?";
        $params[] = $to_date;
    }
}

if ($due_from) {
    $where[] = "pi.due_date >= ?";
    $params[] = $due_from;
}

if ($due_to) {
    $where[] = "pi.due_date <= ?";
    $params[] = $due_to;
}

if ($q !== '') {

    $where[] = "(
        pi.invoice_no LIKE ?
        OR c.name LIKE ?
        OR u.name LIKE ?
        OR pi.notes LIKE ?
    )";

    $search = "%{$q}%";

    array_push($params,$search,$search,$search,$search);
}

$where_sql = $where ? "WHERE ".implode(" AND ",$where) : "";

/* ===============================
   TOTAL COUNT
=============================== */
$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM print_invoices pi
    JOIN customers c ON c.id = pi.customer_id
    LEFT JOIN users u ON u.id = pi.printer_id
    $where_sql
");

$stmt->execute($params);

$total_records = (int)$stmt->fetchColumn();

/* ===============================
   FETCH INVOICES
=============================== */
$stmt = $pdo->prepare("
    SELECT
        pi.*,
        c.name AS customer_name,
        u.name AS printer_name
    FROM print_invoices pi
    JOIN customers c ON c.id = pi.customer_id
    LEFT JOIN users u ON u.id = pi.printer_id
    $where_sql
    ORDER BY pi.id DESC
    LIMIT $limit OFFSET $offset
");

$stmt->execute($params);

$invoices = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* ===============================
   FETCH ITEMS + PAYMENTS
=============================== */
foreach ($invoices as &$invoice) {

    /* ITEMS */
    $stmt = $pdo->prepare("
        SELECT
            pii.*,
            pp.name AS product_name,
            pv.variant_name
        FROM print_invoice_items pii
        JOIN print_products pp
            ON pp.id = pii.product_id
        LEFT JOIN print_product_variants pv
            ON pv.id = pii.variant_id
        WHERE pii.invoice_id = ?
        ORDER BY pii.id ASC
    ");

    $stmt->execute([$invoice['id']]);

    $invoice['items'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /* PAYMENT SUMMARY */
    $stmt = $pdo->prepare("
        SELECT
            COUNT(*) AS payment_count,
            COALESCE(SUM(amount),0) AS total_paid
        FROM print_invoice_payments
        WHERE invoice_id = ?
    ");

    $stmt->execute([$invoice['id']]);

    $invoice['payment_summary'] = $stmt->fetch(PDO::FETCH_ASSOC);
}

/* ===============================
   RESPONSE
=============================== */
response(true,"Invoices fetched successfully",[
    "pagination" => [
        "page" => $page,
        "limit" => $limit,
        "total_records" => $total_records,
        "total_pages" => ceil($total_records / $limit)
    ],

    "filters" => [
        "q" => $q,
        "status" => $status,
        "print_status" => $print_status,
        "customer_id" => $customer_id ?: null,
        "printer_id" => $printer_id ?: null,
        "from_date" => $from_date ?: null,
        "to_date" => $to_date ?: null,
        "due_from" => $due_from ?: null,
        "due_to" => $due_to ?: null,
        "today" => $today
    ],

    "invoices" => $invoices
]);