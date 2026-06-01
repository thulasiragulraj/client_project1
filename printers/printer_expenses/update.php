<?php
ob_start();

/* ===============================
   HEADERS + CORS
=============================== */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

/* ===============================
   DB + AUTH
=============================== */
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
   METHOD CHECK
=============================== */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    response(false,"Invalid request method",null,405);
}

/* ===============================
   ROLE CHECK
=============================== */
if (!in_array($current_user_role,['OWNER','PRINTER'])) {
    response(false,"Access denied. OWNER / PRINTER only",null,403);
}

/* ===============================
   INPUT
=============================== */
$input = json_decode(file_get_contents("php://input"), true);

$expense_id    = (int)($input['expense_id'] ?? 0);
$expense_name  = strtoupper(trim($input['expense_name'] ?? ''));
$description   = trim($input['description'] ?? '');
$qty           = (float)($input['qty'] ?? 0);
$unit_price    = (float)($input['unit_price'] ?? 0);
$expense_date  = trim($input['expense_date'] ?? '');
$reference_no  = trim($input['reference_no'] ?? '');

/* ===============================
   VALIDATIONS
=============================== */
$allowed_expenses = [
    'PAPER',
    'INK',
    'TONER',
    'LAMINATION_SHEET',
    'VINYL',
    'FLEX',
    'FOAM_BOARD',
    'CUTOUT_MATERIAL',
    'BINDING_MATERIAL',
    'PACKING_MATERIAL',
    'MACHINE_SERVICE',
    'MACHINE_PARTS',
    'ELECTRICITY',
    'RENT',
    'TRANSPORT',
    'HELPER_WAGES',
    'DESIGN_CHARGES',
    'OUTSOURCE_PRINTING',
    'MISCELLANEOUS'
];

if ($expense_id <= 0) {
    response(false,"Valid expense_id required",null,422);
}

if (!in_array($expense_name,$allowed_expenses)) {
    response(false,"Invalid expense_name",null,422);
}

if ($qty <= 0) {
    response(false,"qty must be greater than 0",null,422);
}

if ($unit_price < 0) {
    response(false,"unit_price cannot be negative",null,422);
}

if (!$expense_date || !strtotime($expense_date)) {
    response(false,"Valid expense_date required",null,422);
}

try {

    /* ===============================
       FETCH EXISTING EXPENSE
    =============================== */
    $sql = "
        SELECT id, printer_id
        FROM printer_expenses
        WHERE id = ?
    ";

    $params = [$expense_id];

    if ($current_user_role === 'PRINTER') {
        $sql .= " AND printer_id = ?";
        $params[] = $current_user_id;
    }

    $sql .= " LIMIT 1";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $expense = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$expense) {
        response(false,"Expense not found / Access denied",null,404);
    }

    /* ===============================
       RECALCULATE TOTAL
    =============================== */
    $total_amount = round($qty * $unit_price, 2);

    /* ===============================
       UPDATE EXPENSE
    =============================== */
    $stmt = $pdo->prepare("
        UPDATE printer_expenses
        SET
            expense_name = ?,
            description = ?,
            qty = ?,
            unit_price = ?,
            total_amount = ?,
            expense_date = ?,
            reference_no = ?
        WHERE id = ?
    ");

    $stmt->execute([
        $expense_name,
        $description ?: null,
        $qty,
        $unit_price,
        $total_amount,
        $expense_date,
        $reference_no ?: null,
        $expense_id
    ]);

    response(true,"Printer expense updated successfully",[
        "expense_id"    => $expense_id,
        "expense_name"  => $expense_name,
        "qty"           => $qty,
        "unit_price"    => $unit_price,
        "total_amount"  => $total_amount,
        "expense_date"  => $expense_date
    ]);

} catch (Exception $e) {

    response(false,"Failed to update printer expense",[
        "error"=>$e->getMessage()
    ],500);
}