<?php
ob_start();

/* ===============================
   HEADERS + CORS
=============================== */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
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
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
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
$expense_id = (int)($_GET['id'] ?? 0);

if ($expense_id <= 0) {
    response(false,"Valid expense id required",null,422);
}

try {

    /* ===============================
       FETCH EXPENSE
    =============================== */
    $sql = "
        SELECT
            pe.*,

            printer.name AS printer_name,

            creator.name AS created_by_name

        FROM printer_expenses pe

        LEFT JOIN users printer
            ON printer.id = pe.printer_id

        LEFT JOIN users creator
            ON creator.id = pe.created_by

        WHERE pe.id = ?
    ";

    $params = [$expense_id];

    /* PRINTER CAN VIEW ONLY OWN */
    if ($current_user_role === 'PRINTER') {
        $sql .= " AND pe.printer_id = ?";
        $params[] = $current_user_id;
    }

    $sql .= " LIMIT 1";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $expense = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$expense) {
        response(false,"Expense not found",null,404);
    }

    /* ===============================
       SUMMARY BLOCK
    =============================== */
    $summary = [
        "qty"          => (float)$expense['qty'],
        "unit_price"   => (float)$expense['unit_price'],
        "total_amount" => (float)$expense['total_amount']
    ];

    response(true,"Printer expense fetched successfully",[
        "expense"  => $expense,
        "summary"  => $summary
    ]);

} catch (Exception $e) {

    response(false,"Failed to fetch printer expense",[
        "error"=>$e->getMessage()
    ],500);
}