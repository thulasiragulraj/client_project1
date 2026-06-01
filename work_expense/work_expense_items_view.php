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
    response(false, "Valid expense item id required", null, 422);
}

try {

    /* =========================
       FETCH EXPENSE ITEM
    ========================= */
    $stmt = $pdo->prepare("
        SELECT
            wei.*,

            w.work_name,
            w.status AS work_status,
            w.assigned_staff_id,

            cb.name AS created_by_name,

            we.id AS work_expense_id,
            we.staff_id,
            we.salary_amount,
            we.extra_expense,
            we.total_expense,
            we.paid_amount,
            we.balance_amount,
            we.payment_status,

            su.name AS staff_name

        FROM work_expense_items wei

        LEFT JOIN works w
            ON w.id = wei.work_id

        LEFT JOIN users cb
            ON cb.id = wei.created_by

        LEFT JOIN work_expenses we
            ON we.work_id = wei.work_id

        LEFT JOIN users su
            ON su.id = we.staff_id

        WHERE wei.id = ?
        LIMIT 1
    ");

    $stmt->execute([$id]);

    $item = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$item) {
        response(false, "Expense item not found", null, 404);
    }

    /* =========================
       STAFF ACCESS CHECK
    ========================= */
    if (
        $current_user_role === 'STAFF' &&
        (int)$item['assigned_staff_id'] !== (int)$current_user_id
    ) {
        response(false, "Access denied", null, 403);
    }

    /* =========================
       FETCH RELATED ITEMS
    ========================= */
    $stmt = $pdo->prepare("
        SELECT
            id,
            expense_type,
            amount,
            description,
            created_at
        FROM work_expense_items
        WHERE work_id = ?
        ORDER BY id DESC
    ");

    $stmt->execute([$item['work_id']]);

    $related_items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /* =========================
       FETCH PAYMENT HISTORY
    ========================= */
    $payment_history = [];

    if (!empty($item['work_expense_id'])) {

        $stmt = $pdo->prepare("
            SELECT
                id,
                amount_paid,
                payment_method,
                reference_no,
                payment_date
            FROM work_expense_payments
            WHERE work_expense_id = ?
            ORDER BY id DESC
        ");

        $stmt->execute([$item['work_expense_id']]);

        $payment_history = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /* =========================
       RESPONSE
    ========================= */
    response(true, "Expense item fetched successfully", [
        "expense_item" => $item,
        "related_expense_items" => $related_items,
        "payment_history" => $payment_history,
        "summary" => [
            "salary_amount"   => (float)($item['salary_amount'] ?? 0),
            "extra_expense"   => (float)($item['extra_expense'] ?? 0),
            "total_expense"   => (float)($item['total_expense'] ?? 0),
            "paid_amount"     => (float)($item['paid_amount'] ?? 0),
            "balance_amount"  => (float)($item['balance_amount'] ?? 0),
            "payment_status"  => $item['payment_status'] ?? null
        ]
    ]);

} catch (Exception $e) {

    response(false, "Failed to fetch expense item", [
        "error" => $e->getMessage()
    ], 500);
}