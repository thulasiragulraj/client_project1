<?php
/* ===============================
   HEADERS + CORS
================================ */
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

/* ===============================
   PREFLIGHT
================================ */
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once "../config/database.php";
require_once "../helpers/auth.php";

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
/* ✅ ADD HERE */
if ($current_user_role !== 'OWNER') {
    http_response_code(403);
    echo json_encode([
        "success" => false,
        "message" => "Access denied. OWNER only"
    ]);
    exit;
}
/* ===============================
   INPUT (GET PARAMS)
=============================== */
$page        = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit       = isset($_GET['limit']) ? (int)$_GET['limit'] : 10;
$status      = $_GET['status'] ?? null;
$customer_id = $_GET['customer_id'] ?? null;
$from_date   = $_GET['from_date'] ?? null;
$to_date     = $_GET['to_date'] ?? null;
$search      = $_GET['search'] ?? null;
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
$allowed_status = ['DRAFT','SENT','APPROVED','REJECTED','CANCELLED'];

if ($status && !in_array($status, $allowed_status)) {
    echo json_encode([
        "success" => false,
        "message" => "Invalid status filter"
    ]);
    exit;
}

if ($from_date && !strtotime($from_date)) {
    echo json_encode(["success"=>false,"message"=>"Invalid from_date"]);
    exit;
}

if ($to_date && !strtotime($to_date)) {
    echo json_encode(["success"=>false,"message"=>"Invalid to_date"]);
    exit;
}

/* ===============================
   BUILD WHERE CONDITIONS
=============================== */
$where  = [];
$params = [];

/* status filter */
if ($status) {
    $where[]  = "q.status = ?";
    $params[] = $status;
}

/* customer filter */
if ($customer_id && is_numeric($customer_id)) {
    $where[]  = "q.customer_id = ?";
    $params[] = $customer_id;
}

/* TODAY FILTER (priority) */
if ($today === 1) {
    $where[] = "DATE(q.created_at) = CURDATE()";
}
/* date range filter (only if today not used) */
else {
    if ($from_date) {
        $where[]  = "q.created_at >= ?";
        $params[] = $from_date . " 00:00:00";
    }

    if ($to_date) {
        $where[]  = "q.created_at <= ?";
        $params[] = $to_date . " 23:59:59";
    }
}

/* search filter */
if ($search) {
    $where[]  = "(q.quotation_no LIKE ? OR c.name LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$where_sql = $where ? ("WHERE " . implode(" AND ", $where)) : "";

/* ===============================
   TOTAL COUNT
=============================== */
$count_stmt = $pdo->prepare("
    SELECT COUNT(*) 
    FROM quotations q
    JOIN customers c ON c.id = q.customer_id
    $where_sql
");
$count_stmt->execute($params);
$total = (int)$count_stmt->fetchColumn();

/* ===============================
   FETCH DATA WITH PAYMENT COUNT & has_payment
=============================== */
$data_stmt = $pdo->prepare("
    SELECT
        q.id,
        q.quotation_no,
        q.customer_id,
        c.name AS customer_name,
        q.from_date,
        q.to_date,
        q.total_days,
        q.sub_total,
        q.gst_amount,
        q.grand_total,
        q.status,
        q.created_at,
        IFNULL(p.pay_count,0) AS payment_count,
        CASE WHEN IFNULL(p.pay_count,0) > 0 THEN 1 ELSE 0 END AS has_payment
    FROM quotations q
    JOIN customers c ON c.id = q.customer_id
    LEFT JOIN (
        SELECT i.quotation_id, COUNT(*) AS pay_count
        FROM invoices i
        JOIN payments p ON p.invoice_id = i.id
        GROUP BY i.quotation_id
    ) p ON p.quotation_id = q.id
    $where_sql
    ORDER BY q.id DESC
    LIMIT $limit OFFSET $offset
");
$data_stmt->execute($params);
$rows = $data_stmt->fetchAll(PDO::FETCH_ASSOC);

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
    "data" => $rows
]);
?>
