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
   RESPONSE HELPER
========================= */
function response($success, $message, $data = null, $code = 200)
{
    http_response_code($code);

    echo json_encode([
        "success" => $success,
        "message" => $message,
        "data"    => $data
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
   ROLE CHECK
========================= */
if ($current_user_role !== 'OWNER') {
    response(false, "Access denied. OWNER only", null, 403);
}

/* =========================
   INPUTS
========================= */
$page         = max((int)($_GET['page'] ?? 1), 1);
$limit        = min(max((int)($_GET['limit'] ?? 10), 1), 100);
$offset       = ($page - 1) * $limit;

$invoice_id   = (int)($_GET['invoice_id'] ?? 0);
$invoice_no   = trim($_GET['invoice_no'] ?? '');
$work_id      = (int)($_GET['work_id'] ?? 0);
$quotation_id = (int)($_GET['quotation_id'] ?? 0);
$customer_id  = (int)($_GET['customer_id'] ?? 0);
$product_id   = (int)($_GET['product_id'] ?? 0);
$status       = trim($_GET['status'] ?? '');
$q            = trim($_GET['q'] ?? '');
$from_date    = trim($_GET['from_date'] ?? '');
$to_date      = trim($_GET['to_date'] ?? '');

/* =========================
   VALIDATIONS
========================= */
$allowedStatuses = ['OPEN','PARTIAL','PAID','CANCELLED'];

if ($status !== '' && !in_array($status, $allowedStatuses, true)) {
    response(false, "Invalid status", null, 422);
}

if ($from_date && !strtotime($from_date)) {
    response(false, "Invalid from_date", null, 422);
}

if ($to_date && !strtotime($to_date)) {
    response(false, "Invalid to_date", null, 422);
}

if ($from_date && $to_date && $from_date > $to_date) {
    response(false, "from_date must be <= to_date", null, 422);
}

/* =========================
   WHERE BUILD
========================= */
$where  = [];
$params = [];

if ($invoice_id > 0) {
    $where[] = "i.id = ?";
    $params[] = $invoice_id;
}

if ($invoice_no !== '') {
    $where[] = "i.invoice_no = ?";
    $params[] = $invoice_no;
}

if ($work_id > 0) {
    $where[] = "i.work_id = ?";
    $params[] = $work_id;
}

if ($quotation_id > 0) {
    $where[] = "i.quotation_id = ?";
    $params[] = $quotation_id;
}

if ($customer_id > 0) {
    $where[] = "i.customer_id = ?";
    $params[] = $customer_id;
}

if ($status !== '') {
    $where[] = "i.status = ?";
    $params[] = $status;
}

if ($product_id > 0) {
    $where[] = "EXISTS (
        SELECT 1
        FROM invoice_items ii
        WHERE ii.invoice_id = i.id
          AND ii.product_id = ?
    )";
    $params[] = $product_id;
}

/* GLOBAL SEARCH */
if ($q !== '') {
    $where[] = "(
        i.invoice_no LIKE ?
        OR c.name LIKE ?
        OR qn.quotation_no LIKE ?
        OR w.work_name LIKE ?
    )";

    $params[] = "%$q%";
    $params[] = "%$q%";
    $params[] = "%$q%";
    $params[] = "%$q%";
}

if ($from_date) {
    $where[] = "DATE(i.created_at) >= ?";
    $params[] = $from_date;
}

if ($to_date) {
    $where[] = "DATE(i.created_at) <= ?";
    $params[] = $to_date;
}

$whereSql = $where ? "WHERE " . implode(" AND ", $where) : "";

/* =========================
   COUNT QUERY
========================= */
$countSql = "
    SELECT COUNT(DISTINCT i.id)
    FROM invoices i
    LEFT JOIN customers c ON c.id = i.customer_id
    LEFT JOIN quotations qn ON qn.id = i.quotation_id
    LEFT JOIN works w ON w.id = i.work_id
    $whereSql
";

$stmt = $pdo->prepare($countSql);
$stmt->execute($params);

$total_records = (int)$stmt->fetchColumn();

/* =========================
   MAIN QUERY
========================= */
$dataSql = "
    SELECT
        i.id,
        i.invoice_no,
        i.invoice_date,

        i.work_id,
        w.work_name,

        i.quotation_id,
        qn.quotation_no,

        i.customer_id,
        c.name AS customer_name,

        i.sub_total,
        i.gst_amount,
        i.total_amount,
        i.paid_amount,
        i.balance_amount,
        i.status,
        i.created_at

    FROM invoices i

    LEFT JOIN customers c ON c.id = i.customer_id
    LEFT JOIN quotations qn ON qn.id = i.quotation_id
    LEFT JOIN works w ON w.id = i.work_id

    $whereSql

    ORDER BY i.id DESC
    LIMIT $limit OFFSET $offset
";

$stmt = $pdo->prepare($dataSql);
$stmt->execute($params);

$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   FETCH ITEMS
========================= */
$itemStmt = $pdo->prepare("
    SELECT
        ii.id,
        ii.invoice_id,
        ii.product_id,
        p.product_name,
        ii.price_per_day,
        ii.gst_percentage,
        ii.total_days,
        ii.amount,
        ii.gst_amount,
        ii.created_at
    FROM invoice_items ii
    JOIN products p ON p.id = ii.product_id
    WHERE ii.invoice_id = ?
    ORDER BY ii.id ASC
");

foreach ($rows as &$row) {

    $itemStmt->execute([$row['id']]);

    $row['items'] = $itemStmt->fetchAll(PDO::FETCH_ASSOC);
}

/* =========================
   RESPONSE
========================= */
response(true, "Invoice list fetched successfully", [
    "pagination" => [
        "page" => $page,
        "limit" => $limit,
        "total_records" => $total_records,
        "total_pages" => ceil($total_records / $limit)
    ],
    "filters_applied" => [
        "invoice_id"   => $invoice_id ?: null,
        "invoice_no"   => $invoice_no ?: null,
        "work_id"      => $work_id ?: null,
        "quotation_id" => $quotation_id ?: null,
        "customer_id"  => $customer_id ?: null,
        "product_id"   => $product_id ?: null,
        "status"       => $status ?: null,
        "q"            => $q ?: null,
        "from_date"    => $from_date ?: null,
        "to_date"      => $to_date ?: null
    ],
    "rows" => $rows
]);