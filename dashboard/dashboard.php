<?php
/* ===============================
   HEADERS + CORS
================================ */
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

/* ===============================
   PREFLIGHT
================================ */
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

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
/*
 auth.php must already validate token/session.
 No direct get_auth_user() call here.
*/

/* ===============================
   INPUT FILTER
=============================== */
$filter = $_GET['revenue_filter'] ?? 'this_month';

$filterMap = [
    'today'         => "DATE(p.payment_date) = CURDATE()",
    'last_3_days'   => "p.payment_date >= DATE_SUB(CURDATE(), INTERVAL 2 DAY)",
    'this_month'    => "MONTH(p.payment_date)=MONTH(CURDATE()) AND YEAR(p.payment_date)=YEAR(CURDATE())",
    'last_month'    => "MONTH(p.payment_date)=MONTH(DATE_SUB(CURDATE(), INTERVAL 1 MONTH))
                         AND YEAR(p.payment_date)=YEAR(DATE_SUB(CURDATE(), INTERVAL 1 MONTH))",
    'last_3_months' => "p.payment_date >= DATE_SUB(CURDATE(), INTERVAL 3 MONTH)",
    'this_year'     => "YEAR(p.payment_date)=YEAR(CURDATE())",
    'total'         => "1=1"
];

$whereRevenue = $filterMap[$filter] ?? $filterMap['this_month'];

try {

    /* ===============================
       SUMMARY COUNTS
    =============================== */

    $todayQuotations = (int)$pdo->query("
        SELECT COUNT(*) FROM quotations
        WHERE DATE(created_at)=CURDATE()
    ")->fetchColumn();

    $totalQuotations = (int)$pdo->query("
        SELECT COUNT(*) FROM quotations
    ")->fetchColumn();

    $activeBookings = (int)$pdo->query("
        SELECT COUNT(*) FROM product_bookings
        WHERE status='BOOKED'
    ")->fetchColumn();

    $totalBookings = (int)$pdo->query("
        SELECT COUNT(*) FROM product_bookings
    ")->fetchColumn();

    $pendingAmount = (float)$pdo->query("
        SELECT IFNULL(SUM(balance_amount),0)
        FROM invoices
        WHERE balance_amount > 0
    ")->fetchColumn();

    $totalRevenue = (float)$pdo->query("
        SELECT IFNULL(SUM(amount),0)
        FROM payments
    ")->fetchColumn();

    $todayRevenue = (float)$pdo->query("
        SELECT IFNULL(SUM(amount),0)
        FROM payments
        WHERE DATE(payment_date)=CURDATE()
    ")->fetchColumn();

    $thisMonthRevenue = (float)$pdo->query("
        SELECT IFNULL(SUM(amount),0)
        FROM payments
        WHERE MONTH(payment_date)=MONTH(CURDATE())
        AND YEAR(payment_date)=YEAR(CURDATE())
    ")->fetchColumn();

    /* ===============================
       FILTERED REVENUE
    =============================== */
    $filteredRevenue = (float)$pdo->query("
        SELECT IFNULL(SUM(p.amount),0)
        FROM payments p
        WHERE $whereRevenue
    ")->fetchColumn();

    /* ===============================
       DAILY REVENUE (LINE GRAPH)
    =============================== */
    $dailyStmt = $pdo->query("
        SELECT DATE(payment_date) day, SUM(amount) total
        FROM payments
        WHERE payment_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
        GROUP BY DATE(payment_date)
        ORDER BY day ASC
    ");

    $dailyRevenue = [];
    while ($r = $dailyStmt->fetch()) {
        $dailyRevenue[] = [
            "date"   => $r['day'],
            "amount" => (float)$r['total']
        ];
    }

    /* ===============================
       PAYMENT MODE PIE
    =============================== */
    $modeStmt = $pdo->query("
        SELECT payment_mode, SUM(amount) total
        FROM payments
        GROUP BY payment_mode
    ");

    $paymentModes = [];
    while ($r = $modeStmt->fetch()) {
        $paymentModes[] = [
            "mode"   => $r['payment_mode'],
            "amount" => (float)$r['total']
        ];
    }

    /* ===============================
       INVOICE STATUS PIE
    =============================== */
    $statusStmt = $pdo->query("
        SELECT status, COUNT(*) cnt
        FROM invoices
        GROUP BY status
    ");

    $invoiceStatus = [];
    while ($r = $statusStmt->fetch()) {
        $invoiceStatus[] = [
            "status" => $r['status'],
            "count"  => (int)$r['cnt']
        ];
    }

    /* ===============================
       FINAL RESPONSE
    =============================== */
    echo json_encode([
        "success" => true,

        "summary" => [
            "today_quotations" => $todayQuotations,
            "total_quotations" => $totalQuotations,
            "active_bookings"  => $activeBookings,
            "total_bookings"   => $totalBookings,
            "pending_amount"   => $pendingAmount,
            "today_revenue"    => $todayRevenue,
            "this_month_revenue"=> $thisMonthRevenue,
            "total_revenue"    => $totalRevenue
        ],

        "revenue" => [
            "filter" => $filter,
            "amount" => $filteredRevenue
        ],

        "charts" => [
            "daily_revenue"  => $dailyRevenue,   // line
            "payment_modes"  => $paymentModes,   // pie
            "invoice_status" => $invoiceStatus   // pie
        ]
    ]);

} catch (Exception $e) {

    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Dashboard data fetch failed",
        "error"   => $e->getMessage()
    ]);
}
