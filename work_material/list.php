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
require_once("../config/database.php");
require_once("../helpers/auth.php");

/* =========================
   RESPONSE
========================= */
function response($success, $message, $data = null, $code = 200) {
    http_response_code($code);
    echo json_encode(compact("success","message","data"));
    exit;
}

/* =========================
   METHOD CHECK
========================= */
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    response(false, "Invalid request method", null, 405);
}

/* =========================
   INPUT
========================= */
$page  = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 10;

$work_id       = $_GET['work_id'] ?? null;
$unit_id       = $_GET['unit_id'] ?? null;
$movement_type = isset($_GET['movement_type']) ? strtoupper($_GET['movement_type']) : null;

$q = $_GET['q'] ?? null;

$from_date = $_GET['from_date'] ?? null;
$to_date   = $_GET['to_date'] ?? null;

/* =========================
   PAGINATION
========================= */
$page = max($page, 1);
$limit = min(max($limit, 1), 100);
$offset = ($page - 1) * $limit;

/* =========================
   VALIDATION
========================= */
if ($work_id && !is_numeric($work_id)) {
    response(false, "Invalid work_id", null, 422);
}

if ($unit_id && !is_numeric($unit_id)) {
    response(false, "Invalid unit_id", null, 422);
}

if ($movement_type) {
    $allowed = ['ISSUED','RETURNED'];
    if (!in_array($movement_type, $allowed)) {
        response(false, "Invalid movement_type", null, 422);
    }
}

if ($from_date && !strtotime($from_date)) {
    response(false, "Invalid from_date", null, 422);
}

if ($to_date && !strtotime($to_date)) {
    response(false, "Invalid to_date", null, 422);
}

/* =========================
   BUILD WHERE
========================= */
$where  = [];
$params = [];

/* ROLE FILTER */
if ($current_user_role === 'STAFF') {
    $where[]  = "w.assigned_staff_id = ?";
    $params[] = $current_user_id;
}

/* FILTERS */
if ($work_id) {
    $where[]  = "wmi.work_id = ?";
    $params[] = $work_id;
}

if ($unit_id) {
    $where[]  = "wmi.unit_id = ?";
    $params[] = $unit_id;
}

if ($movement_type) {
    $where[]  = "wmi.movement_type = ?";
    $params[] = $movement_type;
}

/* SEARCH */
if ($q) {
    $where[] = "(u.name LIKE ? OR w.work_name LIKE ?)";
    $params[] = "%$q%";
    $params[] = "%$q%";
}

/* DATE FILTER */
if ($from_date) {
    $where[]  = "wmi.created_at >= ?";
    $params[] = $from_date . " 00:00:00";
}

if ($to_date) {
    $where[]  = "wmi.created_at <= ?";
    $params[] = $to_date . " 23:59:59";
}

$whereSql = $where ? "WHERE " . implode(" AND ", $where) : "";

/* =========================
   COUNT
========================= */
$countSql = "
    SELECT COUNT(*)
    FROM work_material_items wmi
    JOIN works w ON w.id = wmi.work_id
    JOIN units u ON u.id = wmi.unit_id
    $whereSql
";

$stmt = $pdo->prepare($countSql);
$stmt->execute($params);
$total = $stmt->fetchColumn();

/* =========================
   DATA
========================= */
$sql = "
    SELECT 
        wmi.id,
        wmi.work_id,
        w.work_name,

        wmi.unit_id,
        u.name AS unit_name,

        wmi.movement_type,
        wmi.created_at,

        w.assigned_staff_id

    FROM work_material_items wmi
    JOIN works w ON w.id = wmi.work_id
    JOIN units u ON u.id = wmi.unit_id

    $whereSql

    ORDER BY wmi.id DESC
    LIMIT $limit OFFSET $offset
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$data = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   RESPONSE
========================= */
response(true, "Work materials fetched", [
    "pagination" => [
        "page" => $page,
        "limit" => $limit,
        "total_records" => (int)$total,
        "total_pages" => ceil($total / $limit)
    ],
    "filters_applied" => [
        "work_id" => $work_id,
        "unit_id" => $unit_id,
        "movement_type" => $movement_type,
        "q" => $q,
        "from_date" => $from_date,
        "to_date" => $to_date
    ],
    "data" => $data
]);