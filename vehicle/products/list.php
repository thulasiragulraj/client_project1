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
   DB
========================= */
require_once(__DIR__ . "/../../config/database.php");

/* =========================
   AUTH
========================= */
require_once(__DIR__ . "/../../helpers/auth.php");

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
   ROLE CHECK (OWNER ONLY)
========================= */
if ($current_user_role !== 'OWNER') {
    response(false, "Access denied. OWNER only", null, 403);
}

/* =========================
   INPUTS
========================= */
$q        = trim($_GET['q'] ?? '');
$category = strtoupper(trim($_GET['category'] ?? ''));
$status   = strtoupper(trim($_GET['status'] ?? ''));

/* =========================
   PAGINATION
========================= */
$page  = max(1, intval($_GET['page'] ?? 1));
$limit = max(1, intval($_GET['limit'] ?? 10));
$offset = ($page - 1) * $limit;

/* =========================
   VALIDATION
========================= */
$allowed_categories = ['LED','MIC','FLEX','BRANDING','OTHER'];
$allowed_status     = ['ACTIVE','INACTIVE'];

if ($category !== '' && !in_array($category, $allowed_categories)) {
    response(false, "Invalid category filter", null, 422);
}

if ($status !== '' && !in_array($status, $allowed_status)) {
    response(false, "Invalid status filter", null, 422);
}

try {

    /* =========================
       BASE QUERY
    ========================== */
    $sql = "
        SELECT id, name, category, description, status, created_at
        FROM vehicle_products
        WHERE 1=1
    ";

    $params = [];

    /* =========================
       SEARCH (GLOBAL q)
    ========================== */
    if ($q !== '') {
        $sql .= " AND (
            name LIKE :q OR
            description LIKE :q OR
            category LIKE :q OR
            status LIKE :q
        )";
        $params[':q'] = "%$q%";
    }

    /* =========================
       FILTERS
    ========================== */
    if ($category !== '') {
        $sql .= " AND category = :category";
        $params[':category'] = $category;
    }

    if ($status !== '') {
        $sql .= " AND status = :status";
        $params[':status'] = $status;
    }

    /* =========================
       COUNT QUERY
    ========================== */
    $countSql = str_replace(
        "SELECT id, name, category, description, status, created_at",
        "SELECT COUNT(*) as total",
        $sql
    );

    $stmt = $pdo->prepare($countSql);
    $stmt->execute($params);
    $total = (int)$stmt->fetch(PDO::FETCH_ASSOC)['total'];

    /* =========================
       FINAL QUERY
    ========================== */
    $sql .= " ORDER BY id DESC LIMIT :limit OFFSET :offset";

    $stmt = $pdo->prepare($sql);

    foreach ($params as $key => $val) {
        $stmt->bindValue($key, $val);
    }

    $stmt->bindValue(':limit', (int)$limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', (int)$offset, PDO::PARAM_INT);

    $stmt->execute();

    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /* =========================
       RESPONSE
    ========================== */
    response(true, "Products fetched successfully", [
        "total" => $total,
        "page"  => $page,
        "limit" => $limit,
        "products" => $products
    ]);

} catch (Exception $e) {
    response(false, "Server error", [
        "error" => $e->getMessage()
    ], 500);
}