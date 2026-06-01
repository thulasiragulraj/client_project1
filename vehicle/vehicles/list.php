<?php
ob_start();

/* HEADERS */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once("../../config/database.php");
require_once("../../helpers/auth.php");

function response($success, $message, $data = null, $code = 200) {
    http_response_code($code);
    echo json_encode(compact("success","message","data"));
    exit;
}

/* METHOD */
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    response(false, "Invalid request method", null, 405);
}

/* ROLE */
if ($current_user_role !== 'OWNER') {
    response(false, "Access denied. OWNER only", null, 403);
}

/* INPUT */
$q        = trim($_GET['q'] ?? '');
$status   = strtoupper(trim($_GET['status'] ?? ''));
$page     = max(1, (int)($_GET['page'] ?? 1));
$limit    = min(100, max(1, (int)($_GET['limit'] ?? 10)));
$offset   = ($page - 1) * $limit;

$where = [];
$params = [];

/* SEARCH */
if ($q !== '') {
    $where[] = "(vehicle_number LIKE ? OR vehicle_name LIKE ?)";
    $params[] = "%$q%";
    $params[] = "%$q%";
}

/* STATUS FILTER */
if ($status !== '') {
    if (!in_array($status, ['ACTIVE','INACTIVE'])) {
        response(false, "Invalid status filter", null, 422);
    }
    $where[] = "status = ?";
    $params[] = $status;
}

$where_sql = $where ? "WHERE " . implode(" AND ", $where) : "";

try {

    /* COUNT */
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM vehicles $where_sql");
    $stmt->execute($params);
    $total = $stmt->fetchColumn();

    /* DATA */
    $stmt = $pdo->prepare("
        SELECT id, vehicle_number, vehicle_name, status, created_at
        FROM vehicles
        $where_sql
        ORDER BY id DESC
        LIMIT $limit OFFSET $offset
    ");
    $stmt->execute($params);

    $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

    response(true, "Vehicles fetched", [
           "pagination" => [
            "total" => (int)$total,
            "page" => $page,
            "limit" => $limit,
            "total_pages" => ceil($total / $limit)
        ],
        "items" => $data
     
    ]);

} catch (Exception $e) {
    response(false, "Server error", ["error"=>$e->getMessage()], 500);
}