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
   RESPONSE
========================= */
function response($success, $message, $data = null, $code = 200) {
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
   ROLE CHECK
========================= */
if ($current_user_role !== 'OWNER') {
    response(false, "Access denied. OWNER only", null, 403);
}

/* =========================
   INPUTS
========================= */
$page           = max((int)($_GET['page'] ?? 1), 1);
$limit          = max((int)($_GET['limit'] ?? 20), 1);
$offset         = ($page - 1) * $limit;

$q              = trim($_GET['q'] ?? '');
$invoice_id     = (int)($_GET['invoice_id'] ?? 0);
$customer_id    = (int)($_GET['customer_id'] ?? 0);
$work_id        = (int)($_GET['work_id'] ?? 0);
$payment_method = strtoupper(trim($_GET['payment_method'] ?? ''));
$from_date      = trim($_GET['from_date'] ?? '');
$to_date        = trim($_GET['to_date'] ?? '');

$sort_by        = trim($_GET['sort_by'] ?? 'id');
$sort_order     = strtoupper(trim($_GET['sort_order'] ?? 'DESC'));

/* =========================
   SORT VALIDATION
========================= */
$allowed_sort_by = [
    'id',
    'amount',
    'payment_date',
    'created_at'
];

if (!in_array($sort_by, $allowed_sort_by)) {
    $sort_by = 'id';
}

if (!in_array($sort_order, ['ASC', 'DESC'])) {
    $sort_order = 'DESC';
}

/* =========================
   FILTER BUILD
========================= */
$where = [];
$params = [];

/* SEARCH */
if ($q !== '') {
    $where[] = "(
        vip.id LIKE ?
        OR vip.invoice_id LIKE ?
        OR vi.work_id LIKE ?
        OR vip.reference_no LIKE ?
        OR vip.payment_method LIKE ?
        OR c.name LIKE ?
        OR c.phone LIKE ?
        OR c.email LIKE ?
    )";

    $search = "%{$q}%";

    array_push(
        $params,
        $search,
        $search,
        $search,
        $search,
        $search,
        $search,
        $search,
        $search
    );
}

/* FILTERS */
if ($invoice_id > 0) {
    $where[] = "vip.invoice_id = ?";
    $params[] = $invoice_id;
}

if ($customer_id > 0) {
    $where[] = "vi.customer_id = ?";
    $params[] = $customer_id;
}

if ($work_id > 0) {
    $where[] = "vi.work_id = ?";
    $params[] = $work_id;
}

if ($payment_method !== '') {
    $where[] = "vip.payment_method = ?";
    $params[] = $payment_method;
}

if ($from_date !== '') {
    $where[] = "DATE(vip.payment_date) >= ?";
    $params[] = $from_date;
}

if ($to_date !== '') {
    $where[] = "DATE(vip.payment_date) <= ?";
    $params[] = $to_date;
}

$where_sql = '';

if (!empty($where)) {
    $where_sql = 'WHERE ' . implode(' AND ', $where);
}

try {

    /* =========================
       TOTAL COUNT
    ========================= */
    $count_sql = "
        SELECT COUNT(*)
        FROM vehicle_invoice_payments vip
        LEFT JOIN vehicle_invoices vi ON vi.id = vip.invoice_id
        LEFT JOIN customers c ON c.id = vi.customer_id
        $where_sql
    ";

    $stmt = $pdo->prepare($count_sql);
    $stmt->execute($params);

    $total = (int)$stmt->fetchColumn();

    /* =========================
       TOTAL AMOUNT SUMMARY
    ========================= */
    $sum_sql = "
        SELECT COALESCE(SUM(vip.amount),0)
        FROM vehicle_invoice_payments vip
        LEFT JOIN vehicle_invoices vi ON vi.id = vip.invoice_id
        LEFT JOIN customers c ON c.id = vi.customer_id
        $where_sql
    ";

    $stmt = $pdo->prepare($sum_sql);
    $stmt->execute($params);

    $total_amount = (float)$stmt->fetchColumn();

    /* =========================
       LIST QUERY
    ========================= */
    $sql = "
        SELECT
            vip.*,

            vi.work_id,
            vi.customer_id,
            vi.final_total,
            vi.paid_amount,
            vi.balance_amount,
            vi.status AS invoice_status,

            c.name AS customer_name,
            c.phone AS customer_phone,
            c.email AS customer_email

        FROM vehicle_invoice_payments vip

        LEFT JOIN vehicle_invoices vi
            ON vi.id = vip.invoice_id

        LEFT JOIN customers c
            ON c.id = vi.customer_id

        $where_sql

        ORDER BY vip.$sort_by $sort_order

        LIMIT $limit OFFSET $offset
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    response(true, "Payment list fetched successfully", [
        "page" => $page,
        "limit" => $limit,
        "total" => $total,
        "total_pages" => ceil($total / $limit),
        "total_amount" => $total_amount,
        "filters" => [
            "q" => $q,
            "invoice_id" => $invoice_id,
            "customer_id" => $customer_id,
            "work_id" => $work_id,
            "payment_method" => $payment_method,
            "from_date" => $from_date,
            "to_date" => $to_date
        ],
        "data" => $rows
    ]);

} catch (Exception $e) {

    response(false, "Failed to fetch payments", [
        "error" => $e->getMessage()
    ], 500);
}