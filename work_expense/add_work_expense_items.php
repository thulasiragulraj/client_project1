<?php
ob_start();

/* =========================
   HEADERS
========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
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
function response($success, $message, $data = null, $code = 200) {
    http_response_code($code);
    echo json_encode(compact("success","message","data"));
    exit;
}

/* =========================
   METHOD CHECK
========================= */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    response(false, "Invalid request method", null, 405);
}

/* =========================
   ROLE CHECK
========================= */
if ($current_user_role !== 'STAFF') {
    response(false, "Only assigned staff allowed", null, 403);
}

/* =========================
   INPUT
========================= */
$input = json_decode(file_get_contents("php://input"), true);

$work_id  = (int)($input['work_id'] ?? 0);
$expenses = $input['expenses'] ?? [];

/* =========================
   VALIDATION
========================= */
if ($work_id <= 0) {
    response(false, "Valid work_id required", null, 422);
}

if (!is_array($expenses) || empty($expenses)) {
    response(false, "Expenses array required", null, 422);
}

/* =========================
   FETCH ENUM VALUES
========================= */
$stmt = $pdo->query("
    SHOW COLUMNS 
    FROM work_expense_items 
    LIKE 'expense_type'
");

$row = $stmt->fetch(PDO::FETCH_ASSOC);

preg_match("/enum\((.*)\)/", $row['Type'], $matches);
$allowedTypes = str_getcsv($matches[1], ',', "'");

/* =========================
   CHECK WORK
========================= */
$stmt = $pdo->prepare("
    SELECT *
    FROM works
    WHERE id = ?
");
$stmt->execute([$work_id]);

$work = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$work) {
    response(false, "Work not found", null, 404);
}

/* =========================
   ASSIGNED STAFF CHECK
========================= */
if ((int)$work['assigned_staff_id'] !== (int)$current_user_id) {
    response(false, "You are not assigned to this work", null, 403);
}

try {

    $pdo->beginTransaction();

    /* =========================
       INSERT EXPENSE ITEMS
    ========================= */
    foreach ($expenses as $index => $exp) {

        $type   = strtoupper(trim($exp['expense_type'] ?? ''));
        $amount = (float)($exp['amount'] ?? 0);
        $desc   = trim($exp['description'] ?? '');

        if (!$type || !in_array($type, $allowedTypes)) {
            throw new Exception("Invalid expense_type at index {$index}");
        }

        if ($amount <= 0) {
            throw new Exception("Invalid amount at index {$index}");
        }

        $stmt = $pdo->prepare("
            INSERT INTO work_expense_items
            (
                work_id,
                created_by,
                expense_type,
                amount,
                description
            )
            VALUES
            (?, ?, ?, ?, ?)
        ");

        $stmt->execute([
            $work_id,
            $current_user_id,
            $type,
            $amount,
            $desc ?: null
        ]);
    }

    /* =========================
       CHECK IF MASTER EXISTS
    ========================= */
    $stmt = $pdo->prepare("
        SELECT *
        FROM work_expenses
        WHERE work_id = ?
        LIMIT 1
    ");
    $stmt->execute([$work_id]);

    $masterExpense = $stmt->fetch(PDO::FETCH_ASSOC);

    /* =========================
       UPDATE MASTER IF EXISTS
    ========================= */
    if ($masterExpense) {

        $stmt = $pdo->prepare("
            SELECT COALESCE(SUM(amount),0)
            FROM work_expense_items
            WHERE work_id = ?
        ");
        $stmt->execute([$work_id]);

        $extra_total = (float)$stmt->fetchColumn();

        $salary_amount = (float)$masterExpense['salary_amount'];
        $paid_amount   = (float)$masterExpense['paid_amount'];

        $total_expense  = round($salary_amount + $extra_total, 2);
        $balance_amount = round($total_expense - $paid_amount, 2);

        if ($paid_amount <= 0) {
            $payment_status = 'UNPAID';
        } elseif ($balance_amount <= 0) {
            $payment_status = 'PAID';
            $balance_amount = 0;
        } else {
            $payment_status = 'PARTIAL';
        }

        $stmt = $pdo->prepare("
            UPDATE work_expenses
            SET
                extra_expense = ?,
                total_expense = ?,
                balance_amount = ?,
                payment_status = ?
            WHERE work_id = ?
        ");

        $stmt->execute([
            $extra_total,
            $total_expense,
            $balance_amount,
            $payment_status,
            $work_id
        ]);
    }

    $pdo->commit();

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    response(false, $e->getMessage(), null, 500);
}

/* =========================
   FETCH FINAL DATA
========================= */
$stmt = $pdo->prepare("
    SELECT 
        we.*,
        u.name AS staff_name,
        w.work_name
    FROM work_expenses we
    LEFT JOIN users u ON u.id = we.staff_id
    LEFT JOIN works w ON w.id = we.work_id
    WHERE we.work_id = ?
");

$stmt->execute([$work_id]);
$data = $stmt->fetch(PDO::FETCH_ASSOC);

/* =========================
   SUCCESS
========================= */
response(true, "Expenses added successfully", [
    "work_expense" => $data
]);