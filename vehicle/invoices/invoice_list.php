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
$page        = max((int)($_GET['page'] ?? 1), 1);
$limit       = max((int)($_GET['limit'] ?? 20), 1);
$offset      = ($page - 1) * $limit;

$q           = trim($_GET['q'] ?? '');
$status      = trim($_GET['status'] ?? '');
$customer_id = (int)($_GET['customer_id'] ?? 0);
$work_id     = (int)($_GET['work_id'] ?? 0);
$from_date   = trim($_GET['from_date'] ?? '');
$to_date     = trim($_GET['to_date'] ?? '');

$sort_by     = trim($_GET['sort_by'] ?? 'id');
$sort_order  = strtoupper(trim($_GET['sort_order'] ?? 'DESC'));

/* =========================
   SORT VALIDATION
========================= */
$allowed_sort_by = [
    'id',
    'created_at',
    'final_total',
    'paid_amount',
    'balance_amount',
    'status'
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
        vi.id LIKE ?
        OR vi.work_id LIKE ?
        OR c.name LIKE ?
        OR c.phone LIKE ?
        OR c.email LIKE ?
    )";

    $search = "%{$q}%";

    array_push($params,
        $search,
        $search,
        $search,
        $search,
        $search
    );
}

/* STATUS */
if ($status !== '') {
    $where[] = "vi.status = ?";
    $params[] = $status;
}

/* CUSTOMER */
if ($customer_id > 0) {
    $where[] = "vi.customer_id = ?";
    $params[] = $customer_id;
}

/* WORK */
if ($work_id > 0) {
    $where[] = "vi.work_id = ?";
    $params[] = $work_id;
}

/* DATE RANGE */
if ($from_date !== '') {
    $where[] = "DATE(vi.created_at) >= ?";
    $params[] = $from_date;
}

if ($to_date !== '') {
    $where[] = "DATE(vi.created_at) <= ?";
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
        FROM vehicle_invoices vi
        LEFT JOIN customers c ON c.id = vi.customer_id
        $where_sql
    ";

    $stmt = $pdo->prepare($count_sql);
    $stmt->execute($params);

    $total = (int)$stmt->fetchColumn();

    /* =========================
       LIST QUERY
    ========================= */
    $sql = "
        SELECT
            vi.*,

            c.name  AS customer_name,
            c.phone AS customer_phone,
            c.email AS customer_email,

            vw.status AS work_status,
            vw.actual_km

        FROM vehicle_invoices vi

        LEFT JOIN customers c
            ON c.id = vi.customer_id

        LEFT JOIN vehicle_works vw
            ON vw.id = vi.work_id

        $where_sql

        ORDER BY vi.$sort_by $sort_order

        LIMIT $limit OFFSET $offset
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    response(true, "Invoice list fetched successfully", [
        "page" => $page,
        "limit" => $limit,
        "total" => $total,
        "total_pages" => ceil($total / $limit),
        "filters" => [
            "q" => $q,
            "status" => $status,
            "customer_id" => $customer_id,
            "work_id" => $work_id,
            "from_date" => $from_date,
            "to_date" => $to_date
        ],
        "data" => $rows
    ]);

} catch (Exception $e) {

    response(false, "Failed to fetch invoices", [
        "error" => $e->getMessage()
    ], 500);
}