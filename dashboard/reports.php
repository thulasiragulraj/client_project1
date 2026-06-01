<?php
header("Content-Type: application/json");

require_once "../config/database.php";
require_once "../helpers/auth.php";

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

/* ===============================
   AUTH (SAFE)
=============================== */
if (function_exists('get_auth_user')) {
    get_auth_user(); // optional auth guard
}

/* ===============================
   INPUT
=============================== */
$type        = $_GET['type'] ?? null;
$from_date  = $_GET['from_date'] ?? null;
$to_date    = $_GET['to_date'] ?? null;
$status     = $_GET['status'] ?? null;
$customerId = $_GET['customer_id'] ?? null;

if (!$type) {
    echo json_encode([
        "success" => false,
        "message" => "Report type required"
    ]);
    exit;
}

/* ===============================
   DATE FILTER BUILDER
=============================== */
function dateFilter($column, &$params, $from, $to) {
    $sql = "";
    if ($from && $to) {
        $sql .= " AND DATE($column) BETWEEN ? AND ?";
        $params[] = $from;
        $params[] = $to;
    }
    return $sql;
}

try {

    /* =====================================================
       QUOTATION REPORT
    ===================================================== */
    if ($type === 'quotation') {

        $sql = "
            SELECT 
                q.quotation_no,
                c.name AS customer,
                q.sub_total,
                q.gst_amount,
                q.grand_total,
                q.status,
                q.created_at
            FROM quotations q
            JOIN customers c ON c.id = q.customer_id
            WHERE 1=1
        ";

        $params = [];

        if ($status) {
            $sql .= " AND q.status = ?";
            $params[] = $status;
        }

        if ($customerId) {
            $sql .= " AND q.customer_id = ?";
            $params[] = $customerId;
        }

        $sql .= dateFilter('q.created_at', $params, $from_date, $to_date);

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $data = $stmt->fetchAll();

        echo json_encode([
            "success" => true,
            "type" => "quotation",
            "filters" => compact('from_date','to_date','status','customerId'),
            "count" => count($data),
            "data" => $data
        ]);
        exit;
    }

    /* =====================================================
       INVOICE REPORT
    ===================================================== */
    if ($type === 'invoice') {

        $sql = "
            SELECT 
                i.invoice_no,
                c.name AS customer,
                i.total_amount,
                i.paid_amount,
                i.balance_amount,
                i.status,
                i.created_at
            FROM invoices i
            JOIN quotations q ON q.id = i.quotation_id
            JOIN customers c ON c.id = q.customer_id
            WHERE 1=1
        ";

        $params = [];

        if ($status) {
            $sql .= " AND i.status = ?";
            $params[] = $status;
        }

        if ($customerId) {
            $sql .= " AND q.customer_id = ?";
            $params[] = $customerId;
        }

        $sql .= dateFilter('i.created_at', $params, $from_date, $to_date);

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $data = $stmt->fetchAll();

        echo json_encode([
            "success" => true,
            "type" => "invoice",
            "filters" => compact('from_date','to_date','status','customerId'),
            "count" => count($data),
            "data" => $data
        ]);
        exit;
    }

    /* =====================================================
       PAYMENT REPORT
    ===================================================== */
    if ($type === 'payment') {

        $sql = "
            SELECT 
                p.payment_date,
                p.payment_mode,
                p.amount,
                i.invoice_no,
                c.name AS customer
            FROM payments p
            JOIN invoices i ON i.id = p.invoice_id
            JOIN quotations q ON q.id = i.quotation_id
            JOIN customers c ON c.id = q.customer_id
            WHERE 1=1
        ";

        $params = [];

        if ($customerId) {
            $sql .= " AND q.customer_id = ?";
            $params[] = $customerId;
        }

        $sql .= dateFilter('p.payment_date', $params, $from_date, $to_date);

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $data = $stmt->fetchAll();

        echo json_encode([
            "success" => true,
            "type" => "payment",
            "filters" => compact('from_date','to_date','customerId'),
            "count" => count($data),
            "data" => $data
        ]);
        exit;
    }

    /* =====================================================
       BOOKING REPORT
    ===================================================== */
    if ($type === 'booking') {

        $sql = "
            SELECT 
                p.product_name,
                b.from_date,
                b.to_date,
                b.status,
                i.invoice_no
            FROM product_bookings b
            JOIN products p ON p.id = b.product_id
            LEFT JOIN invoices i ON i.id = b.invoice_id
            WHERE 1=1
        ";

        $params = [];

        if ($status) {
            $sql .= " AND b.status = ?";
            $params[] = $status;
        }

        $sql .= dateFilter('b.from_date', $params, $from_date, $to_date);

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $data = $stmt->fetchAll();

        echo json_encode([
            "success" => true,
            "type" => "booking",
            "filters" => compact('from_date','to_date','status'),
            "count" => count($data),
            "data" => $data
        ]);
        exit;
    }

    /* =====================================================
       REVENUE REPORT (GRAPH READY)
    ===================================================== */
    if ($type === 'revenue') {

        $sql = "
            SELECT 
                DATE(payment_date) AS day,
                SUM(amount) AS revenue
            FROM payments
            WHERE 1=1
        ";

        $params = [];
        $sql .= dateFilter('payment_date', $params, $from_date, $to_date);
        $sql .= " GROUP BY DATE(payment_date) ORDER BY day ASC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $data = $stmt->fetchAll();

        echo json_encode([
            "success" => true,
            "type" => "revenue",
            "filters" => compact('from_date','to_date'),
            "count" => count($data),
            "data" => $data
        ]);
        exit;
    }

    echo json_encode([
        "success" => false,
        "message" => "Invalid report type"
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Report generation failed",
        "error" => $e->getMessage()
    ]);
}
