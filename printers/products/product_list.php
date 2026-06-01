
<?php
ob_start();

header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once("../../config/database.php");
require_once("../../helpers/auth.php");

function response($success,$message,$data=null,$code=200){
    http_response_code($code);
    echo json_encode([
        "success"=>$success,
        "message"=>$message,
        "data"=>$data
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    response(false,"Invalid request method",null,405);
}

if ($current_user_role !== 'OWNER') {
    response(false,"Access denied. OWNER only",null,403);
}

/* =========================
   INPUTS
========================= */
$page         = max((int)($_GET['page'] ?? 1), 1);
$limit        = max(min((int)($_GET['limit'] ?? 20), 100), 1);
$offset       = ($page - 1) * $limit;

$q            = trim($_GET['q'] ?? '');
$category_id  = (int)($_GET['category_id'] ?? 0);
$pricing_type = strtoupper(trim($_GET['pricing_type'] ?? ''));

$sort_by      = trim($_GET['sort_by'] ?? 'id');
$sort_order   = strtoupper(trim($_GET['sort_order'] ?? 'DESC'));

/* =========================
   VALIDATIONS
========================= */
$allowed_pricing_types = ['PER_UNIT','PER_SQFT','CUSTOM'];
$allowed_sort_by = ['id','name','base_price','min_qty','created_at'];

if ($pricing_type && !in_array($pricing_type,$allowed_pricing_types,true)) {
    response(false,"Invalid pricing_type",null,422);
}

if (!in_array($sort_by,$allowed_sort_by,true)) {
    $sort_by = 'id';
}

if (!in_array($sort_order,['ASC','DESC'],true)) {
    $sort_order = 'DESC';
}

/* =========================
   FILTER BUILD
========================= */
$where = [];
$params = [];

/* ALWAYS SHOW ACTIVE PRODUCTS ONLY */
$where[] = "pp.is_active = 1";

if ($q !== '') {
    $where[] = "(
        pp.name LIKE ?
        OR pp.description LIKE ?
        OR pc.name LIKE ?
        OR pp.id LIKE ?
    )";

    $search = "%{$q}%";
    array_push($params,$search,$search,$search,$search);
}

if ($category_id > 0) {
    $where[] = "pp.category_id = ?";
    $params[] = $category_id;
}

if ($pricing_type) {
    $where[] = "pp.pricing_type = ?";
    $params[] = $pricing_type;
}

$where_sql = 'WHERE ' . implode(' AND ', $where);

try {

    /* =========================
       COUNT
    ========================= */
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM print_products pp
        INNER JOIN print_categories pc
            ON pc.id = pp.category_id
        $where_sql
    ");

    $stmt->execute($params);
    $total = (int)$stmt->fetchColumn();

    /* =========================
       FETCH PRODUCTS
    ========================= */
    $stmt = $pdo->prepare("
        SELECT
            pp.*,
            pc.name AS category_name,

            (
                SELECT COUNT(*)
                FROM print_product_variants pv
                WHERE pv.product_id = pp.id
                  AND pv.is_active = 1
            ) AS active_variant_count

        FROM print_products pp

        INNER JOIN print_categories pc
            ON pc.id = pp.category_id

        $where_sql

        ORDER BY pp.$sort_by $sort_order

        LIMIT $limit OFFSET $offset
    ");

    $stmt->execute($params);

    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);

    response(true,"Products fetched successfully",[
        "page"        => $page,
        "limit"       => $limit,
        "total"       => $total,
        "total_pages" => ceil($total / $limit),
        "filters" => [
            "q"            => $q,
            "category_id"  => $category_id,
            "pricing_type" => $pricing_type,
            "active_only"  => true
        ],
        "data" => $products
    ]);

} catch(Exception $e){

    response(false,"Failed to fetch products",[
        "error"=>$e->getMessage()
    ],500);
}
