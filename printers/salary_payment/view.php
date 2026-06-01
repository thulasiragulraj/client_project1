<?php
ob_start();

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

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    response(false,"Invalid request method",null,405);
}

if ($current_user_role !== 'OWNER') {
    response(false,"Access denied. OWNER only",null,403);
}

$payment_id = (int)($_GET['id'] ?? $_GET['payment_id'] ?? 0);

if ($payment_id <= 0) {
    response(false,"Valid payment id required",null,422);
}

try {

    $stmt = $pdo->prepare("
        SELECT
            psp.*,

            ps.salary_no,
            ps.salary_amount,
            ps.bonus_amount,
            ps.deduction_amount,
            ps.final_salary,
            ps.paid_amount,
            ps.balance_amount,
            ps.status AS salary_status,

            u.id AS printer_id,
            u.name AS printer_name,
            u.mobile AS printer_mobile,
            u.email AS printer_email,

            pb.name AS paid_by_name

        FROM printer_salary_payments psp

        JOIN printer_salaries ps
            ON ps.id = psp.salary_id

        JOIN users u
            ON u.id = ps.printer_id

        LEFT JOIN users pb
            ON pb.id = psp.paid_by

        WHERE psp.id = ?
        LIMIT 1
    ");

    $stmt->execute([$payment_id]);

    $payment = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$payment) {
        response(false,"Salary payment not found",null,404);
    }

    $stmt = $pdo->prepare("
        SELECT
            id,
            payment_date,
            amount,
            payment_method,
            reference_no,
            notes
        FROM printer_salary_payments
        WHERE salary_id = ?
        ORDER BY id ASC
    ");
    $stmt->execute([$payment['salary_id']]);

    $payment_history = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $summary = [
        "salary_final_amount" => (float)$payment['final_salary'],
        "salary_paid_amount"  => (float)$payment['paid_amount'],
        "salary_balance"      => (float)$payment['balance_amount'],
        "payment_count"       => count($payment_history)
    ];

    response(true,"Salary payment fetched successfully",[
        "payment"=>$payment,
        "payment_history"=>$payment_history,
        "summary"=>$summary
    ]);

} catch (Exception $e) {

    response(false,"Failed to fetch salary payment",[
        "error"=>$e->getMessage()
    ],500);
}