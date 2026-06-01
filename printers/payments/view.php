<?php
ob_start();

/* ===============================
   HEADERS + CORS
=============================== */
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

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
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    response(false,"Invalid request method",null,405);
}

if ($current_user_role !== 'OWNER') {
    response(false,"Access denied. OWNER only",null,403);
}

/* ===============================
   INPUT
=============================== */
$payment_id = (int)($_GET['id'] ?? 0);

if ($payment_id <= 0) {
    response(false,"Valid payment id required",null,422);
}

try {

    /* ===============================
       FETCH PAYMENT
    =============================== */
    $stmt = $pdo->prepare("
        SELECT
            pip.*,

            pi.invoice_no,
            pi.final_total,
            pi.paid_amount,
            pi.balance_amount,
            pi.status AS invoice_status,
            pi.print_status,
            pi.due_date,

            c.id   AS customer_id,
            c.name AS customer_name,

            u.id   AS received_by_id,
            u.name AS received_by_name

        FROM print_invoice_payments pip

        JOIN print_invoices pi
            ON pi.id = pip.invoice_id

        JOIN customers c
            ON c.id = pi.customer_id

        LEFT JOIN users u
            ON u.id = pip.received_by

        WHERE pip.id = ?
        LIMIT 1
    ");

    $stmt->execute([$payment_id]);

    $payment = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$payment) {
        response(false,"Payment not found",null,404);
    }

    /* ===============================
       FETCH INVOICE PAYMENT HISTORY
    =============================== */
    $stmt = $pdo->prepare("
        SELECT
            id,
            payment_date,
            amount,
            payment_method,
            reference_no,
            notes
        FROM print_invoice_payments
        WHERE invoice_id = ?
        ORDER BY id ASC
    ");

    $stmt->execute([$payment['invoice_id']]);

    $payment_history = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /* ===============================
       SUMMARY
    =============================== */
    $summary = [
        "invoice_final_total" => (float)$payment['final_total'],
        "invoice_paid_amount" => (float)$payment['paid_amount'],
        "invoice_balance"     => (float)$payment['balance_amount'],
        "payment_count"       => count($payment_history)
    ];

    response(true,"Payment fetched successfully",[
        "payment"         => $payment,
        "payment_history" => $payment_history,
        "summary"         => $summary
    ]);

} catch (Exception $e) {

    response(false,"Failed to fetch payment",[
        "error"=>$e->getMessage()
    ],500);
}