<?php
ob_start();

/* =========================
   HEADERS
========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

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
function response($success,$message,$data=null,$code=200){
    http_response_code($code);
    echo json_encode([
        "success"=>$success,
        "message"=>$message,
        "data"=>$data
    ]);
    exit;
}

/* =========================
   METHOD CHECK
========================= */
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    response(false,"Invalid request method",null,405);
}

/* =========================
   ROLE CHECK
========================= */
if ($current_user_role !== 'OWNER') {
    response(false,"Access denied. OWNER only",null,403);
}

/* =========================
   INPUTS
========================= */
$q = trim($_GET['q'] ?? '');
$status = strtoupper(trim($_GET['status'] ?? ''));
$customer_id = (int)($_GET['customer_id'] ?? 0);

$from_date = $_GET['from_date'] ?? '';
$to_date   = $_GET['to_date'] ?? '';

$min_amount = $_GET['min_amount'] ?? '';
$max_amount = $_GET['max_amount'] ?? '';

$page  = max(1,(int)($_GET['page'] ?? 1));
$limit = min(100,max(1,(int)($_GET['limit'] ?? 10)));
$offset = ($page-1)*$limit;

/* =========================
   WHERE BUILD
========================= */
$where = [];
$params = [];

/* SEARCH (GLOBAL) */
if ($q !== '') {
    $where[] = "(
        c.name LIKE ? OR
        c.phone LIKE ? OR
        c.email LIKE ? OR
        v.vehicle_name LIKE ? OR
        v.vehicle_number LIKE ? OR
        vp.name LIKE ? OR
        qi.description LIKE ? OR
        qtn.status LIKE ? OR
        qtn.id LIKE ?
    )";

    for($i=0;$i<9;$i++){
        $params[] = "%$q%";
    }
}

/* STATUS */
if ($status !== '') {
    if (!in_array($status,['DRAFT','APPROVED','REJECTED'])) {
        response(false,"Invalid status filter",null,422);
    }
    $where[] = "qtn.status = ?";
    $params[] = $status;
}

/* CUSTOMER */
if ($customer_id > 0) {
    $where[] = "qtn.customer_id = ?";
    $params[] = $customer_id;
}

/* DATE FILTER */
if ($from_date && $to_date) {
    $where[] = "qtn.from_date >= ? AND qtn.to_date <= ?";
    $params[] = $from_date;
    $params[] = $to_date;
}

/* AMOUNT FILTER */
if ($min_amount !== '') {
    $where[] = "qtn.total_amount >= ?";
    $params[] = $min_amount;
}

if ($max_amount !== '') {
    $where[] = "qtn.total_amount <= ?";
    $params[] = $max_amount;
}

$where_sql = $where ? "WHERE ".implode(" AND ",$where) : "";

/* =========================
   MAIN QUERY
========================= */
$sql = "
SELECT 
    qtn.id,
    qtn.customer_id,
    c.name AS customer_name,
    qtn.from_date,
    qtn.to_date,
    qtn.total_days,
    qtn.total_amount,
    qtn.status,
    qtn.created_at
FROM vehicle_quotations qtn
JOIN customers c ON c.id = qtn.customer_id

LEFT JOIN vehicle_quotation_items qi ON qi.quotation_id = qtn.id
LEFT JOIN vehicles v ON v.id = qi.vehicle_id
LEFT JOIN vehicle_products vp ON vp.id = qi.product_id

$where_sql
GROUP BY qtn.id
ORDER BY qtn.id DESC
LIMIT $limit OFFSET $offset
";

$count_sql = "
SELECT COUNT(DISTINCT qtn.id)
FROM vehicle_quotations qtn
JOIN customers c ON c.id = qtn.customer_id
LEFT JOIN vehicle_quotation_items qi ON qi.quotation_id = qtn.id
LEFT JOIN vehicles v ON v.id = qi.vehicle_id
LEFT JOIN vehicle_products vp ON vp.id = qi.product_id
$where_sql
";

try{

    /* COUNT */
    $stmt = $pdo->prepare($count_sql);
    $stmt->execute($params);
    $total = $stmt->fetchColumn();

    /* DATA */
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    response(true,"Quotations fetched",[
         "pagination"=>[
            "total"=>(int)$total,
            "page"=>$page,
            "limit"=>$limit,
            "total_pages"=>ceil($total/$limit)
        ],
        "items"=>$rows
       
    ]);

}catch(Exception $e){
    response(false,"Query failed",["error"=>$e->getMessage()],500);
}