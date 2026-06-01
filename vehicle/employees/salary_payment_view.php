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
require_once("../../config/database.php");
require_once("../../helpers/auth.php");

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
   INPUT
========================= */
$payment_id = (int)($_GET['payment_id'] ?? 0);

if ($payment_id <= 0) {
    response(false, "Valid payment_id required", null, 422);
}

/* =========================
   FETCH PAYMENT
========================= */
$stmt = $pdo->prepare("
    SELECT 
        esp.*,
        u.name AS employee_name,
        u.mobile AS employee_mobile,
        vw.start_date,
        vw.end_date,
        vw.status AS work_status,
        wes.salary_amount,
        wes.paid_amount,
        wes.payment_status
    FROM employee_salary_payments esp
    JOIN users u ON esp.employee_id = u.id
    JOIN vehicle_works vw ON esp.work_id = vw.id
    JOIN work_employee_salaries wes ON esp.salary_id = wes.id
    WHERE esp.id = ?
");
$stmt->execute([$payment_id]);

$data = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$data) {
    response(false, "Payment not found", null, 404);
}

/* =========================
   ROLE CHECK
========================= */
if ($current_user_role === 'EMPLOYEE' && $data['employee_id'] != $current_user_id) {
    response(false, "Access denied. Not your payment", null, 403);
}

/* =========================
   STRUCTURE RESPONSE
========================= */
$response_data = [
    "payment" => [
        "id" => (int)$data['id'],
        "amount_paid" => (float)$data['amount_paid'],
        "payment_method" => $data['payment_method'],
        "payment_date" => $data['payment_date'],
        "notes" => $data['notes'],
        "created_at" => $data['created_at']
    ],
    "employee" => [
        "id" => (int)$data['employee_id'],
        "name" => $data['employee_name'],
        "mobile" => $data['employee_mobile']
    ],
    "work" => [
        "id" => (int)$data['work_id'],
        "start_date" => $data['start_date'],
        "end_date" => $data['end_date'],
        "status" => $data['work_status']
    ],
    "salary" => [
        "salary_id" => (int)$data['salary_id'],
        "total_salary" => (float)$data['salary_amount'],
        "paid_amount" => (float)$data['paid_amount'],
        "remaining" => (float)$data['salary_amount'] - (float)$data['paid_amount'],
        "payment_status" => $data['payment_status']
    ]
];

/* =========================
   RESPONSE
========================= */
response(true, "Salary payment details fetched successfully", $response_data);