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
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    response(false, "Invalid request method", null, 405);
}

if ($current_user_role !== 'OWNER') {
    response(false, "Access denied. OWNER only", null, 403);
}

/* =========================
   INPUT
========================= */
$input = json_decode(file_get_contents("php://input"), true);

if (!$input) {
    response(false, "Invalid JSON input", null, 400);
}

$work_id       = (int)($input['work_id'] ?? 0);
$staff_id      = (int)($input['staff_id'] ?? 0);
$salary_amount = (float)($input['salary_amount'] ?? 0);

/* =========================
   VALIDATIONS
========================= */
if ($work_id <= 0) {
    response(false, "Valid work_id required", null, 422);
}

if ($staff_id <= 0) {
    response(false, "Valid staff_id required", null, 422);
}

if ($salary_amount < 0) {
    response(false, "salary_amount cannot be negative", null, 422);
}

try {

    /* =========================
       CHECK WORK EXISTS
    ========================= */
    $stmt = $pdo->prepare("
        SELECT id, work_name
        FROM works
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$work_id]);

    $work = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$work) {
        response(false, "Work not found", null, 404);
    }

    /* =========================
       CHECK STAFF EXISTS
    ========================= */
    $stmt = $pdo->prepare("
        SELECT id, name
        FROM users
        WHERE id = ?
        AND role = 'STAFF'
        LIMIT 1
    ");
    $stmt->execute([$staff_id]);

    $staff = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$staff) {
        response(false, "Staff not found", null, 404);
    }

    /* =========================
       DUPLICATE CHECK
    ========================= */
    $stmt = $pdo->prepare("
        SELECT id
        FROM work_expenses
        WHERE work_id = ?
        LIMIT 1
    ");
    $stmt->execute([$work_id]);

    if ($stmt->fetch()) {
        response(false, "Expense already exists for this work", null, 409);
    }

    /* =========================
       FETCH EXTRA EXPENSES FROM ITEMS
    ========================= */
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(amount),0) AS extra_expense
        FROM work_expense_items
        WHERE work_id = ?
    ");
    $stmt->execute([$work_id]);

    $extra_expense = (float)$stmt->fetchColumn();

    /* =========================
       CALCULATIONS
    ========================= */
    $total_expense  = round($salary_amount + $extra_expense, 2);
    $paid_amount    = 0.00;
    $balance_amount = $total_expense;
    $payment_status = 'UNPAID';

    /* =========================
       INSERT
    ========================= */
    $stmt = $pdo->prepare("
        INSERT INTO work_expenses
        (
            work_id,
            staff_id,
            salary_amount,
            extra_expense,
            paid_amount,
            balance_amount,
            payment_status
        )
        VALUES
        (?, ?, ?, ?, ?, ?, ?)
    ");

    $stmt->execute([
        $work_id,
        $staff_id,
        $salary_amount,
        $extra_expense,
        $paid_amount,
        $balance_amount,
        $payment_status
    ]);

    $expense_id = $pdo->lastInsertId();

    /* =========================
       FETCH INSERTED RECORD
    ========================= */
    $stmt = $pdo->prepare("
        SELECT
            we.*,
            u.name AS staff_name,
            w.work_name
        FROM work_expenses we
        LEFT JOIN users u ON u.id = we.staff_id
        LEFT JOIN works w ON w.id = we.work_id
        WHERE we.id = ?
    ");
    $stmt->execute([$expense_id]);

    $data = $stmt->fetch(PDO::FETCH_ASSOC);

    response(true, "Work expense created successfully", $data, 201);

} catch (Exception $e) {

    response(false, "Failed to create work expense", [
        "error" => $e->getMessage()
    ], 500);
}