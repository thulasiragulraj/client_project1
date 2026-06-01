<?php
/* ===============================
   HEADERS + CORS
================================ */
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once "../config/database.php";
require_once "../helpers/auth.php";

/* ===============================
   METHOD VALIDATION
================================ */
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
   PAGINATION
================================ */
$page  = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 10;

if ($page <= 0) $page = 1;
if ($limit <= 0) $limit = 10;
if ($limit > 100) $limit = 100;

$offset = ($page - 1) * $limit;

/* ===============================
   FILTER INPUT
================================ */
$search       = $_GET['search'] ?? null;
$from_date    = $_GET['from_date'] ?? null;
$to_date      = $_GET['to_date'] ?? null;

$payment_mode = isset($_GET['payment_mode']) 
    ? strtoupper(trim($_GET['payment_mode'])) 
    : null;

$allowedModes = ['UPI','CASH','BANK','CARD'];

try {

    /* ===============================
       BUILD WHERE CLAUSE
    =============================== */
    $where  = [];
    $params = [];

    if (!empty($search)) {
        $where[] = "c.name LIKE ?";
        $params[] = "%{$search}%";
    }

    if (!empty($from_date)) {
        $where[] = "p.payment_date >= ?";
        $params[] = $from_date . " 00:00:00";
    }

    if (!empty($to_date)) {
        $where[] = "p.payment_date <= ?";
        $params[] = $to_date . " 23:59:59";
    }

    if (!empty($payment_mode) && in_array($payment_mode, $allowedModes)) {
        $where[] = "UPPER(p.payment_mode) = ?";
        $params[] = $payment_mode;
    }

    $whereSql = $where ? "WHERE " . implode(" AND ", $where) : "";

    /* ===============================
       GET PAYMENT IDS (Pagination)
    =============================== */
    $idSql = "
        SELECT p.id
        FROM payments p
        LEFT JOIN invoices i ON i.id = p.invoice_id
        LEFT JOIN quotations q ON q.id = i.quotation_id
        LEFT JOIN customers c ON c.id = q.customer_id
        $whereSql
        ORDER BY p.payment_date DESC, p.id DESC
        LIMIT ? OFFSET ?
    ";

    $idStmt = $pdo->prepare($idSql);

    $index = 1;

    foreach ($params as $value) {
        $idStmt->bindValue($index++, $value, PDO::PARAM_STR);
    }

    $idStmt->bindValue($index++, (int)$limit, PDO::PARAM_INT);
    $idStmt->bindValue($index++, (int)$offset, PDO::PARAM_INT);

    $idStmt->execute();
    $paymentIds = $idStmt->fetchAll(PDO::FETCH_COLUMN);

    if (!$paymentIds) {
        echo json_encode([
            "success" => true,
            "pagination" => [
                "page" => $page,
                "limit" => $limit,
                "total_records" => 0,
                "total_pages" => 0
            ],
            "data" => []
        ]);
        exit;
    }

    /* ===============================
       FETCH FULL PAYMENT DATA
    =============================== */
    $in = implode(',', array_fill(0, count($paymentIds), '?'));

    $dataSql = "
        SELECT 
            p.id AS payment_id,
            p.amount AS payment_amount,
            p.payment_mode,
            p.payment_date,
            i.id AS invoice_id,
            i.invoice_no,
            i.total_amount,
            i.paid_amount,
            i.balance_amount,
            i.status AS invoice_status,
            c.id AS customer_id,
            c.name AS customer_name,
            pr.id AS product_id,
            pr.product_name,
            pr.product_type
        FROM payments p
        LEFT JOIN invoices i ON i.id = p.invoice_id
        LEFT JOIN quotations q ON q.id = i.quotation_id
        LEFT JOIN quotation_items qi ON qi.quotation_id = q.id
        LEFT JOIN products pr ON pr.id = qi.product_id
        LEFT JOIN customers c ON c.id = q.customer_id
        WHERE p.id IN ($in)
        ORDER BY p.payment_date DESC, p.id DESC
    ";

    $stmt = $pdo->prepare($dataSql);
    $stmt->execute($paymentIds);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /* ===============================
       GROUP PAYMENTS
    =============================== */
    $grouped = [];

    foreach ($rows as $row) {

        $pid = $row['payment_id'];

        if (!isset($grouped[$pid])) {
            $grouped[$pid] = [
                "customer_id"   => $row['customer_id'],
                "customer_name" => $row['customer_name'],
                "payment_date"  => $row['payment_date'],
                "payments" => [
                    [
                        "payment_id"     => $pid,
                        "invoice_id"     => $row['invoice_id'],
                        "invoice_no"     => $row['invoice_no'],
                        "invoice_status" => $row['invoice_status'],
                        "total_amount"   => $row['total_amount'],
                        "paid_amount"    => $row['paid_amount'],
                        "balance_amount" => $row['balance_amount'],
                        "payment_amount" => $row['payment_amount'],
                        "payment_mode"   => $row['payment_mode'],
                        "products"       => []
                    ]
                ]
            ];
        }

        if (!empty($row['product_id'])) {
            $grouped[$pid]['payments'][0]['products'][] = [
                "product_id"   => $row['product_id'],
                "product_name" => $row['product_name'],
                "product_type" => $row['product_type']
            ];
        }
    }

    $data = array_values($grouped);

    /* ===============================
       TOTAL RECORD COUNT
    =============================== */
    $countSql = "
        SELECT COUNT(*)
        FROM payments p
        LEFT JOIN invoices i ON i.id = p.invoice_id
        LEFT JOIN quotations q ON q.id = i.quotation_id
        LEFT JOIN customers c ON c.id = q.customer_id
        $whereSql
    ";

    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $total_records = (int)$countStmt->fetchColumn();
    $total_pages = ceil($total_records / $limit);

    echo json_encode([
        "success" => true,
        "pagination" => [
            "page" => $page,
            "limit" => $limit,
            "total_records" => $total_records,
            "total_pages" => $total_pages
        ],
        "data" => $data
    ]);

} catch (PDOException $e) {

    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Failed to fetch payments",
        "error" => $e->getMessage()
    ]);
}
?>
