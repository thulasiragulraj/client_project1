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
require_once("../config/database.php");

/* =========================
   AUTH
========================= */
require_once("../helpers/auth.php");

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
   INPUT (SEARCH)
========================= */
$q = trim($_GET['q'] ?? '');

/* =========================
   PAGINATION (OPTIONAL BUT GOOD)
========================= */
$page  = max(1, intval($_GET['page'] ?? 1));
$limit = max(1, intval($_GET['limit'] ?? 10));
$offset = ($page - 1) * $limit;

try {

    /* =========================
       BASE QUERY
    ========================== */
    $sql = "
        SELECT id, name, username, email, mobile, role, status, created_at
        FROM users
        WHERE role = 'PRINTER'
    ";

    $params = [];

    /* =========================
       SEARCH (GLOBAL q)
    ========================== */
    if ($q !== '') {
        $sql .= " AND (
            name LIKE :q OR
            username LIKE :q OR
            email LIKE :q OR
            mobile LIKE :q OR
            status LIKE :q
        )";
        $params[':q'] = "%$q%";
    }

    /* =========================
       COUNT QUERY
    ========================== */
    $countSql = str_replace(
        "SELECT id, name, username, email, mobile, role, status, created_at",
        "SELECT COUNT(*) as total",
        $sql
    );

    $stmt = $pdo->prepare($countSql);
    $stmt->execute($params);
    $total = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

    /* =========================
       FINAL QUERY WITH PAGINATION
    ========================== */
    $sql .= " ORDER BY id DESC LIMIT :limit OFFSET :offset";

    $stmt = $pdo->prepare($sql);

    // Bind search param
    foreach ($params as $key => $val) {
        $stmt->bindValue($key, $val);
    }

    $stmt->bindValue(':limit', (int)$limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', (int)$offset, PDO::PARAM_INT);

    $stmt->execute();

    $printers = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /* =========================
       RESPONSE
    ========================== */
    response(true, "Printer list fetched successfully", [
        "total" => (int)$total,
        "page"  => $page,
        "limit" => $limit,
        "printers" => $printers
    ]);

} catch (Exception $e) {
    response(false, "Server error", [
        "error" => $e->getMessage()
    ], 500);
}