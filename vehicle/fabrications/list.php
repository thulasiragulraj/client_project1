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
   RESPONSE FUNCTION
========================= */
function response($success, $message, $data = null, $code = 200) {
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
   PAGINATION
========================= */
$page  = max((int)($_GET['page'] ?? 1), 1);
$limit = max((int)($_GET['limit'] ?? 20), 1);
$limit = min($limit, 100);

$offset = ($page - 1) * $limit;

/* =========================
   FILTERS
========================= */
$q            = trim($_GET['q'] ?? '');
$work_id       = (int)($_GET['work_id'] ?? 0);
$type          = strtoupper(trim($_GET['type'] ?? ''));
$min_amount    = $_GET['min_amount'] ?? null;
$max_amount    = $_GET['max_amount'] ?? null;
$from_date     = trim($_GET['from_date'] ?? '');
$to_date       = trim($_GET['to_date'] ?? '');

$sort_by       = $_GET['sort_by'] ?? 'wfc.id';
$sort_order    = strtoupper($_GET['sort_order'] ?? 'DESC');

/* =========================
   SORT VALIDATION
========================= */
$allowed_sort = [
    'id'         => 'wfc.id',
    'work_id'    => 'wfc.work_id',
    'type'       => 'wfc.type',
    'amount'     => 'wfc.amount',
    'created_at' => 'wfc.created_at'
];

$sort_by = $allowed_sort[$sort_by] ?? 'wfc.id';

if (!in_array($sort_order, ['ASC', 'DESC'])) {
    $sort_order = 'DESC';
}

/* =========================
   WHERE BUILD
========================= */
$where = [];
$params = [];

/* Search */
if ($q !== '') {
    $where[] = "(
        wfc.description LIKE ?
        OR wfc.type LIKE ?
        OR CAST(wfc.amount AS CHAR) LIKE ?
        OR CAST(wfc.work_id AS CHAR) LIKE ?
    )";

    $search = "%{$q}%";
    array_push($params, $search, $search, $search, $search);
}

/* work_id filter */
if ($work_id > 0) {
    $where[] = "wfc.work_id = ?";
    $params[] = $work_id;
}

/* type filter */
if ($type !== '') {

    $allowed_types = ['FLEX', 'FABRICATION', 'INSTALLATION'];

    if (!in_array($type, $allowed_types)) {
        response(false, "Invalid type filter", null, 422);
    }

    $where[] = "wfc.type = ?";
    $params[] = $type;
}

/* amount range */
if ($min_amount !== null && is_numeric($min_amount)) {
    $where[] = "wfc.amount >= ?";
    $params[] = $min_amount;
}

if ($max_amount !== null && is_numeric($max_amount)) {
    $where[] = "wfc.amount <= ?";
    $params[] = $max_amount;
}

/* date range */
if ($from_date !== '') {
    $where[] = "DATE(wfc.created_at) >= ?";
    $params[] = $from_date;
}

if ($to_date !== '') {
    $where[] = "DATE(wfc.created_at) <= ?";
    $params[] = $to_date;
}

$where_sql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

/* =========================
   TOTAL COUNT
========================= */
$count_sql = "
    SELECT COUNT(*) 
    FROM work_fabrication_charges wfc
    LEFT JOIN vehicle_works vw ON vw.id = wfc.work_id
    $where_sql
";

$stmt = $pdo->prepare($count_sql);
$stmt->execute($params);

$total = (int)$stmt->fetchColumn();

/* =========================
   FETCH DATA
========================= */
$data_sql = "
    SELECT
        wfc.id,
        wfc.work_id,
        wfc.type,
        wfc.description,
        wfc.amount,
        wfc.created_at,

        vw.quotation_id,
        vw.driver_id,
        vw.start_date,
        vw.end_date,
        vw.status AS work_status

    FROM work_fabrication_charges wfc
    LEFT JOIN vehicle_works vw ON vw.id = wfc.work_id

    $where_sql

    ORDER BY $sort_by $sort_order
    LIMIT $limit OFFSET $offset
";

$stmt = $pdo->prepare($data_sql);
$stmt->execute($params);

$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   RESPONSE
========================= */
response(true, "Fabrication charges fetched successfully", [
    "page"  => $page,
    "limit" => $limit,
    "total" => $total,
    "filters" => [
        "q"          => $q,
        "work_id"    => $work_id ?: null,
        "type"       => $type ?: null,
        "min_amount" => $min_amount,
        "max_amount" => $max_amount,
        "from_date"  => $from_date ?: null,
        "to_date"    => $to_date ?: null
    ],
    "data" => $rows
]);