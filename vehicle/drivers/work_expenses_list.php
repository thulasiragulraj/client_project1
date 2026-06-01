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
   INPUTS
========================= */
$page   = max(1, (int)($_GET['page'] ?? 1));
$limit  = max(1, min(100, (int)($_GET['limit'] ?? 10)));
$offset = ($page - 1) * $limit;

$q            = trim($_GET['q'] ?? '');
$work_id      = (int)($_GET['work_id'] ?? 0);
$driver_id    = (int)($_GET['driver_id'] ?? 0);
$expense_type = strtoupper(trim($_GET['expense_type'] ?? ''));

$from_date = $_GET['from_date'] ?? '';
$to_date   = $_GET['to_date'] ?? '';

$sort_by  = $_GET['sort_by'] ?? 'dwe.id';
$sort_dir = strtoupper($_GET['sort_dir'] ?? 'DESC');

$allowed_sort = ['dwe.id','dwe.amount','dwe.created_at'];
if (!in_array($sort_by, $allowed_sort)) {
    $sort_by = 'dwe.id';
}

if (!in_array($sort_dir, ['ASC','DESC'])) {
    $sort_dir = 'DESC';
}

/* =========================
   BASE QUERY
========================= */
$sql = "
SELECT 
    dwe.*,
    u.name AS driver_name,
    u.mobile AS driver_mobile,
    vw.status AS work_status,
    vw.start_date,
    vw.end_date
FROM driver_work_expenses dwe
JOIN users u ON dwe.driver_id = u.id
JOIN vehicle_works vw ON dwe.work_id = vw.id
WHERE 1=1
";

$params = [];

/* =========================
   ROLE FILTER
========================= */
if ($current_user_role === 'DRIVER') {
    $sql .= " AND dwe.driver_id = ? ";
    $params[] = $current_user_id;
}

/* =========================
   OWNER FILTERS
========================= */
if ($current_user_role === 'OWNER') {

    if ($driver_id > 0) {
        $sql .= " AND dwe.driver_id = ? ";
        $params[] = $driver_id;
    }

    if ($work_id > 0) {
        $sql .= " AND dwe.work_id = ? ";
        $params[] = $work_id;
    }

    if ($expense_type) {
        $allowed_types = ['DIESEL','FOOD','TOLL','OTHER'];
        if (!in_array($expense_type, $allowed_types)) {
            response(false, "Invalid expense type filter", null, 422);
        }
        $sql .= " AND dwe.expense_type = ? ";
        $params[] = $expense_type;
    }

    if ($from_date && $to_date) {
        if (strtotime($to_date) < strtotime($from_date)) {
            response(false, "Invalid date range", null, 422);
        }
        $sql .= " AND DATE(dwe.created_at) BETWEEN ? AND ? ";
        $params[] = $from_date;
        $params[] = $to_date;
    }
}

/* =========================
   SEARCH (q)
========================= */
if ($q !== '') {
    $sql .= " AND (
        dwe.id LIKE ? OR
        u.name LIKE ? OR
        u.mobile LIKE ? OR
        dwe.notes LIKE ?
    ) ";
    $params[] = "%$q%";
    $params[] = "%$q%";
    $params[] = "%$q%";
    $params[] = "%$q%";
}

/* =========================
   TOTAL COUNT
========================= */
$count_sql = "SELECT COUNT(*) FROM ($sql) as total";
$stmt = $pdo->prepare($count_sql);
$stmt->execute($params);
$total_records = $stmt->fetchColumn();

/* =========================
   FINAL QUERY
========================= */
$sql .= " ORDER BY $sort_by $sort_dir LIMIT $limit OFFSET $offset";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$data = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   RESPONSE
========================= */
response(true, "Driver expenses fetched successfully", [
    "page" => $page,
    "limit" => $limit,
    "total_records" => (int)$total_records,
    "data" => $data
]);