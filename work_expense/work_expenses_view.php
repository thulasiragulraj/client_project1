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
   METHOD CHECK
========================= */
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    response(false, "Invalid request method", null, 405);
}

/* =========================
   INPUT
========================= */
$id = (int)($_GET['id'] ?? 0);

if ($id <= 0) {
    response(false, "Valid expense id required", null, 422);
}

try {

    /* =========================
       FETCH MASTER EXPENSE
    ========================= */
    $stmt = $pdo->prepare("
        SELECT
            we.*,

            w.work_name,
            w.status AS work_status,
            w.assigned_staff_id,

            u.name  AS staff_name,
            u.email AS staff_email

        FROM work_expenses we

        LEFT JOIN works w
            ON w.id = we.work_id

        LEFT JOIN users u
            ON u.id = we.staff_id

        WHERE we.id = ?
        LIMIT 1
    ");

    $stmt->execute([$id]);

    $expense = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$expense) {
        response(false, "Work expense not found", null, 404);
    }

    /* =========================
       STAFF ACCESS CHECK
    ========================= */
    if (
        $current_user_role === 'STAFF' &&
        (int)$expense['assigned_staff_id'] !== (int)$current_user_id
    ) {
        response(false, "Access denied", null, 403);
    }

    /* =========================
       FETCH EXPENSE ITEMS
    ========================= */
    $stmt = $pdo->prepare("
        SELECT
            wei.*,
            cu.name AS created_by_name
        FROM work_expense_items wei
        LEFT JOIN users cu
            ON cu.id = wei.created_by
        WHERE wei.work_id = ?
        ORDER BY wei.id DESC
    ");

    $stmt->execute([$expense['work_id']]);

    $expense_items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /* =========================
       FETCH PAYMENT HISTORY
    ========================= */
    $stmt = $pdo->prepare("
        SELECT
            wep.*,
            ru.name AS received_by_name
        FROM work_expense_payments wep
        LEFT JOIN users ru
            ON ru.id = wep.received_by
        WHERE wep.work_expense_id = ?
        ORDER BY wep.id DESC
    ");

    $stmt->execute([$id]);

    $payment_history = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /* =========================
       SUMMARY
    ========================= */
    $summary = [
        "salary_amount"   => (float)$expense['salary_amount'],
        "extra_expense"   => (float)$expense['extra_expense'],
        "total_expense"   => (float)$expense['total_expense'],
        "paid_amount"     => (float)$expense['paid_amount'],
        "balance_amount"  => (float)$expense['balance_amount'],
        "payment_status"  => $expense['payment_status'],
        "expense_item_count" => count($expense_items),
        "payment_count"      => count($payment_history)
    ];

    /* =========================
       RESPONSE
    ========================= */
    response(true, "Work expense fetched successfully", [
        "expense" => $expense,
        "expense_items" => $expense_items,
        "payment_history" => $payment_history,
        "summary" => $summary
    ]);

} catch (Exception $e) {

    response(false, "Failed to fetch work expense", [
        "error" => $e->getMessage()
    ], 500);
}