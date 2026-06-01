<?php
ob_start();

/* ===============================
   HEADERS + CORS
=============================== */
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

function response($success,$message,$data=null,$code=200){
    http_response_code($code);
    echo json_encode([
        "success"=>$success,
        "message"=>$message,
        "data"=>$data
    ]);
    exit;
}

/* ===============================
   METHOD / ROLE
=============================== */
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    response(false,"Invalid request method",null,405);
}

if ($current_user_role !== 'OWNER') {
    response(false,"Access denied. OWNER only",null,403);
}

/* ===============================
   INPUTS
=============================== */
$date  = trim($_GET['date'] ?? '');
$month = (int)($_GET['month'] ?? 0);
$year  = (int)($_GET['year'] ?? 0);

/* ===============================
   VALIDATION
=============================== */
if ($date && !strtotime($date)) {
    response(false,"Invalid date",null,422);
}

if ($month && ($month < 1 || $month > 12)) {
    response(false,"Invalid month",null,422);
}

if ($year && ($year < 2000 || $year > 2100)) {
    response(false,"Invalid year",null,422);
}

/* ===============================
   FILTER LOGIC
=============================== */
$whereInvoice = "1=1";
$whereExpense = "1=1";
$whereSalary  = "1=1";

$paramsInvoice = [];
$paramsExpense = [];
$paramsSalary  = [];

if ($date) {

    $whereInvoice .= " AND DATE(created_at)=?";
    $whereExpense .= " AND expense_date=?";
    $whereSalary  .= " AND DATE(created_at)=?";

    $paramsInvoice[] = $date;
    $paramsExpense[] = $date;
    $paramsSalary[]  = $date;

} elseif ($month && $year) {

    $whereInvoice .= " AND MONTH(created_at)=? AND YEAR(created_at)=?";
    $whereExpense .= " AND MONTH(expense_date)=? AND YEAR(expense_date)=?";
    $whereSalary  .= " AND MONTH(created_at)=? AND YEAR(created_at)=?";

    array_push($paramsInvoice,$month,$year);
    array_push($paramsExpense,$month,$year);
    array_push($paramsSalary,$month,$year);

} elseif ($year) {

    $whereInvoice .= " AND YEAR(created_at)=?";
    $whereExpense .= " AND YEAR(expense_date)=?";
    $whereSalary  .= " AND YEAR(created_at)=?";

    $paramsInvoice[] = $year;
    $paramsExpense[] = $year;
    $paramsSalary[]  = $year;

} else {

    $currentMonth = date('m');
    $currentYear  = date('Y');

    $whereInvoice .= " AND MONTH(created_at)=? AND YEAR(created_at)=?";
    $whereExpense .= " AND MONTH(expense_date)=? AND YEAR(expense_date)=?";
    $whereSalary  .= " AND MONTH(created_at)=? AND YEAR(created_at)=?";

    array_push($paramsInvoice,$currentMonth,$currentYear);
    array_push($paramsExpense,$currentMonth,$currentYear);
    array_push($paramsSalary,$currentMonth,$currentYear);
}

/* ===============================
   INCOME
=============================== */
$stmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total_invoices,
        COALESCE(SUM(final_total),0) AS total_income,
        COALESCE(SUM(paid_amount),0) AS total_received,
        COALESCE(SUM(balance_amount),0) AS total_pending
    FROM print_invoices
    WHERE $whereInvoice
");
$stmt->execute($paramsInvoice);
$income = $stmt->fetch(PDO::FETCH_ASSOC);

/* ===============================
   PRINT EXPENSES
=============================== */
$stmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total_expenses,
        COALESCE(SUM(total_amount),0) AS total_expense_amount
    FROM printer_expenses
    WHERE $whereExpense
");
$stmt->execute($paramsExpense);
$expenses = $stmt->fetch(PDO::FETCH_ASSOC);

/* ===============================
   SALARY EXPENSES
=============================== */
$stmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total_salary_records,
        COALESCE(SUM(final_salary),0) AS total_salary_amount,
        COALESCE(SUM(paid_amount),0) AS total_salary_paid
    FROM printer_salaries
    WHERE $whereSalary
");
$stmt->execute($paramsSalary);
$salaries = $stmt->fetch(PDO::FETCH_ASSOC);

/* ===============================
   COUNTS
=============================== */
$total_printers = (int)$pdo->query("
    SELECT COUNT(*)
    FROM users
    WHERE role='PRINTER'
    AND status='ACTIVE'
")->fetchColumn();

$total_products = (int)$pdo->query("
    SELECT COUNT(*)
    FROM print_products
    WHERE is_active=1
")->fetchColumn();

$total_quotations = (int)$pdo->query("
    SELECT COUNT(*)
    FROM print_quotations
")->fetchColumn();

/* ===============================
   PERIOD COMPARISONS
=============================== */

/* CURRENT MONTH */
$currentMonthIncome = (float)$pdo->query("
    SELECT COALESCE(SUM(final_total),0)
    FROM print_invoices
    WHERE MONTH(created_at)=MONTH(CURDATE())
    AND YEAR(created_at)=YEAR(CURDATE())
")->fetchColumn();

/* LAST 3 MONTHS */
$threeMonthIncome = (float)$pdo->query("
    SELECT COALESCE(SUM(final_total),0)
    FROM print_invoices
    WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 3 MONTH)
")->fetchColumn();

/* CURRENT YEAR */
$currentYearIncome = (float)$pdo->query("
    SELECT COALESCE(SUM(final_total),0)
    FROM print_invoices
    WHERE YEAR(created_at)=YEAR(CURDATE())
")->fetchColumn();

/* LAST YEAR */
$lastYearIncome = (float)$pdo->query("
    SELECT COALESCE(SUM(final_total),0)
    FROM print_invoices
    WHERE YEAR(created_at)=YEAR(CURDATE())-1
")->fetchColumn();

/* ===============================
   PROFIT
=============================== */
$totalIncome  = (float)$income['total_income'];
$totalExpense = (float)$expenses['total_expense_amount'];
$totalSalary  = (float)$salaries['total_salary_amount'];

$netProfit = $totalIncome - ($totalExpense + $totalSalary);

/* ===============================
   RESPONSE
=============================== */
response(true,"Dashboard fetched successfully",[
    "filters"=>[
        "date"=>$date ?: null,
        "month"=>$month ?: null,
        "year"=>$year ?: null
    ],

    "income_summary"=>[
        "total_invoices"  => (int)$income['total_invoices'],
        "total_income"    => $totalIncome,
        "total_received"  => (float)$income['total_received'],
        "total_pending"   => (float)$income['total_pending']
    ],

    "expense_summary"=>[
        "total_expenses"      => (int)$expenses['total_expenses'],
        "total_expense_amount"=> $totalExpense
    ],

    "salary_summary"=>[
        "total_salary_records"=> (int)$salaries['total_salary_records'],
        "total_salary_amount" => $totalSalary,
        "total_salary_paid"   => (float)$salaries['total_salary_paid']
    ],

    "counts"=>[
        "total_printers"   => $total_printers,
        "total_products"   => $total_products,
        "total_quotations" => $total_quotations
    ],

    "period_comparison"=>[
        "current_month_income" => $currentMonthIncome,
        "last_3_month_income"  => $threeMonthIncome,
        "current_year_income"  => $currentYearIncome,
        "last_year_income"     => $lastYearIncome
    ],

    "profit_summary"=>[
        "net_profit" => $netProfit
    ]
]);