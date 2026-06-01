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
if ($current_user_role !== 'STAFF') {
    response(false, "Only staff allowed", null, 403);
}

/* =========================
   INPUT
========================= */
$input = json_decode(file_get_contents("php://input"), true);

$id          = (int)($input['id'] ?? 0);
$type        = isset($input['expense_type']) ? strtoupper(trim($input['expense_type'])) : null;
$amount      = $input['amount'] ?? null;
$description = array_key_exists('description', $input)
    ? trim((string)$input['description'])
    : null;

/* =========================
   VALIDATION
========================= */
if ($id <= 0) {
    response(false, "Valid expense item id required", null, 422);
}

/* =========================
   FETCH ITEM
========================= */
$stmt = $pdo->prepare("
    SELECT *
    FROM work_expense_items
    WHERE id = ?
");
$stmt->execute([$id]);

$item = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$item) {
    response(false, "Expense item not found", null, 404);
}

/* =========================
   OWNER CHECK
========================= */
if ((int)$item['created_by'] !== (int)$current_user_id) {
    response(false, "You can update only your own entries", null, 403);
}

/* =========================
   WORK ASSIGNMENT CHECK
========================= */
$stmt = $pdo->prepare("
    SELECT *
    FROM works
    WHERE id = ?
");
$stmt->execute([$item['work_id']]);

$work = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$work || (int)$work['assigned_staff_id'] !== (int)$current_user_id) {
    response(false, "Not your assigned work", null, 403);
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
   BUILD UPDATE
========================= */
$fields = [];
$params = [];

if ($type !== null) {

    if (!in_array($type, $allowedTypes)) {
        response(false, "Invalid expense_type", null, 422);
    }

    $fields[] = "expense_type = ?";
    $params[] = $type;
}

if ($amount !== null) {

    if (!is_numeric($amount) || $amount <= 0) {
        response(false, "Invalid amount", null, 422);
    }

    $fields[] = "amount = ?";
    $params[] = $amount;
}

if ($description !== null) {
    $fields[] = "description = ?";
    $params[] = ($description !== '' ? $description : null);
}

if (empty($fields)) {
    response(false, "Nothing to update", null, 400);
}

$params[] = $id;

try {

    $pdo->beginTransaction();

    /* =========================
       UPDATE ITEM
    ========================= */
    $sql = "
        UPDATE work_expense_items
        SET " . implode(", ", $fields) . "
        WHERE id = ?
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    /* =========================
       RECALCULATE EXTRA TOTAL
    ========================= */
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(amount),0)
        FROM work_expense_items
        WHERE work_id = ?
    ");
    $stmt->execute([$item['work_id']]);

    $extra_total = (float)$stmt->fetchColumn();

    /* =========================
       FETCH MASTER EXPENSE
    ========================= */
    $stmt = $pdo->prepare("
        SELECT salary_amount, paid_amount
        FROM work_expenses
        WHERE work_id = ?
        LIMIT 1
    ");
    $stmt->execute([$item['work_id']]);

    $master = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($master) {

        $salary_amount = (float)$master['salary_amount'];
        $paid_amount   = (float)$master['paid_amount'];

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
           UPDATE MASTER TABLE
        ========================= */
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
            $item['work_id']
        ]);
    }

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
   FETCH UPDATED ITEM
========================= */
$stmt = $pdo->prepare("
    SELECT
        wei.*,
        w.work_name
    FROM work_expense_items wei
    JOIN works w ON w.id = wei.work_id
    WHERE wei.id = ?
");

$stmt->execute([$id]);

$data = $stmt->fetch(PDO::FETCH_ASSOC);

/* =========================
   SUCCESS
========================= */
response(true, "Expense updated successfully", $data);