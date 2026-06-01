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

$q           = trim($_GET['q'] ?? '');
$employee_id = (int)($_GET['employee_id'] ?? 0);
$work_id     = (int)($_GET['work_id'] ?? 0);
$salary_id   = (int)($_GET['salary_id'] ?? 0);
$method      = strtoupper(trim($_GET['payment_method'] ?? ''));

$from_date = $_GET['from_date'] ?? '';
$to_date   = $_GET['to_date'] ?? '';

$sort_by  = $_GET['sort_by'] ?? 'esp.id';
$sort_dir = strtoupper($_GET['sort_dir'] ?? 'DESC');

$allowed_sort = ['esp.id','esp.amount_paid','esp.payment_date','esp.created_at'];
if (!in_array($sort_by, $allowed_sort)) {
    $sort_by = 'esp.id';
}

if (!in_array($sort_dir, ['ASC','DESC'])) {
    $sort_dir = 'DESC';
}

/* =========================
   BASE QUERY
========================= */
$sql = "
SELECT 
    esp.*,
    u.name AS employee_name,
    u.mobile AS employee_mobile,
    vw.status AS work_status,
    wes.salary_amount,
    wes.paid_amount
FROM employee_salary_payments esp
JOIN users u ON esp.employee_id = u.id
JOIN vehicle_works vw ON esp.work_id = vw.id
JOIN work_employee_salaries wes ON esp.salary_id = wes.id
WHERE 1=1
";

$params = [];

/* =========================
   ROLE FILTER
========================= */
if ($current_user_role === 'EMPLOYEE') {
    $sql .= " AND esp.employee_id = ? ";
    $params[] = $current_user_id;
}

/* =========================
   OWNER FILTERS
========================= */
if ($current_user_role === 'OWNER') {

    if ($employee_id > 0) {
        $sql .= " AND esp.employee_id = ? ";
        $params[] = $employee_id;
    }

    if ($work_id > 0) {
        $sql .= " AND esp.work_id = ? ";
        $params[] = $work_id;
    }

    if ($salary_id > 0) {
        $sql .= " AND esp.salary_id = ? ";
        $params[] = $salary_id;
    }

    if ($method) {
        $allowed_methods = ['CASH','UPI','BANK','CARD'];
        if (!in_array($method, $allowed_methods)) {
            response(false, "Invalid payment method filter", null, 422);
        }
        $sql .= " AND esp.payment_method = ? ";
        $params[] = $method;
    }

    if ($from_date && $to_date) {
        if (strtotime($to_date) < strtotime($from_date)) {
            response(false, "Invalid date range", null, 422);
        }
        $sql .= " AND DATE(esp.payment_date) BETWEEN ? AND ? ";
        $params[] = $from_date;
        $params[] = $to_date;
    }
}

/* =========================
   SEARCH (q)
========================= */
if ($q !== '') {
    $sql .= " AND (
        esp.id LIKE ? OR
        u.name LIKE ? OR
        u.mobile LIKE ? OR
        esp.notes LIKE ?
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
response(true, "Salary payment list fetched successfully", [
    "page" => $page,
    "limit" => $limit,
    "total_records" => (int)$total_records,
    "data" => $data
]);