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
   METHOD VALIDATION
=============================== */
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode([
        "success" => false,
        "message" => "Invalid request method"
    ]);
    exit;
}

/* ===============================
   ROLE CHECK
=============================== */
if (!in_array($current_user_role, ['OWNER','PRINTER'])) {
    http_response_code(403);
    echo json_encode([
        "success" => false,
        "message" => "Access denied. OWNER / PRINTER only"
    ]);
    exit;
}

/* ===============================
   INPUTS
=============================== */
$page        = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit       = isset($_GET['limit']) ? (int)$_GET['limit'] : 10;

$status      = $_GET['status'] ?? null;
$customer_id = $_GET['customer_id'] ?? null;
$printer_id  = $_GET['printer_id'] ?? null;
$from_date   = $_GET['from_date'] ?? null;
$to_date     = $_GET['to_date'] ?? null;
$q           = $_GET['q'] ?? null;
$today       = isset($_GET['today']) ? (int)$_GET['today'] : 0;

/* ===============================
   PAGINATION VALIDATION
=============================== */
if ($page < 1) $page = 1;
if ($limit < 1) $limit = 10;
if ($limit > 100) $limit = 100;

$offset = ($page - 1) * $limit;

/* ===============================
   FILTER VALIDATION
=============================== */
$allowed_status = [
    'DRAFT',
    'SENT',
    'APPROVED',
    'REJECTED',
    'CONVERTED',
    'CANCELLED'
];

if ($status && !in_array($status, $allowed_status)) {
    echo json_encode([
        "success" => false,
        "message" => "Invalid status filter"
    ]);
    exit;
}

if ($from_date && !strtotime($from_date)) {
    echo json_encode([
        "success" => false,
        "message" => "Invalid from_date"
    ]);
    exit;
}

if ($to_date && !strtotime($to_date)) {
    echo json_encode([
        "success" => false,
        "message" => "Invalid to_date"
    ]);
    exit;
}

/* ===============================
   BUILD WHERE
=============================== */
$where  = [];
$params = [];

/* HIDE CANCELLED ALWAYS */
$where[] = "pq.status != 'CANCELLED'";

/* PRINTER ACCESS LIMIT */
if ($current_user_role === 'PRINTER') {
    $where[]  = "pq.printer_id = ?";
    $params[] = $current_user_id;
}

/* STATUS */
if ($status) {
    $where[]  = "pq.status = ?";
    $params[] = $status;
}

/* CUSTOMER */
if ($customer_id && is_numeric($customer_id)) {
    $where[]  = "pq.customer_id = ?";
    $params[] = $customer_id;
}

/* PRINTER FILTER */
if ($printer_id && is_numeric($printer_id)) {
    $where[]  = "pq.printer_id = ?";
    $params[] = $printer_id;
}

/* TODAY FILTER */
if ($today === 1) {
    $where[] = "DATE(pq.created_at) = CURDATE()";
}
else {
    if ($from_date) {
        $where[]  = "pq.created_at >= ?";
        $params[] = $from_date . " 00:00:00";
    }

    if ($to_date) {
        $where[]  = "pq.created_at <= ?";
        $params[] = $to_date . " 23:59:59";
    }
}

/* SEARCH */
if ($q) {
    $where[] = "(
        pq.quotation_no LIKE ?
        OR c.name LIKE ?
        OR u.name LIKE ?
        OR pq.notes LIKE ?
    )";

    $params[] = "%$q%";
    $params[] = "%$q%";
    $params[] = "%$q%";
    $params[] = "%$q%";
}

$where_sql = $where ? ("WHERE " . implode(" AND ", $where)) : "";

/* ===============================
   TOTAL COUNT
=============================== */
$count_stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM print_quotations pq
    JOIN customers c ON c.id = pq.customer_id
    LEFT JOIN users u ON u.id = pq.printer_id
    $where_sql
");
$count_stmt->execute($params);

$total = (int)$count_stmt->fetchColumn();

/* ===============================
   FETCH DATA
=============================== */
$data_stmt = $pdo->prepare("
    SELECT
        pq.*,
        c.name AS customer_name,
        u.name AS printer_name
    FROM print_quotations pq
    JOIN customers c ON c.id = pq.customer_id
    LEFT JOIN users u ON u.id = pq.printer_id
    $where_sql
    ORDER BY pq.id DESC
    LIMIT $limit OFFSET $offset
");
$data_stmt->execute($params);

$rows = $data_stmt->fetchAll(PDO::FETCH_ASSOC);

/* ===============================
   FETCH ITEMS
=============================== */
foreach ($rows as &$row) {

    $stmt = $pdo->prepare("
        SELECT
            pqi.*,
            pp.name AS product_name,
            pv.variant_name
        FROM print_quotation_items pqi
        JOIN print_products pp
            ON pp.id = pqi.product_id
        LEFT JOIN print_product_variants pv
            ON pv.id = pqi.variant_id
        WHERE pqi.quotation_id = ?
        ORDER BY pqi.id ASC
    ");

    $stmt->execute([$row['id']]);

    $row['items'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/* ===============================
   RESPONSE
=============================== */
echo json_encode([
    "success" => true,
    "pagination" => [
        "page" => $page,
        "limit" => $limit,
        "total_records" => $total,
        "total_pages" => ceil($total / $limit)
    ],
    "filters" => [
        "q" => $q,
        "status" => $status,
        "customer_id" => $customer_id,
        "printer_id" => $printer_id,
        "from_date" => $from_date,
        "to_date" => $to_date,
        "today" => $today
    ],
    "data" => $rows
]);