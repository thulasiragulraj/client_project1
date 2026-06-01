<?php
ob_start();

/* ========================= HEADERS ========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

/* ========================= PREFLIGHT ========================= */
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

/* ========================= DB + AUTH ========================= */
require_once("../../config/database.php");
require_once("../../helpers/auth.php");

/* ========================= RESPONSE ========================= */
function response($success, $message, $data = null, $code = 200) {
    http_response_code($code);
    echo json_encode([
        "success" => $success,
        "message" => $message,
        "data" => $data
    ]);
    exit;
}

/* ========================= METHOD CHECK ========================= */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    response(false, "Invalid request method", null, 405);
}

/* ========================= ROLE CHECK ========================= */
if ($current_user_role !== 'DRIVER') {
    response(false, "Access denied. DRIVER only", null, 403);
}

/* ========================= INPUT ========================= */
$input = json_decode(file_get_contents("php://input"), true);

if (!$input) {
    response(false, "Invalid JSON input", null, 400);
}

$expense_id   = (int)($input['expense_id'] ?? 0);
$expense_type = strtoupper(trim($input['expense_type'] ?? ''));
$amount       = isset($input['amount']) ? (float)$input['amount'] : null;
$notes        = trim($input['notes'] ?? '');

/* ========================= VALIDATIONS ========================= */
if ($expense_id <= 0) {
    response(false, "Valid expense_id required", null, 422);
}

if ($expense_type !== '') {
    $allowed_types = ['DIESEL','FOOD','TOLL','OTHER'];
    if (!in_array($expense_type, $allowed_types)) {
        response(false, "Invalid expense type", null, 422);
    }
}

if ($amount !== null && $amount <= 0) {
    response(false, "Amount must be greater than 0", null, 422);
}

if ($expense_type === '' && $amount === null && $notes === '') {
    response(false, "Nothing to update", null, 422);
}

/* ========================= FETCH EXPENSE ========================= */
$stmt = $pdo->prepare("SELECT * FROM driver_work_expenses WHERE id = ?");
$stmt->execute([$expense_id]);
$expense = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$expense) {
    response(false, "Expense not found", null, 404);
}

/* ========================= DRIVER OWNERSHIP ========================= */
if ($expense['driver_id'] != $current_user_id) {
    response(false, "Access denied. Not your expense", null, 403);
}

/* ========================= WORK STATUS CHECK ========================= */
$stmt = $pdo->prepare("SELECT status FROM vehicle_works WHERE id = ?");
$stmt->execute([$expense['work_id']]);
$work = $stmt->fetch(PDO::FETCH_ASSOC);

if ($work['status'] === 'COMPLETED') {
    response(false, "Cannot update expense for completed work", null, 409);
}

/* ========================= TRANSACTION ========================= */
try {

    $pdo->beginTransaction();

    /* -------------------------
       UPDATE EXPENSE
    ------------------------- */
    $fields = [];
    $params = [];

    if ($expense_type !== '') {
        $fields[] = "expense_type = ?";
        $params[] = $expense_type;
    }

    if ($amount !== null) {
        $fields[] = "amount = ?";
        $params[] = $amount;
    }

    if ($notes !== '') {
        $fields[] = "notes = ?";
        $params[] = $notes;
    }

    if (!empty($fields)) {
        $sql = "UPDATE driver_work_expenses SET " . implode(", ", $fields) . " WHERE id = ?";
        $params[] = $expense_id;

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
    }

    /* -------------------------
       RECALCULATE TOTAL EXPENSE
    ------------------------- */
    $stmt = $pdo->prepare("
        SELECT SUM(amount)
        FROM driver_work_expenses
        WHERE work_id = ? AND driver_id = ?
    ");
    $stmt->execute([$expense['work_id'], $current_user_id]);
    $total_expense = (float)($stmt->fetchColumn() ?? 0);

    /* -------------------------
       UPDATE DRIVER SALARY (NEW LOGIC)
    ------------------------- */
    $stmt = $pdo->prepare("
        SELECT id, base_salary 
        FROM driver_work_salaries
        WHERE work_id = ? AND driver_id = ?
    ");
    $stmt->execute([$expense['work_id'], $current_user_id]);
    $salary = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($salary) {

        $base_salary = (float)$salary['base_salary'];
        $total_salary = $base_salary + $total_expense;

        $stmt = $pdo->prepare("
            UPDATE driver_work_salaries
            SET total_expenses = ?, total_salary = ?
            WHERE id = ?
        ");
        $stmt->execute([
            $total_expense,
            $total_salary,
            $salary['id']
        ]);
    }

    $pdo->commit();

    response(true, "Expense updated successfully", [
        "expense_id" => $expense_id,
        "total_expense" => $total_expense
    ]);

} catch (Exception $e) {

    $pdo->rollBack();

    response(false, "Failed to update expense", [
        "error" => $e->getMessage()
    ], 500);
}