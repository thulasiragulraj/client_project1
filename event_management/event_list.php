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
$page             = max((int)($_GET['page'] ?? 1), 1);
$limit            = max((int)($_GET['limit'] ?? 20), 1);
$offset           = ($page - 1) * $limit;

$q                = trim($_GET['q'] ?? '');
$event_type       = strtoupper(trim($_GET['event_type'] ?? ''));
$priority         = strtoupper(trim($_GET['priority'] ?? ''));
$status           = strtoupper(trim($_GET['status'] ?? ''));
$related_module   = strtoupper(trim($_GET['related_module'] ?? ''));
$related_id       = (int)($_GET['related_id'] ?? 0);
$from_date        = trim($_GET['from_date'] ?? '');
$to_date          = trim($_GET['to_date'] ?? '');
$reminder_enabled = $_GET['reminder_enabled'] ?? '';

$sort_by          = trim($_GET['sort_by'] ?? 'start_datetime');
$sort_order       = strtoupper(trim($_GET['sort_order'] ?? 'ASC'));

/* =========================
   VALIDATIONS
========================= */
$allowed_event_types = [
    'MEETING','FOLLOW_UP','PAYMENT_REMINDER',
    'DELIVERY','MAINTENANCE','PERSONAL','OTHER'
];

$allowed_priority = [
    'LOW','MEDIUM','HIGH','URGENT'
];

$allowed_status = [
    'PENDING','COMPLETED','CANCELLED'
];

$allowed_modules = [
    'NONE','CUSTOMER','INVOICE','WORK','PAYMENT','VEHICLE'
];

$allowed_sort_by = [
    'id',
    'title',
    'start_datetime',
    'end_datetime',
    'priority',
    'status',
    'created_at'
];

if ($event_type && !in_array($event_type, $allowed_event_types)) {
    response(false, "Invalid event_type", null, 422);
}

if ($priority && !in_array($priority, $allowed_priority)) {
    response(false, "Invalid priority", null, 422);
}

if ($status && !in_array($status, $allowed_status)) {
    response(false, "Invalid status", null, 422);
}

if ($related_module && !in_array($related_module, $allowed_modules)) {
    response(false, "Invalid related_module", null, 422);
}

if ($reminder_enabled !== '' && !in_array((string)$reminder_enabled, ['0','1'], true)) {
    response(false, "reminder_enabled must be 0 or 1", null, 422);
}

if (!in_array($sort_by, $allowed_sort_by)) {
    $sort_by = 'start_datetime';
}

if (!in_array($sort_order, ['ASC','DESC'])) {
    $sort_order = 'ASC';
}

if ($from_date && !strtotime($from_date)) {
    response(false, "Invalid from_date", null, 422);
}

if ($to_date && !strtotime($to_date)) {
    response(false, "Invalid to_date", null, 422);
}

/* =========================
   FILTER BUILD
========================= */
$where = [];
$params = [];

/* SEARCH */
if ($q !== '') {
    $where[] = "(
        oe.title LIKE ?
        OR oe.description LIKE ?
        OR oe.location LIKE ?
        OR oe.related_module LIKE ?
        OR oe.id LIKE ?
        OR oe.related_id LIKE ?
    )";

    $search = "%{$q}%";

    array_push(
        $params,
        $search,
        $search,
        $search,
        $search,
        $search,
        $search
    );
}

/* FILTERS */
if ($event_type) {
    $where[] = "oe.event_type = ?";
    $params[] = $event_type;
}

if ($priority) {
    $where[] = "oe.priority = ?";
    $params[] = $priority;
}

if ($status) {
    $where[] = "oe.status = ?";
    $params[] = $status;
}

if ($related_module) {
    $where[] = "oe.related_module = ?";
    $params[] = $related_module;
}

if ($related_id > 0) {
    $where[] = "oe.related_id = ?";
    $params[] = $related_id;
}

if ($from_date) {
    $where[] = "DATE(oe.start_datetime) >= ?";
    $params[] = $from_date;
}

if ($to_date) {
    $where[] = "DATE(oe.start_datetime) <= ?";
    $params[] = $to_date;
}

if ($reminder_enabled !== '') {
    $where[] = "oe.reminder_enabled = ?";
    $params[] = (int)$reminder_enabled;
}

$where_sql = '';

if (!empty($where)) {
    $where_sql = 'WHERE ' . implode(' AND ', $where);
}

try {

    /* =========================
       COUNT
    ========================= */
    $count_sql = "
        SELECT COUNT(*)
        FROM owner_events oe
        $where_sql
    ";

    $stmt = $pdo->prepare($count_sql);
    $stmt->execute($params);

    $total = (int)$stmt->fetchColumn();

    /* =========================
       LIST QUERY
    ========================= */
    $sql = "
        SELECT
            oe.*,

            (
                SELECT COUNT(*)
                FROM owner_event_reminders oer
                WHERE oer.event_id = oe.id
            ) AS reminder_count

        FROM owner_events oe

        $where_sql

        ORDER BY oe.$sort_by $sort_order

        LIMIT $limit OFFSET $offset
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    response(true, "Event list fetched successfully", [
        "page" => $page,
        "limit" => $limit,
        "total" => $total,
        "total_pages" => ceil($total / $limit),
        "filters" => [
            "q" => $q,
            "event_type" => $event_type,
            "priority" => $priority,
            "status" => $status,
            "related_module" => $related_module,
            "related_id" => $related_id,
            "from_date" => $from_date,
            "to_date" => $to_date,
            "reminder_enabled" => $reminder_enabled
        ],
        "data" => $rows
    ]);

} catch (Exception $e) {

    response(false, "Failed to fetch events", [
        "error" => $e->getMessage()
    ], 500);
}