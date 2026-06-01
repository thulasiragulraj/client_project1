<?php
ob_start();

/* ===============================
   HEADERS + CORS
=============================== */
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: DELETE, POST, PATCH, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

/* ===============================
   PREFLIGHT
=============================== */
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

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
if (!in_array($_SERVER['REQUEST_METHOD'], ['DELETE','POST','PATCH'])) {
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

$quotation_id = (int)($input['id'] ?? 0);

if ($quotation_id <= 0) {
    response(false,"Valid quotation id required",null,422);
}

try {

    $pdo->beginTransaction();

    /* ===============================
       FETCH QUOTATION / ACCESS CHECK
    =============================== */
    $sql = "
        SELECT
            id,
            quotation_no,
            status,
            printer_id
        FROM print_quotations
        WHERE id = ?
    ";

    $params = [$quotation_id];

    if ($current_user_role === 'PRINTER') {
        $sql .= " AND printer_id = ?";
        $params[] = $current_user_id;
    }

    $sql .= " LIMIT 1 FOR UPDATE";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $quotation = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$quotation) {
        throw new Exception("Quotation not found / access denied");
    }

    if ($quotation['status'] === 'CANCELLED') {
        throw new Exception("Quotation already cancelled");
    }

    /* ===============================
       SOFT DELETE / CANCEL
    =============================== */
    $stmt = $pdo->prepare("
        UPDATE print_quotations
        SET status = 'CANCELLED'
        WHERE id = ?
    ");

    $stmt->execute([$quotation_id]);

    $pdo->commit();

    response(true,"Quotation cancelled successfully",[
        "quotation_id" => $quotation_id,
        "quotation_no" => $quotation['quotation_no'],
        "status" => "CANCELLED"
    ]);

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    response(false,"Failed to cancel quotation",[
        "error" => $e->getMessage()
    ],500);
}