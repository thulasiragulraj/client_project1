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
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    response(false, "Invalid request method", null, 405);
}

/* =========================
   ROLE CHECK (DRIVER ONLY)
========================= */
if ($current_user_role !== 'DRIVER') {
    response(false, "Access denied. DRIVER only", null, 403);
}

/* =========================
   INPUT
========================= */
$input = json_decode(file_get_contents("php://input"), true);

if (!$input) {
    response(false, "Invalid JSON input", null, 400);
}

$work_id      = (int)($input['work_id'] ?? 0);
$expense_type = strtoupper(trim($input['expense_type'] ?? ''));
$amount       = (float)($input['amount'] ?? 0);
$notes        = trim($input['notes'] ?? '');

/* =========================
   VALIDATIONS
========================= */
if ($work_id <= 0) {
    response(false, "Valid work_id required", null, 422);
}

$allowed_types = ['DIESEL','FOOD','TOLL','OTHER'];

if (!in_array($expense_type, $allowed_types)) {
    response(false, "Invalid expense type", null, 422);
}

if ($amount <= 0) {
    response(false, "Amount must be greater than 0", null, 422);
}

/* =========================
   CHECK WORK + DRIVER MATCH
========================= */
$stmt = $pdo->prepare("
    SELECT id FROM vehicle_works
    WHERE id = ? AND driver_id = ?
");
$stmt->execute([$work_id, $current_user_id]);

if (!$stmt->fetch()) {
    response(false, "Invalid work or not assigned to you", null, 403);
}

/* =========================
   STATUS CHECK (optional but best)
========================= */
$stmt = $pdo->prepare("
    SELECT status FROM vehicle_works WHERE id = ?
");
$stmt->execute([$work_id]);
$work = $stmt->fetch(PDO::FETCH_ASSOC);

if ($work['status'] === 'COMPLETED') {
    response(false, "Cannot add expense to completed work", null, 409);
}

/* =========================
   TRANSACTION
========================= */
try {

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        INSERT INTO driver_work_expenses
        (work_id, driver_id, expense_type, amount, notes, created_at)
        VALUES (?, ?, ?, ?, ?, NOW())
    ");

    $stmt->execute([
        $work_id,
        $current_user_id,
        $expense_type,
        $amount,
        $notes ?: null
    ]);

    $expense_id = $pdo->lastInsertId();

    $pdo->commit();

    response(true, "Expense added successfully", [
        "expense_id" => $expense_id,
        "work_id" => $work_id,
        "expense_type" => $expense_type,
        "amount" => $amount
    ], 201);

} catch (Exception $e) {

    $pdo->rollBack();

    response(false, "Failed to add expense", [
        "error" => $e->getMessage()
    ], 500);
}