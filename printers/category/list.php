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
$page       = max((int)($_GET['page'] ?? 1), 1);
$limit      = max((int)($_GET['limit'] ?? 20), 1);
$offset     = ($page - 1) * $limit;

$q          = trim($_GET['q'] ?? '');
$is_active  = $_GET['is_active'] ?? '';

$sort_by    = trim($_GET['sort_by'] ?? 'sort_order');
$sort_order = strtoupper(trim($_GET['sort_order'] ?? 'ASC'));

/* =========================
   VALIDATIONS
========================= */
$allowed_sort_by = [
    'id',
    'name',
    'sort_order',
    'is_active',
    'created_at'
];

if (!in_array($sort_by, $allowed_sort_by)) {
    $sort_by = 'sort_order';
}

if (!in_array($sort_order, ['ASC', 'DESC'])) {
    $sort_order = 'ASC';
}

if ($is_active !== '' && !in_array((string)$is_active, ['0', '1'], true)) {
    response(false, "is_active must be 0 or 1", null, 422);
}

/* =========================
   FILTER BUILD
========================= */
$where = [];
$params = [];

/* SEARCH */
if ($q !== '') {
    $where[] = "(
        name LIKE ?
        OR id LIKE ?
    )";

    $search = "%{$q}%";

    $params[] = $search;
    $params[] = $search;
}

/* ACTIVE FILTER */
if ($is_active !== '') {
    $where[] = "is_active = ?";
    $params[] = (int)$is_active;
}

$where_sql = '';

if (!empty($where)) {
    $where_sql = 'WHERE ' . implode(' AND ', $where);
}

try {

    /* =========================
       COUNT
    ========================= */
    $countSql = "
        SELECT COUNT(*)
        FROM print_categories
        $where_sql
    ";

    $stmt = $pdo->prepare($countSql);
    $stmt->execute($params);

    $total = (int)$stmt->fetchColumn();

    /* =========================
       FETCH DATA
    ========================= */
    $sql = "
        SELECT
            id,
            name,
            sort_order,
            is_active,
            created_at
        FROM print_categories
        $where_sql
        ORDER BY $sort_by $sort_order
        LIMIT $limit OFFSET $offset
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    response(true, "Print categories fetched successfully", [
        "page" => $page,
        "limit" => $limit,
        "total" => $total,
        "total_pages" => ceil($total / $limit),
        "filters" => [
            "q" => $q,
            "is_active" => $is_active
        ],
        "data" => $rows
    ]);

} catch (Exception $e) {

    response(false, "Failed to fetch categories", [
        "error" => $e->getMessage()
    ], 500);
}