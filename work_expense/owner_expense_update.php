<?php
ob_start();

/* =========================
   HEADERS
========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, PUT, OPTIONS");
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
if (!in_array($_SERVER['REQUEST_METHOD'], ['POST','PUT'])) {
    response(false, "Invalid request method", null, 405);
}

/* =========================
   ROLE CHECK
========================= */
if ($current_user_role !== 'OWNER') {
    response(false, "Access denied. OWNER only", null, 403);
}

/* =========================
   INPUT
========================= */
$input = json_decode(file_get_contents("php://input"), true);

$work_id     = (int)($input['work_id'] ?? 0);
$staff_id    = $input['staff_id'] ?? null;
$salary      = $input['salary_amount'] ?? null;
$description = array_key_exists('extra_expense_description', $input)
    ? trim((string)$input['extra_expense_description'])
    : null;

/* =========================
   VALIDATION
========================= */
if ($work_id <= 0) {
    response(false, "Valid work_id required", null, 422);
}

/* =========================
   CHECK WORK EXISTS
========================= */
$stmt = $pdo->prepare("
    SELECT id
    FROM works
    WHERE id = ?
");
$stmt->execute([$work_id]);

if (!$stmt->fetch()) {
    response(false, "Work not found", null, 404);
}

/* =========================
   FETCH EXPENSE MASTER
========================= */
$stmt = $pdo->prepare("
    SELECT *
    FROM work_expenses
    WHERE work_id = ?
");
$stmt->execute([$work_id]);

$expense = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$expense) {
    response(false, "Expense entry not found", null, 404);
}

/* =========================
   BUILD UPDATE FIELDS
========================= */
$fields = [];
$params = [];

/* STAFF UPDATE */
if ($staff_id !== null) {

    if (!is_numeric($staff_id) || $staff_id <= 0) {
        response(false, "Invalid staff_id", null, 422);
    }

    $stmt = $pdo->prepare("
        SELECT id
        FROM users
        WHERE id = ?
        AND role = 'STAFF'
    ");
    $stmt->execute([$staff_id]);

    if (!$stmt->fetch()) {
        response(false, "Staff not found", null, 404);
    }

    $fields[] = "staff_id = ?";
    $params[] = $staff_id;
}

/* SALARY UPDATE */
if ($salary !== null) {

    if (!is_numeric($salary) || $salary < 0) {
        response(false, "Invalid salary_amount", null, 422);
    }

    $fields[] = "salary_amount = ?";
    $params[] = $salary;
}

/* DESCRIPTION UPDATE */
if ($description !== null) {
    $fields[] = "extra_expense_description = ?";
    $params[] = ($description !== '' ? $description : null);
}

if (empty($fields)) {
    response(false, "Nothing to update", null, 400);
}

try {

    $pdo->beginTransaction();

    /* =========================
       UPDATE BASIC FIELDS
    ========================= */
    $params[] = $work_id;

    $sql = "
        UPDATE work_expenses
        SET " . implode(", ", $fields) . "
        WHERE work_id = ?
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    /* =========================
       RECALCULATE EXTRA EXPENSE
    ========================= */
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(amount),0)
        FROM work_expense_items
        WHERE work_id = ?
    ");
    $stmt->execute([$work_id]);

    $extra_total = (float)$stmt->fetchColumn();

    /* =========================
       FETCH LATEST SALARY/PAID
    ========================= */
    $stmt = $pdo->prepare("
        SELECT salary_amount, paid_amount
        FROM work_expenses
        WHERE work_id = ?
    ");
    $stmt->execute([$work_id]);

    $latest = $stmt->fetch(PDO::FETCH_ASSOC);

    $salary_amount = (float)$latest['salary_amount'];
    $paid_amount   = (float)$latest['paid_amount'];

    /* =========================
       CALCULATE TOTALS
    ========================= */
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

    /* =========================
       UPDATE CALCULATED FIELDS
    ========================= */
    $stmt = $pdo->prepare("
        UPDATE work_expenses
        SET
            extra_expense   = ?,
            total_expense   = ?,
            balance_amount  = ?,
            payment_status  = ?
        WHERE work_id = ?
    ");

    $stmt->execute([
        $extra_total,
        $total_expense,
        $balance_amount,
        $payment_status,
        $work_id
    ]);

    $pdo->commit();

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    response(false, "Update failed", [
        "error" => $e->getMessage()
    ], 500);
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
response(true, "Expense updated successfully", $data);