<?php
ob_start();

/* ===============================
   HEADERS + CORS
=============================== */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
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
   METHOD / ROLE
=============================== */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    response(false,"Invalid request method",null,405);
}

if ($current_user_role !== 'OWNER') {
    response(false,"Access denied. OWNER only",null,403);
}

/* ===============================
   INPUT
=============================== */
$input = json_decode(file_get_contents("php://input"), true);

$salary_id         = (int)($input['salary_id'] ?? 0);
$salary_amount     = (float)($input['salary_amount'] ?? 0);
$bonus_amount      = (float)($input['bonus_amount'] ?? 0);
$deduction_amount  = (float)($input['deduction_amount'] ?? 0);
$notes             = trim($input['notes'] ?? '');

/* ===============================
   VALIDATIONS
=============================== */
if ($salary_id <= 0) {
    response(false,"Valid salary_id required",null,422);
}

if ($salary_amount <= 0) {
    response(false,"salary_amount must be greater than 0",null,422);
}

if ($bonus_amount < 0) {
    response(false,"bonus_amount cannot be negative",null,422);
}

if ($deduction_amount < 0) {
    response(false,"deduction_amount cannot be negative",null,422);
}

try {

    /* ===============================
       FETCH EXISTING SALARY
    =============================== */
    $stmt = $pdo->prepare("
        SELECT *
        FROM printer_salaries
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$salary_id]);

    $salary = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$salary) {
        response(false,"Salary record not found",null,404);
    }

    $existing_paid_amount = (float)$salary['paid_amount'];

    /* ===============================
       RECALCULATE
    =============================== */
    $new_final_salary = round(
        $salary_amount + $bonus_amount - $deduction_amount,
        2
    );

    if ($new_final_salary <= 0) {
        response(false,"Final salary must be greater than 0",null,422);
    }

    if ($new_final_salary < $existing_paid_amount) {
        response(false,
            "Final salary cannot be less than already paid amount ({$existing_paid_amount})",
            null,
            422
        );
    }

    $new_balance = round($new_final_salary - $existing_paid_amount, 2);

    if ($new_balance <= 0) {
        $new_balance = 0;
        $new_status = 'PAID';
    } elseif ($existing_paid_amount > 0) {
        $new_status = 'PARTIAL';
    } else {
        $new_status = 'UNPAID';
    }

    /* ===============================
       UPDATE SALARY
    =============================== */
    $stmt = $pdo->prepare("
        UPDATE printer_salaries
        SET
            salary_amount = ?,
            bonus_amount = ?,
            deduction_amount = ?,
            final_salary = ?,
            balance_amount = ?,
            status = ?,
            notes = ?
        WHERE id = ?
    ");

    $stmt->execute([
        $salary_amount,
        $bonus_amount,
        $deduction_amount,
        $new_final_salary,
        $new_balance,
        $new_status,
        $notes ?: null,
        $salary_id
    ]);

    response(true,"Printer salary updated successfully",[
        "salary_id"        => $salary_id,
        "salary_amount"    => $salary_amount,
        "bonus_amount"     => $bonus_amount,
        "deduction_amount" => $deduction_amount,
        "paid_amount"      => $existing_paid_amount,
        "final_salary"     => $new_final_salary,
        "balance_amount"   => $new_balance,
        "status"           => $new_status
    ]);

} catch (Exception $e) {

    response(false,"Failed to update printer salary",[
        "error"=>$e->getMessage()
    ],500);
}