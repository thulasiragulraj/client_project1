<?php
ob_start();

/* ===============================
   HEADERS + CORS
=============================== */
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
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
   METHOD VALIDATION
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
$quotation_id = (int)($_GET['id'] ?? 0);

if ($quotation_id <= 0) {
    response(false,"Valid quotation id required",null,422);
}

try {

    /* ===============================
       FETCH QUOTATION
    =============================== */
    $sql = "
        SELECT
            pq.*,

            c.id AS customer_id,
            c.name AS customer_name,

            p.id AS printer_user_id,
            p.name AS printer_name,

            cb.id AS created_by_id,
            cb.name AS created_by_name

        FROM print_quotations pq

        INNER JOIN customers c
            ON c.id = pq.customer_id

        LEFT JOIN users p
            ON p.id = pq.printer_id

        LEFT JOIN users cb
            ON cb.id = pq.created_by

        WHERE pq.id = ?
    ";

    $params = [$quotation_id];

    /* PRINTER ACCESS LIMIT */
    if ($current_user_role === 'PRINTER') {
        $sql .= " AND pq.printer_id = ?";
        $params[] = $current_user_id;
    }

    $sql .= " LIMIT 1";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $quotation = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$quotation) {
        response(false,"Quotation not found",null,404);
    }

    /* ===============================
       FETCH ITEMS
    =============================== */
    $stmt = $pdo->prepare("
        SELECT
            pqi.*,

            pp.name AS product_name,
            pp.pricing_type,

            pv.variant_name,
            pv.size_label,
            pv.material,
            pv.color_type

        FROM print_quotation_items pqi

        INNER JOIN print_products pp
            ON pp.id = pqi.product_id

        LEFT JOIN print_product_variants pv
            ON pv.id = pqi.variant_id

        WHERE pqi.quotation_id = ?

        ORDER BY pqi.id ASC
    ");

    $stmt->execute([$quotation_id]);

    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /* ===============================
       SUMMARY
    =============================== */
    $summary = [
        "item_count" => count($items),
        "total_qty" => array_sum(array_column($items,'qty')),
        "subtotal" => (float)$quotation['subtotal'],
        "tax_amount" => (float)$quotation['tax_amount'],
        "discount_amount" => (float)$quotation['discount_amount'],
        "final_total" => (float)$quotation['final_total']
    ];

    response(true,"Quotation fetched successfully",[
        "quotation" => $quotation,
        "items" => $items,
        "summary" => $summary
    ]);

} catch (Exception $e) {

    response(false,"Failed to fetch quotation",[
        "error"=>$e->getMessage()
    ],500);
}