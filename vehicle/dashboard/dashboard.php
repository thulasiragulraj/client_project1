<?php
ob_start();

/* =========================
   HEADERS
========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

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
   RESPONSE FUNCTION
========================= */
function response($success, $message, $data = null, $code = 200){
    http_response_code($code);
    echo json_encode([
        "success" => $success,
        "message" => $message,
        "data"    => $data
    ]);
    exit;
}

/* =========================
   METHOD / ACCESS
========================= */
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    response(false, "Invalid request method", null, 405);
}

if ($current_user_role !== 'OWNER') {
    response(false, "Access denied. OWNER only", null, 403);
}

/* =========================
   FILTERS
========================= */
$date  = trim($_GET['date'] ?? '');
$month = isset($_GET['month']) ? (int)$_GET['month'] : 0;
$year  = isset($_GET['year']) ? (int)$_GET['year'] : 0;

if ($date && !strtotime($date)) {
    response(false, "Invalid date format", null, 422);
}

if ($month && ($month < 1 || $month > 12)) {
    response(false, "Invalid month", null, 422);
}

if ($year && ($year < 2000 || $year > 2100)) {
    response(false, "Invalid year", null, 422);
}

/* =========================
   WHERE CLAUSE BUILDER
========================= */
$where = "1=1";
$params = [];

if ($date) {
    $where .= " AND DATE(created_at)=?";
    $params[] = $date;

} elseif ($month && $year) {
    $where .= " AND MONTH(created_at)=? AND YEAR(created_at)=?";
    $params[] = $month;
    $params[] = $year;

} elseif ($year) {
    $where .= " AND YEAR(created_at)=?";
    $params[] = $year;
}

/* =========================
   VEHICLE INCOME
========================= */
$stmt = $pdo->prepare("
    SELECT
        COUNT(*) as total_invoices,
        COALESCE(SUM(final_total),0) as total_income,
        COALESCE(SUM(paid_amount),0) as total_received,
        COALESCE(SUM(balance_amount),0) as total_pending
    FROM vehicle_invoices
    WHERE $where
");
$stmt->execute($params);
$income = $stmt->fetch(PDO::FETCH_ASSOC);

/* =========================
   DRIVER EXPENSES
========================= */
$stmt = $pdo->prepare("
    SELECT COALESCE(SUM(amount),0)
    FROM driver_work_expenses
    WHERE $where
");
$stmt->execute($params);
$driverExpense = (float)$stmt->fetchColumn();

/* =========================
   DRIVER SALARY PAID
========================= */
$stmt = $pdo->prepare("
    SELECT COALESCE(SUM(amount_paid),0)
    FROM driver_salary_payments
    WHERE $where
");
$stmt->execute($params);
$driverSalary = (float)$stmt->fetchColumn();

/* =========================
   EMPLOYEE SALARY
========================= */
$stmt = $pdo->prepare("
    SELECT COALESCE(SUM(salary_amount),0)
    FROM work_employee_salaries
    WHERE $where
");
$stmt->execute($params);
$employeeSalary = (float)$stmt->fetchColumn();

/* =========================
   FABRICATION CHARGES
========================= */
$stmt = $pdo->prepare("
    SELECT COALESCE(SUM(amount),0)
    FROM work_fabrication_charges
    WHERE $where
");
$stmt->execute($params);
$fabrication = (float)$stmt->fetchColumn();

/* =========================
   COUNTS
========================= */
$totalVehicles = (int)$pdo->query("
    SELECT COUNT(*) FROM vehicles WHERE status='ACTIVE'
")->fetchColumn();

$totalDrivers = (int)$pdo->query("
    SELECT COUNT(*) FROM users
    WHERE role='DRIVER' AND status='ACTIVE'
")->fetchColumn();

$totalEmployees = (int)$pdo->query("
    SELECT COUNT(*) FROM users
    WHERE role='EMPLOYEE' AND status='ACTIVE'
")->fetchColumn();

$totalWorks = (int)$pdo->query("
    SELECT COUNT(*) FROM vehicle_works
")->fetchColumn();

/* =========================
   PERIOD COMPARISON
========================= */
$currentMonthIncome = (float)$pdo->query("
    SELECT COALESCE(SUM(final_total),0)
    FROM vehicle_invoices
    WHERE MONTH(created_at)=MONTH(CURDATE())
    AND YEAR(created_at)=YEAR(CURDATE())
")->fetchColumn();

$last3MonthIncome = (float)$pdo->query("
    SELECT COALESCE(SUM(final_total),0)
    FROM vehicle_invoices
    WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 3 MONTH)
")->fetchColumn();

$currentYearIncome = (float)$pdo->query("
    SELECT COALESCE(SUM(final_total),0)
    FROM vehicle_invoices
    WHERE YEAR(created_at)=YEAR(CURDATE())
")->fetchColumn();

$lastYearIncome = (float)$pdo->query("
    SELECT COALESCE(SUM(final_total),0)
    FROM vehicle_invoices
    WHERE YEAR(created_at)=YEAR(CURDATE())-1
")->fetchColumn();

/* =========================
   PROFIT
========================= */
$totalExpense =
    $driverExpense +
    $driverSalary +
    $employeeSalary +
    $fabrication;

$netProfit = (float)$income['total_income'] - $totalExpense;

/* =========================
   RESPONSE
========================= */
response(true, "Vehicle dashboard fetched successfully", [

    "filters" => [
        "date"  => $date ?: null,
        "month" => $month ?: null,
        "year"  => $year ?: null
    ],

    "income_summary" => [
        "total_invoices" => (int)$income['total_invoices'],
        "total_income"   => (float)$income['total_income'],
        "total_received" => (float)$income['total_received'],
        "total_pending"  => (float)$income['total_pending']
    ],

    "expense_summary" => [
        "driver_expense"   => $driverExpense,
        "driver_salary"    => $driverSalary,
        "employee_salary"  => $employeeSalary,
        "fabrication"      => $fabrication,
        "total_expense"    => $totalExpense
    ],

    "counts" => [
        "total_vehicles"  => $totalVehicles,
        "total_drivers"   => $totalDrivers,
        "total_employees" => $totalEmployees,
        "total_works"     => $totalWorks
    ],

    "period_comparison" => [
        "current_month_income" => $currentMonthIncome,
        "last_3_month_income"  => $last3MonthIncome,
        "current_year_income"  => $currentYearIncome,
        "last_year_income"     => $lastYearIncome
    ],

    "profit_summary" => [
        "net_profit" => $netProfit
    ]

]);