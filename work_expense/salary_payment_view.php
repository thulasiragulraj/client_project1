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
require_once("../config/database.php");
require_once("../helpers/auth.php");

/* =========================
   RESPONSE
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
   METHOD / ROLE CHECK
========================= */
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    response(false, "Invalid request method", null, 405);
}

if ($current_user_role !== 'OWNER') {
    response(false, "Access denied. OWNER only", null, 403);
}

/* =========================
   INPUT
========================= */
$id = (int)($_GET['id'] ?? 0);

if ($id <= 0) {
    response(false, "Valid payment id required", null, 422);
}

try {

    /* =========================
       FETCH PAYMENT DETAIL
    ========================= */
    $stmt = $pdo->prepare("
        SELECT
            wep.*,

            w.work_name,
            w.status AS work_status,

            su.name  AS staff_name,
            su.email AS staff_email,

            ru.name  AS received_by_name,

            we.salary_amount,
            we.extra_expense,
            we.total_expense,
            we.paid_amount   AS master_paid_amount,
            we.balance_amount,
            we.payment_status

        FROM work_expense_payments wep

        LEFT JOIN works w
            ON w.id = wep.work_id

        LEFT JOIN users su
            ON su.id = wep.staff_id

        LEFT JOIN users ru
            ON ru.id = wep.received_by

        LEFT JOIN work_expenses we
            ON we.id = wep.work_expense_id

        WHERE wep.id = ?
        LIMIT 1
    ");

    $stmt->execute([$id]);

    $payment = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$payment) {
        response(false, "Payment not found", null, 404);
    }

    /* =========================
       FETCH PAYMENT HISTORY
    ========================= */
    $stmt = $pdo->prepare("
        SELECT
            id,
            amount_paid,
            payment_method,
            reference_no,
            payment_date,
            created_at
        FROM work_expense_payments
        WHERE work_expense_id = ?
        ORDER BY id ASC
    ");

    $stmt->execute([$payment['work_expense_id']]);

    $history = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /* =========================
       RESPONSE
    ========================= */
    response(true, "Salary payment fetched successfully", [
        "payment" => $payment,
        "payment_history" => $history,
        "summary" => [
            "salary_amount"   => $payment['salary_amount'],
            "extra_expense"   => $payment['extra_expense'],
            "total_expense"   => $payment['total_expense'],
            "paid_amount"     => $payment['master_paid_amount'],
            "balance_amount"  => $payment['balance_amount'],
            "payment_status"  => $payment['payment_status']
        ]
    ]);

} catch (Exception $e) {

    response(false, "Failed to fetch salary payment", [
        "error" => $e->getMessage()
    ], 500);
}