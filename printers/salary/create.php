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
   METHOD CHECK
=============================== */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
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
$input = json_decode(file_get_contents("php://input"), true);

$printer_id        = (int)($input['printer_id'] ?? 0);
$salary_amount     = (float)($input['salary_amount'] ?? 0);
$bonus_amount      = (float)($input['bonus_amount'] ?? 0);
$deduction_amount  = (float)($input['deduction_amount'] ?? 0);
$notes             = trim($input['notes'] ?? '');

/* ===============================
   VALIDATIONS
=============================== */
if ($printer_id <= 0) {
    response(false,"Valid printer_id required",null,422);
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

/* ===============================
   VALIDATE PRINTER USER
=============================== */
$stmt = $pdo->prepare("
    SELECT id,name,role,status
    FROM users
    WHERE id = ?
    LIMIT 1
");
$stmt->execute([$printer_id]);

$printer = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$printer) {
    response(false,"Printer not found",null,404);
}

if ($printer['role'] !== 'PRINTER') {
    response(false,"Selected user is not a printer",null,422);
}

if ($printer['status'] !== 'ACTIVE') {
    response(false,"Printer is inactive",null,422);
}

/* ===============================
   CALCULATIONS
=============================== */
$final_salary = round(
    $salary_amount + $bonus_amount - $deduction_amount,
    2
);

if ($final_salary <= 0) {
    response(false,"Final salary must be greater than 0",null,422);
}

$paid_amount    = 0;
$balance_amount = $final_salary;
$status         = 'UNPAID';

/* ===============================
   GENERATE SALARY NO
=============================== */
$yearPrefix = date('Y');

$stmt = $pdo->prepare("
    SELECT salary_no
    FROM printer_salaries
    WHERE salary_no LIKE ?
    ORDER BY id DESC
    LIMIT 1
");

$likePattern = "SAL{$yearPrefix}%";
$stmt->execute([$likePattern]);

$lastSalaryNo = $stmt->fetchColumn();

if ($lastSalaryNo) {
    $lastNumber = (int)substr($lastSalaryNo, -3);
    $nextNumber = $lastNumber + 1;
} else {
    $nextNumber = 1;
}

$salary_no = 'SAL' . $yearPrefix . str_pad($nextNumber, 3, '0', STR_PAD_LEFT);

try {

    $stmt = $pdo->prepare("
        INSERT INTO printer_salaries (
            salary_no,
            printer_id,
            salary_amount,
            bonus_amount,
            deduction_amount,
            final_salary,
            paid_amount,
            balance_amount,
            status,
            notes,
            created_by
        ) VALUES (?,?,?,?,?,?,?,?,?,?,?)
    ");

    $stmt->execute([
        $salary_no,
        $printer_id,
        $salary_amount,
        $bonus_amount,
        $deduction_amount,
        $final_salary,
        $paid_amount,
        $balance_amount,
        $status,
        $notes ?: null,
        $current_user_id
    ]);

    $salary_id = $pdo->lastInsertId();

    response(true,"Printer salary created successfully",[
        "salary_id"       => $salary_id,
        "salary_no"       => $salary_no,
        "printer_id"      => $printer_id,
        "printer_name"    => $printer['name'],
        "salary_amount"   => $salary_amount,
        "bonus_amount"    => $bonus_amount,
        "deduction_amount"=> $deduction_amount,
        "final_salary"    => $final_salary,
        "paid_amount"     => $paid_amount,
        "balance_amount"  => $balance_amount,
        "status"          => $status
    ]);

} catch (Exception $e) {

    response(false,"Failed to create printer salary",[
        "error"=>$e->getMessage()
    ],500);
}