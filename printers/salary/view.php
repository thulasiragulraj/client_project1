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

/* ===============================
   DB + AUTH
=============================== */
require_once("../../config/database.php");
require_once("../../helpers/auth.php");

/* ===============================
   RESPONSE
=============================== */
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
   METHOD CHECK
=============================== */
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    response(false,"Invalid request method",null,405);
}

/* ===============================
   ROLE CHECK
=============================== */
if ($current_user_role !== 'OWNER') {
    response(false,"Access denied. OWNER only",null,403);
}

/* ===============================
   INPUT
=============================== */
$salary_id = (int)($_GET['id'] ?? $_GET['salary_id'] ?? 0);

if ($salary_id <= 0) {
    response(false,"Valid salary id required",null,422);
}

try {

    /* ===============================
       FETCH SALARY MASTER
    =============================== */
    $stmt = $pdo->prepare("
        SELECT
            ps.*,

            u.name   AS printer_name,
            u.mobile AS printer_mobile,
            u.email  AS printer_email,

            cb.name  AS created_by_name

        FROM printer_salaries ps

        JOIN users u
            ON u.id = ps.printer_id

        LEFT JOIN users cb
            ON cb.id = ps.created_by

        WHERE ps.id = ?
        LIMIT 1
    ");
    $stmt->execute([$salary_id]);

    $salary = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$salary) {
        response(false,"Salary record not found",null,404);
    }

    /* ===============================
       FETCH PAYMENT HISTORY
    =============================== */
    $stmt = $pdo->prepare("
        SELECT
            psp.*,

            pb.name AS paid_by_name

        FROM printer_salary_payments psp

        LEFT JOIN users pb
            ON pb.id = psp.paid_by

        WHERE psp.salary_id = ?

        ORDER BY psp.id ASC
    ");
    $stmt->execute([$salary_id]);

    $payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /* ===============================
       SUMMARY
    =============================== */
    $summary = [
        "payment_count"   => count($payments),
        "final_salary"    => (float)$salary['final_salary'],
        "paid_amount"     => (float)$salary['paid_amount'],
        "balance_amount"  => (float)$salary['balance_amount'],
        "status"          => $salary['status']
    ];

    response(true,"Printer salary fetched successfully",[
        "salary"    => $salary,
        "payments"  => $payments,
        "summary"   => $summary
    ]);

} catch (Exception $e) {

    response(false,"Failed to fetch printer salary",[
        "error"=>$e->getMessage()
    ],500);
}